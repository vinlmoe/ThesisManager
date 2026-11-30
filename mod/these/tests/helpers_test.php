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

global $CFG;
require_once(__DIR__ . '/these_testcase.php');

/**
 * Fonctions utilitaires : composition du jury, numérotation DEVE, rendu d'un dossier à chaque
 * étape du circuit et suppression de l'instance.
 *
 * @package    mod_these
 * @copyright  2026 Sébastien Lefebvre
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     ::these_get_email_definitions
 * @covers     ::these_validate_jury
 * @covers     ::these_suggest_devenumber
 * @covers     ::these_render_dossier
 * @covers     \mod_these\local\rendering::spreadsheet_safe
 */
#[\PHPUnit\Framework\Attributes\CoversFunction('these_get_email_definitions')]
#[\PHPUnit\Framework\Attributes\CoversFunction('these_validate_jury')]
#[\PHPUnit\Framework\Attributes\CoversFunction('these_suggest_devenumber')]
#[\PHPUnit\Framework\Attributes\CoversFunction('these_render_dossier')]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_these\local\rendering::class)]
final class helpers_test extends these_testcase {
    /**
     * Export tableur : une cellule qui commence par =, +, -, @, une tabulation, un retour chariot ou
     * un saut de ligne est précédée d'une apostrophe ; les
     * autres valeurs restent telles quelles.
     */
    public function test_spreadsheet_safe(): void {
        $this->assertSame(
            ['title' => "'=HYPERLINK(\"http://x\")", 'student' => 'Camille', 'number' => "'-5", 'plus' => "'+1",
                'at' => "'@SUM", 'empty' => '', 'int' => 3, 'date' => '12/03/2026'],
            \mod_these\local\rendering::spreadsheet_safe(['title' => '=HYPERLINK("http://x")', 'student' => 'Camille',
                'number' => '-5', 'plus' => '+1', 'at' => '@SUM', 'empty' => '', 'int' => 3, 'date' => '12/03/2026'])
        );
        // Tabulation, retour chariot ou saut de ligne devant une formule : neutralisés aussi.
        $this->assertSame(
            ['tab' => "'\t=1+1", 'cr' => "'\r=1+1", 'lf' => "'\n@SUM(A1)", 'inner' => "Ligne 1\n=2"],
            \mod_these\local\rendering::spreadsheet_safe(['tab' => "\t=1+1", 'cr' => "\r=1+1", 'lf' => "\n@SUM(A1)",
                'inner' => "Ligne 1\n=2"])
        );
    }

    /**
     * Un et un seul président, un minimum de membres votants (directeur et invités exclus), des adresses valides.
     */
    public function test_validate_jury(): void {
        $this->resetAfterTest();
        $jury = $this->getDataGenerator()->get_plugin_generator('mod_these')->default_jury();
        // Président et membre votent ; le directeur et l'invité ne votent pas.
        $this->assertNull(these_validate_jury($jury, 2));
        $this->assertSame(get_string('juryminmembers', 'mod_these', 3), these_validate_jury($jury, 3));

        $nopresident = $jury;
        $nopresident[0] = clone $jury[0];
        $nopresident[0]->juryrole = 'member';
        $this->assertEquals(get_string('juryonepresident', 'mod_these'), these_validate_jury($nopresident, 2));

        $bademail = $jury;
        $bademail[2] = clone $jury[2];
        $bademail[2]->email = 'pas-une-adresse';
        $this->assertStringContainsString('Albert Membre', these_validate_jury($bademail, 2));
    }

    /**
     * Les lignes de jury au nom vide sont ignorées, les rôles inconnus ramenés à « membre du jury ».
     */
    public function test_extract_submitted_jury(): void {
        $members = these_extract_submitted_jury([
            'juryrole' => ['president', 'bogus', 'member'],
            'juryname' => ['  Paul  ', '', 'Albert'],
            'jurytitle' => ['Pr', '', ''],
            'juryinstitution' => ['', '', ''],
            'juryemail' => ['', '', ''],
        ]);
        $this->assertCount(2, $members);
        $this->assertEquals('Paul', $members[0]->fullname);
        $this->assertEquals('member', $members[1]->juryrole);
    }

    /**
     * Numérotation AAAA-NNN : premier numéro libre de l'année, unicité contrôlée.
     */
    public function test_devenumber(): void {
        $this->setup_activity();
        $year = userdate(time(), '%Y');
        $this->assertEquals($year . '-001', these_suggest_devenumber());

        $other = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $dossier = $this->generator->create_dossier($this->these, $this->student->id, ['devenumber' => $year . '-007']);
        $this->generator->create_dossier($this->these, $other->id, ['devenumber' => 'ANCIEN-12']);
        $this->assertEquals($year . '-008', these_suggest_devenumber());
        $this->assertTrue(these_devenumber_taken($year . '-007'));
        $this->assertFalse(these_devenumber_taken($year . '-007', $dossier->id));
    }

