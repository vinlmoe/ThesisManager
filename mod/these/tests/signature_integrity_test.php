<?php
// This file is part of Moodle - http://moodle.org/
//
// This program is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// This program is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

namespace mod_these;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/these_testcase.php');

use mod_these\local\dossiers;
use mod_these\local\reviews;
use mod_these\local\signatures;

/**
 * Signatures toujours conformes au document signé : modification du dossier par la DEVE,
 * validation sur des prérequis tombés, jury enregistré dans l'opération de la validation, document
 * modifié entre l'affichage et la signature, emplacement signé deux fois, signature sans image,
 * président ou directeur remplacés.
 *
 * @package    mod_these
 * @copyright  2026 Sébastien Lefebvre
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_these\local\dossiers
 * @covers     \mod_these\local\reviews
 * @covers     \mod_these\local\signatures
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_these\local\dossiers::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_these\local\reviews::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_these\local\signatures::class)]
final class signature_integrity_test extends these_testcase {
    /**
     * Signature tracée factice : une image PNG.
     *
     * @param string $name Nom du signataire.
     * @return \stdClass {name, png}
     */
    private function signature(string $name = 'Signataire'): \stdClass {
        $image = imagecreatetruecolor(200, 60);
        imagefill($image, 0, 0, imagecolorallocate($image, 255, 255, 255));
        imageline($image, 10, 50, 190, 10, imagecolorallocate($image, 10, 40, 110));
        ob_start();
        imagepng($image);
        $png = ob_get_clean();
        return (object) ['name' => $name, 'png' => $png];
    }

    /**
     * Dossier de soutenance déposé (bordereau et contrat signés par l'étudiant), puis validé par le
     * directeur (grille, agrément, contrat et conclusions signés) : en attente de la DEVE.
     *
     * @return \stdClass
     */
    private function defense_approved(): \stdClass {
        $dossier = $this->generator->create_dossier($this->these, $this->student->id, [
            'status' => THESE_STATUS_ACTIVE, 'directorid' => $this->director->id, 'directortitle' => 'Pr',
            'title' => 'Leptospirose canine',
        ]);
        $data = $this->defense_data();
        $data->titleen = 'Canine leptospirosis';
        $data->conclusions = 'Conclusions de la thèse.';
        $data->bbirthname = 'MARTIN';
        $data->bfirstnames = 'Camille';
        $data->bpersonalemail = 'camille@example.com';
        $data->bkeyword = ['chien', 'rein'];
        $data->bdiffusion = 'internet';
        $dossier = these_save_defense($this->these, $this->cm, $dossier, $data, true, $this->student->id, $this->signature());
        $grid = array_fill_keys(array_merge(...array_map('array_keys', array_values(these_grid_items()))), 1);
        return these_validate_step($this->these, $this->cm, $dossier, $this->director->id, [
            'reportfavorable' => 1, 'conformitygrid' => json_encode($grid),
        ], '', $this->signature());
    }

    /**
     * La modification du dossier par la DEVE recalcule les signatures dans la même opération : celles
     * des documents qui impriment le titre tombent, sont tracées à l'historique et rendues à l'appelant.
     */
    public function test_deve_edit_refreshes_signatures(): void {
        global $DB;
        $this->setup_activity();
        $this->redirectEmails();
        $dossier = $this->defense_approved();
        $this->assertNotEmpty(these_get_signatures($dossier->id)['bordereau:student']->timesigned);

        $invalidated = null;
        dossiers::edit_dossier(
            $this->these,
            $this->cm,
            $dossier,
            ['title' => 'Leptospirose canine en zone urbaine', 'defensedate' => (int) $dossier->defensedate],
            these_get_jury($dossier->id),
            $this->deve->id,
            $invalidated
        );
        $this->assertContains('bordereau:student', $invalidated);
        $this->assertContains('grid:director', $invalidated);
        $signatures = these_get_signatures($dossier->id);
        foreach ($invalidated as $key) {
            $this->assertTrue(empty($signatures[$key]->timesigned), $key);
        }
        $this->assertTrue($DB->record_exists('these_log', ['dossierid' => $dossier->id, 'logaction' => 'signaturesinvalidated']));
        $this->assertNotEmpty(signatures::signature_labels($invalidated));

        // Les prérequis de l'étape de la DEVE sont désormais visibles comme manquants.
        $this->assertNotEmpty(\mod_these\local\prerequisites::missing($this->reload($dossier->id)));

        // Modification sans effet sur les documents : aucune signature invalidée.
        $dossier = $this->reload($dossier->id);
        dossiers::edit_dossier(
            $this->these,
            $this->cm,
            $dossier,
            ['libraryref' => 'BIB-1', 'title' => $dossier->title, 'defensedate' => (int) $dossier->defensedate],
            these_get_jury($dossier->id),
            $this->deve->id,
            $invalidated
        );
        $this->assertSame([], $invalidated);
    }

    /**
     * Scénario de la relecture : le contenu d'un document signé change sans recalcul (ici par une
     * écriture directe) juste avant la validation. Exigée par la page, la vérification des prérequis
     * se fait après recalcul, sous le verrou : la validation est refusée, l'étape n'avance pas, et le
     * jury soumis avec elle n'est pas enregistré.
     */
    public function test_validation_refused_on_fallen_prerequisites(): void {
        global $DB;
        $this->setup_activity();
        $this->redirectEmails();
        $dossier = $this->defense_approved();
        $jury = these_get_jury($dossier->id);
        $DB->set_field('these_dossier', 'title', 'Titre modifié', ['id' => $dossier->id]);
        $dossier = $this->reload($dossier->id);

        $newjury = $jury;
        $newjury[2] = clone $jury[2];
        $newjury[2]->fullname = 'Nouveau Membre';
        try {
            reviews::validate_step($this->these, $this->cm, $dossier, $this->deve->id, [], '', null, [
                'prerequisites' => true, 'jury' => $newjury,
            ]);
            $this->fail('Validation acceptée sur des prérequis tombés');
        } catch (\moodle_exception $e) {
            $this->assertSame('prerequisitesmissing', $e->errorcode);
        }
        $this->assertEquals(THESE_STATUS_DEFENSE_APPROVED, $this->reload($dossier->id)->status);
        $this->assertSame(
            array_column($jury, 'fullname'),
            array_column(these_get_jury($dossier->id), 'fullname'),
            'jury enregistré malgré l\'échec de la validation'
        );
    }

    /**
     * Le jury transmis avec la validation est enregistré dans la même opération quand elle réussit.
     */
    public function test_jury_saved_with_validation(): void {
        $this->setup_activity();
        $this->redirectEmails();
        $dossier = $this->defense_approved();
        $jury = these_get_jury($dossier->id);
        $jury[2] = clone $jury[2];
        $jury[2]->fullname = 'Nouveau Membre';
        $jury[2]->email = 'nouveau@example.com';
        $validated = reviews::validate_step($this->these, $this->cm, $dossier, $this->deve->id, [
            'agreement' => json_encode(['defvdate' => time(), 'mobility' => 1]),
        ], '', null, ['prerequisites' => true, 'jury' => $jury]);
        $this->assertEquals(THESE_STATUS_DEFENSE_VALIDATED, $validated->status);
        $this->assertContains('Nouveau Membre', array_column(these_get_jury($dossier->id), 'fullname'));
    }

    /**
     * Le signataire signe les documents qu'il a vus : l'empreinte des documents présentés change
     * avec leur contenu ou leur liste, et une signature dont le document a changé sous le verrou
     * depuis l'affichage est refusée, sans rien enregistrer.
     */
    public function test_signature_refused_when_document_changed(): void {
        global $DB;
        $this->setup_activity();
        $this->redirectEmails();
        $dossier = $this->defense_approved();
        $dossier = these_validate_step($this->these, $this->cm, $dossier, $this->deve->id, [
            'agreement' => json_encode(['defvdate' => time(), 'mobility' => 1]),
        ], '', $this->signature());
        $doctypes = ['signaletique', 'conclusions'];
        $shown = signatures::presented_documents_hash($dossier, $doctypes, 'president');
        $this->assertSame($shown, signatures::presented_documents_hash($dossier, $doctypes, 'president'));
        $this->assertNotSame($shown, signatures::presented_documents_hash($dossier, ['signaletique'], 'president'));
        $expected = signatures::presented_hash($dossier, 'conclusions', 'president');

        // Les conclusions changent entre l'affichage (lundi) et l'envoi (mardi).
        $DB->set_field('these_dossier', 'conclusions', 'Conclusions corrigées.', ['id' => $dossier->id]);
        $this->assertNotSame($shown, signatures::presented_documents_hash($this->reload($dossier->id), $doctypes, 'president'));
        try {
            signatures::sign_document(
                $this->context,
                $dossier,
                'conclusions',
                'president',
                0,
                'Pr Président',
                $this->signature()->png,
                'president@example.com',
                ['expectedhash' => $expected]
            );
            $this->fail('Signature acceptée sur un document modifié');
        } catch (\moodle_exception $e) {
            $this->assertSame('signdocumentschanged', $e->errorcode);
        }
        $this->assertTrue(empty(these_get_signatures($dossier->id)['conclusions:president']->timesigned));

        // Document inchangé depuis l'affichage : signé.
        $current = $this->reload($dossier->id);
        signatures::sign_document(
            $this->context,
            $current,
            'conclusions',
            'president',
            0,
            'Pr Président',
            $this->signature()->png,
            'president@example.com',
            [
                'expectedhash' => signatures::presented_hash($current, 'conclusions', 'president'),
            ]
        );
        $this->assertNotEmpty(these_get_signatures($dossier->id)['conclusions:president']->timesigned);
    }

    /**
     * Deux signataires sur le même emplacement au même instant : relue sous le verrou, la signature
     * déjà apposée n'est pas remplacée par la seconde.
     */
    public function test_signature_not_replaced_under_lock(): void {
        $this->setup_activity();
        $this->redirectEmails();
        $dossier = $this->defense_approved();
        $first = these_get_signatures($dossier->id)['grid:director'];
        $this->assertNotEmpty($first->timesigned);
        try {
            signatures::sign_document(
                $this->context,
                $dossier,
                'grid',
                'director',
                $this->deve->id,
                'Autre agent',
                $this->signature()->png,
                '',
                ['unsigned' => true]
            );
            $this->fail('Emplacement déjà signé remplacé');
        } catch (\moodle_exception $e) {
            $this->assertSame('signaturealreadysigned', $e->errorcode);
        }
        $this->assertSame($first->signername, these_get_signatures($dossier->id)['grid:director']->signername);
    }

    /**
     * Jamais d'emplacement signé sans image ni nom (signature en ligne ou sur place) ; un scan, signé
     * à la main, n'a pas d'image.
     */
    public function test_no_signature_without_image(): void {
        $this->setup_activity();
        $this->redirectEmails();
        $dossier = $this->generator->create_dossier($this->these, $this->student->id, [
            'status' => THESE_STATUS_SUBJECT_SUBMITTED, 'directorid' => $this->director->id, 'title' => 'Sujet',
        ]);
        foreach ([[null, 'Nom'], ['', 'Nom'], [$this->signature()->png, ' ']] as [$png, $name]) {
            try {
                signatures::sign_document($this->context, $dossier, 'subject', 'director', $this->director->id, $name, $png);
                $this->fail('Signature sans image ni nom acceptée');
            } catch (\moodle_exception $e) {
                $this->assertSame('signaturemissing', $e->errorcode);
            }
        }
        $this->assertArrayNotHasKey('subject:director', these_get_signatures($dossier->id));
        signatures::sign_document($this->context, $dossier, 'subject', 'director', 0, 'Pr Durand', '', '', [
            'method' => 'scan', 'verifiedby' => $this->deve->id,
        ]);
        $this->assertNotEmpty(these_get_signatures($dossier->id)['subject:director']->timesigned);
    }

    /**
     * Président du jury remplacé après sa signature : sa signature des conclusions, dont l'empreinte
     * ne contient pas son nom, est supprimée et tracée, et le nouveau président est invité.
     * Directeur remplacé : ses signatures non scellées tombent aussi (grille, contrat, conclusions).
     */
    public function test_president_and_director_replaced(): void {
        global $DB;
        $this->setup_activity();
        $sink = $this->redirectEmails();
        $dossier = $this->defense_approved();
        $dossier = these_validate_step($this->these, $this->cm, $dossier, $this->deve->id, [
            'agreement' => json_encode(['defvdate' => time(), 'mobility' => 1]),
        ], '', $this->signature());
        signatures::sign_document(
            $this->context,
            $dossier,
            'conclusions',
            'president',
            0,
            'Pr Président',
            $this->signature()->png,
            'president@example.com'
        );
        $this->assertNotEmpty(these_get_signatures($dossier->id)['conclusions:president']->timesigned);

        // Même président, autre membre modifié : sa signature reste.
        $jury = these_get_jury($dossier->id);
        $jury[2]->institution = 'Autre école';
        these_save_jury($dossier->id, $jury);
        $this->assertNotEmpty(these_get_signatures($dossier->id)['conclusions:president']->timesigned);

        // Nouveau président.
        $sink->clear();
        $jury = these_get_jury($dossier->id);
        $jury[0]->fullname = 'Nora Nouvelle';
        $jury[0]->email = 'nouvelle@example.com';
        these_save_jury($dossier->id, $jury);
        $signature = these_get_signatures($dossier->id)['conclusions:president'] ?? null;
        $this->assertTrue(empty($signature->timesigned));
        $this->assertSame('nouvelle@example.com', $signature->signeremail);
        $this->assertContains('nouvelle@example.com', array_column($sink->get_messages(), 'to'));
        $this->assertTrue($DB->record_exists_select(
            'these_log',
            'dossierid = ? AND logaction = ? AND ' . $DB->sql_like('remark', '?'),
            [$dossier->id, 'signaturesinvalidated', get_string('signaturesinvalidatedpresident', 'mod_these') . '%']
        ));

        // Nouveau directeur : les signatures non scellées de l'ancien tombent.
        $this->assertNotEmpty(these_get_signatures($dossier->id)['grid:director']->timesigned);
        $newdirector = $this->getDataGenerator()->create_and_enrol($this->course, 'teacher');
        $dossier = $this->reload($dossier->id);
        $invalidated = null;
        dossiers::edit_dossier($this->these, $this->cm, $dossier, [
            'directorid' => $newdirector->id, 'defensedate' => (int) $dossier->defensedate,
        ], these_get_jury($dossier->id), $this->deve->id, $invalidated);
        foreach (['contract:director', 'conclusions:director'] as $key) {
            $this->assertContains($key, $invalidated);
            $this->assertTrue(empty(these_get_signatures($dossier->id)[$key]->timesigned), $key);
        }
        // La grille, signée du seul directeur, est scellée : elle n'est pas touchée.
        $this->assertNotNull(\mod_these\local\seals::get_sealed_document($this->context, $dossier->id, 'grid'));
        $this->assertNotContains('grid:director', $invalidated);
    }

    /**
     * La validation des études (DEFV, A6), lue dans these_a6, est imprimée sur la fiche signalétique
     * et l'agrément administratif sans entrer dans leur empreinte : la modifier invalide leurs
     * signatures non scellées, pas celle du directeur sur l'agrément scientifique ; la même valeur
     * enregistrée de nouveau ne change rien.
     */
    public function test_a6_change_invalidates_printed_documents(): void {
        $this->setup_activity();
        $this->redirectEmails();
        \mod_these\local\a6::set_for_user($this->student->id, make_timestamp(2025, 6, 2, 12), 'lyon', $this->deve->id);
        $dossier = $this->defense_approved();
        $dossier = these_validate_step($this->these, $this->cm, $dossier, $this->deve->id, [
            'agreement' => json_encode(['defvdate' => time(), 'mobility' => 1]),
        ], '', $this->signature());
        signatures::sign_document(
            $this->context,
            $dossier,
            'signaletique',
            'president',
            0,
            'Pr Président',
            $this->signature()->png,
            'president@example.com'
        );
        $signed = function () use ($dossier) {
            return array_keys(array_filter(these_get_signatures($dossier->id), function ($signature) {
                return !empty($signature->timesigned);
            }));
        };
        $this->assertContains('agreement:deve', $signed());
        $this->assertContains('signaletique:president', $signed());

        // Même saisie : rien ne change.
        \mod_these\local\a6::set_for_user($this->student->id, make_timestamp(2025, 6, 2, 12), 'lyon', $this->deve->id);
        $this->assertContains('signaletique:president', $signed());

        // Date de l'A6 corrigée.
        \mod_these\local\a6::set_for_user($this->student->id, make_timestamp(2025, 6, 3, 12), 'lyon', $this->deve->id);
        $this->assertNotContains('agreement:deve', $signed());
        $this->assertNotContains('signaletique:president', $signed());
        $this->assertContains('agreement:director', $signed());
        $this->assertContains('bordereau:student', $signed());
    }

    /**
     * Modèle retouché après le scellé pour l'université : la pièce envoyée garde sa mise en forme, et
     * les signatures qu'elle porte restent valables ; sans ce scellé, elles tombent au recalcul.
     */
    public function test_template_change_spares_university_sealed(): void {
        $this->setup_activity();
        $this->redirectEmails();
        $dossier = $this->defense_approved();
        $dossier = these_validate_step($this->these, $this->cm, $dossier, $this->deve->id, [
            'agreement' => json_encode(['defvdate' => time(), 'mobility' => 1]),
        ], '', $this->signature());
        $signature = these_get_signatures($dossier->id)['agreement:deve'];
        $this->assertNotEmpty($signature->timesigned);

        these_set_doctemplate(these_settings_scope($this->these), 'agreement', '<p>Agrément corrigé de {{student.lastname}}</p>');
        $this->assertTrue(\mod_these\local\seals::signature_template_changed($this->context, $dossier, $signature));

        // Pièce scellée pour l'université (envoyée) : la retouche ne la remet pas en cause.
        get_file_storage()->create_file_from_string([
            'contextid' => $this->context->id, 'component' => 'mod_these',
            'filearea' => \mod_these\local\university::FILEAREA, 'itemid' => $dossier->id,
            'filepath' => '/', 'filename' => 'agreement.pdf',
        ], '%PDF-1.4 pièce envoyée');
        $this->assertFalse(\mod_these\local\seals::signature_template_changed($this->context, $dossier, $signature));
        these_refresh_signatures($this->context, $dossier);
        $this->assertNotEmpty(these_get_signatures($dossier->id)['agreement:deve']->timesigned);
    }
}