    /**
     * Le dossier se rend à chaque statut, pour chaque acteur, sans erreur ni chaîne manquante,
     * et ne propose à chacun que ses propres actions.
     */
    public function test_render_dossier_at_every_status(): void {
        global $PAGE;
        $this->setup_activity();
        $PAGE->set_url(new \moodle_url('/mod/these/dossier.php', ['id' => $this->cm->id]));
        $dossier = $this->generator->create_dossier($this->these, $this->student->id, [
            'directorid' => $this->director->id, 'proposeddate' => time(), 'devenumber' => '2026-001',
        ]);
        these_save_jury($dossier->id, $this->generator->default_jury());
        these_log($dossier->id, $this->deve->id, 'returnedtodirector', 0, 0, 'Motif');

        foreach (these_all_statuses() as $status) {
            $dossier->status = $status;
            $dossier->cancelledfromstatus = THESE_STATUS_ACTIVE;
            foreach ([$this->student, $this->director, $this->deve, $this->librarian] as $user) {
                $rights = these_get_rights($this->context, $dossier, $user->id);
                $html = these_render_dossier($this->these, $this->cm, $this->context, $dossier, $rights);
                $this->assertStringNotContainsString('[[', $html, "Chaîne manquante au statut $status");
                $actions = these_get_dossier_actions($this->cm, $dossier, $rights);
                $steps = these_review_steps();
                if (isset($steps[$status])) {
                    $this->assertSame(
                        these_user_can_act($dossier, $rights),
                        array_key_exists(get_string('review' . $steps[$status]['key'], 'mod_these'), $actions)
                    );
                }
            }
        }
        $this->assertDebuggingNotCalled();
    }

    /**
     * La suppression de l'instance emporte dossiers, jury, historique et modèles de courriels.
     */
    public function test_delete_instance(): void {
        global $DB;
        $this->setup_activity();
        $dossier = $this->generator->create_dossier($this->these, $this->student->id);
        these_save_jury($dossier->id, $this->generator->default_jury());
        these_log($dossier->id, $this->student->id, 'created', 0, 0);
        these_save_email_template($this->these->id, 'reminder', 'Sujet', 'Corps');

        course_delete_module($this->cm->id);
        $this->assertFalse($DB->record_exists('these_dossier', ['id' => $dossier->id]));
        $this->assertFalse($DB->record_exists('these_jury', ['dossierid' => $dossier->id]));
        $this->assertFalse($DB->record_exists('these_log', ['dossierid' => $dossier->id]));
        $this->assertFalse($DB->record_exists('these_email_template', ['theseid' => $this->these->id]));
    }

    /**
     * La réinitialisation du cours ne supprime les dossiers que si l'option est cochée.
     */
    public function test_reset_userdata(): void {
        global $DB;
        $this->setup_activity();
        $this->generator->create_dossier($this->these, $this->student->id);

        $this->assertEquals([], these_reset_userdata((object) ['courseid' => $this->course->id, 'reset_these_dossiers' => 0]));
        $this->assertEquals(1, $DB->count_records('these_dossier', ['theseid' => $this->these->id]));

        these_reset_userdata((object) ['courseid' => $this->course->id, 'reset_these_dossiers' => 1]);
        $this->assertEquals(0, $DB->count_records('these_dossier', ['theseid' => $this->these->id]));
    }

    /**
     * Le formulaire rechargé conserve le rôle enregistré de chaque membre du jury (régression :
     * une valeur par défaut posée sur les lignes répétées écrasait le président) ; président et
     * directeur ont leur ligne figée, les autres lignes ne proposent que membre ou invité.
     */
    public function test_jury_form_keeps_saved_roles(): void {
        $this->setup_activity();
        $jury = $this->generator->default_jury();
        $form = new \mod_these\form\dossier_edit_form(null, [
            'directors' => [0 => ''],
            'theseid' => $this->these->id,
            'minjury' => 2,
            'jurycount' => count($jury),
        ]);
        $form->set_data(these_jury_form_data($jury));
        $property = new \ReflectionProperty($form, '_form');
        if (PHP_VERSION_ID < 80100) {
            // Avant PHP 8.1, une propriété protégée n'est lisible par réflexion qu'après ce déverrouillage.
            $property->setAccessible(true);
        }
        $mform = $property->getValue($form);
        // Président et directeur : fonctions figées sur les deux premières lignes.
        $this->assertSame('hidden', $mform->getElement('juryrole[0]')->getType());
        $this->assertSame('president', $mform->getElement('juryrole[0]')->getValue());
        $this->assertSame('director', $mform->getElement('juryrole[1]')->getValue());
        foreach (['juryrolepresident', 'juryroledirector'] as $i => $label) {
            $this->assertStringContainsString(get_string($label, 'mod_these'), $mform->getElement("juryrolelabel[$i]")->_text);
        }
        foreach ($jury as $i => $member) {
            if ($i >= 2) {
                $this->assertEquals([$member->juryrole], $mform->getElement("juryrole[$i]")->getValue());
            }
        }
        // Lignes suivantes : membre du jury ou invité seulement ; une ligne vide affiche « Membre du jury ».
        $extra = $mform->getElement('juryrole[' . count($jury) . ']');
        $this->assertNull($extra->getValue());
        $this->assertSame(['member', 'guest'], array_map(function ($option) {
            return $option['attr']['value'];
        }, $extra->_options));
    }

    /**
     * Chaque courriel personnalisable a son libellé, son objet et son corps par défaut, en français
     * et en anglais (la page « Courriels » les affiche tous).
     */
    public function test_email_strings_exist(): void {
        global $CFG;
        foreach (['en', 'fr'] as $lang) {
            $string = [];
            include($CFG->dirroot . '/mod/these/lang/' . $lang . '/these.php');
            foreach (these_get_email_definitions() as $key => $definition) {
                foreach (['emailkey' . $key, $definition['subjectstring'], $definition['bodystring']] as $identifier) {
                    $this->assertArrayHasKey($identifier, $string, "$lang : $identifier");
                }
            }
        }
    }
}
