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

use mod_these\local\jurors;

/**
 * Annuaire du jury, composition et éligibilité du jury, notification et accès des membres.
 *
 * @package    mod_these
 * @copyright  2026 Sébastien Lefebvre
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_these\local\jurors
 * @covers     ::these_extract_submitted_jury
 * @covers     ::these_validate_jury
 * @covers     ::these_save_jury
 * @covers     ::these_notify_jury
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_these\local\jurors::class)]
#[\PHPUnit\Framework\Attributes\CoversFunction('these_extract_submitted_jury')]
#[\PHPUnit\Framework\Attributes\CoversFunction('these_validate_jury')]
#[\PHPUnit\Framework\Attributes\CoversFunction('these_save_jury')]
#[\PHPUnit\Framework\Attributes\CoversFunction('these_notify_jury')]
final class jury_directory_test extends these_testcase {
    /**
     * Enseignant de l'annuaire.
     *
     * @param string $lastname
     * @param string $status
     * @param string $title
     * @return int
     */
    private function juror(string $lastname, string $status, string $title = 'Pr'): int {
        return jurors::save((object) ['title' => $title, 'lastname' => $lastname, 'firstname' => 'Jean',
            'email' => strtolower($lastname) . '@example.org', 'status' => $status, 'institution' => 'VetAgro Sup', 'active' => 1]);
    }

    /**
     * Statuts, présidence, options de l'annuaire, import CSV.
     */
    public function test_directory(): void {
        $this->resetAfterTest();
        $this->assertCount(8, jurors::statuses());
        foreach (['mcfhdr', 'pr', 'premerite', 'mcfemerite'] as $status) {
            $this->assertTrue(jurors::can_preside($status), $status);
        }
        foreach (['ir', 'mcf', 'mcfstag', 'prstag', 'other', ''] as $status) {
            $this->assertFalse(jurors::can_preside($status), $status);
        }
        $pr = $this->juror('Martin', 'pr');
        $mcf = $this->juror('Bernard', 'mcf', 'Dr');
        $retired = jurors::save((object) ['title' => 'Pr', 'lastname' => 'Ancien', 'firstname' => 'Paul', 'email' => '',
            'status' => 'premerite', 'institution' => '', 'active' => 0]);
        $this->assertArrayHasKey($pr, jurors::options());
        $this->assertArrayHasKey($mcf, jurors::options());
        $this->assertArrayNotHasKey($mcf, jurors::options(true));
        $this->assertArrayNotHasKey($retired, jurors::options());
        $this->assertArrayHasKey($retired, jurors::options(false, [$retired]));
        $this->assertSame('Pr MARTIN Jean', jurors::name(jurors::get($pr)));

        $result = jurors::import_csv("title;lastname;firstname;email;status;institution\n"
            . "Pr;Martin;Jean;martin@example.org;" . get_string('jurystatuspremerite', 'mod_these') . ";VetAgro Sup\n"
            . "Dr;Petit;Anne;anne.petit@example.org;mcfhdr;ENVT\n"
            . "Xx;Faux;Nom;;pr;\n");
        $this->assertSame(1, $result->created);
        $this->assertSame(1, $result->updated);
        $this->assertCount(1, $result->errors);
        $this->assertSame('premerite', jurors::get($pr)->status);

        // Matière : colonne facultative, gardée quand le fichier n'en a pas.
        jurors::import_csv("title;lastname;firstname;email;status;institution;discipline\n"
            . "Pr;Martin;Jean;martin@example.org;pr;VetAgro Sup;Anatomie\n");
        $this->assertSame('Anatomie', jurors::get($pr)->discipline);
        jurors::import_csv("title;lastname;firstname;email;status;institution\nPr;Martin;Jean;martin@example.org;pr;VetAgro Sup\n");
        $this->assertSame('Anatomie', jurors::get($pr)->discipline);
    }

    /**
     * Enseignant de l'établissement choisi dans l'annuaire : ses nom, titre, statut, établissement et
     * adresse en sont repris, quoi que portent les champs de saisie ; il est éligible d'office, sauf à
     * la présidence si son statut ne l'y autorise pas. Une fiche inconnue laisse la ligne à la saisie.
     */
    public function test_jury_member_from_directory(): void {
        $this->resetAfterTest();
        $pr = $this->juror('Martin', 'pr');
        $mcf = $this->juror('Durand', 'mcf', 'Dr');
        $data = [
            'juryrole' => [0 => 'president', 1 => 'director', 2 => 'member'],
            'jurorid' => [0 => $pr, 1 => 0, 2 => $mcf],
            'juryname' => [0 => 'ignoré', 1 => 'Jean Bernard', 2 => ''],
            'jurystatus' => [0 => 'mcf', 1 => 'mcf', 2 => ''],
            'juryinstitution' => [0 => '', 1 => 'VetAgro Sup', 2 => ''],
            'juryemail' => [0 => '', 1 => 'bernard@example.org', 2 => ''],
        ];
        $members = these_extract_submitted_jury($data);
        $this->assertCount(3, $members);
        $this->assertSame('Jean MARTIN', $members[0]->fullname);
        $this->assertSame('Pr', $members[0]->jurytitle);
        $this->assertSame('pr', $members[0]->jurystatus);
        $this->assertSame('VetAgro Sup', $members[0]->institution);
        $this->assertSame('martin@example.org', $members[0]->email);
        $this->assertSame($pr, (int) $members[0]->jurorid);
        $this->assertSame(0, (int) $members[1]->jurorid);
        $this->assertSame('Jean DURAND', $members[2]->fullname);
        $this->assertNull(these_validate_jury($members, 2));
        $this->assertSame('ok', these_jury_eligibility($members[0]));
        $this->assertSame('ok', these_jury_eligibility($members[2]));

        // Le formulaire repropose l'enseignant de l'annuaire ; le même enseignant ne siège pas deux fois.
        $form = \mod_these\local\juryform::jury_form_data($members);
        $this->assertSame([$pr, 0, $mcf], $form['jurorid']);
        $twice = $data;
        $twice['jurorid'][2] = $pr;
        $this->assertStringContainsString('Jean MARTIN', these_validate_jury(these_extract_submitted_jury($twice), 2));
        // Un maître de conférences sans HDR ne préside pas.
        $data['jurorid'][0] = $mcf;
        $data['jurorid'][2] = $pr;
        $this->assertStringContainsString('Jean DURAND', these_validate_jury(these_extract_submitted_jury($data), 2));
        // Fiche inconnue : la ligne est une saisie.
        $data['jurorid'][0] = $pr + $mcf + 1000;
        $data['juryname'][0] = 'Paul Saisi';
        $data['jurystatus'][0] = 'pr';
        $manual = these_extract_submitted_jury($data)[0];
        $this->assertSame('Paul Saisi', $manual->fullname);
        $this->assertSame(0, (int) $manual->jurorid);
    }

    /**
     * Saisie manuelle du jury : nom et statut de chaque membre (liste des statuts), titre déduit du
     * statut, éligibilité des membres votants vérifiée par la DEVE.
     */
    public function test_jury_composition(): void {
        $this->resetAfterTest();
        $data = [
            'juryrole' => [0 => 'president', 1 => 'director', 2 => 'member', 3 => 'guest'],
            'juryname' => [0 => 'Jean Martin', 1 => 'Jean Bernard', 2 => 'Claire Dupont', 3 => 'Luc Invité'],
            'jurystatus' => [0 => 'pr', 1 => 'mcf', 2 => 'ph', 3 => ''],
            'juryinstitution' => [0 => 'VetAgro Sup', 1 => 'VetAgro Sup', 2 => 'Hospices civils', 3 => ''],
            'juryemail' => [0 => 'martin@example.org', 1 => 'bernard@example.org', 2 => 'claire@example.org', 3 => ''],
        ];
        $members = these_extract_submitted_jury($data);
        $this->assertCount(4, $members);
        $this->assertSame('Jean Martin', $members[0]->fullname);
        $this->assertSame('pr', $members[0]->jurystatus);
        $this->assertSame('Pr', $members[0]->jurytitle);
        $this->assertSame('Dr', $members[2]->jurytitle);
        $this->assertSame('martin@example.org', $members[0]->email);
        $this->assertSame(0, (int) $members[0]->jurorid);
        $this->assertNull(these_validate_jury($members, 2));
        // Tout membre votant est à vérifier par la DEVE ; le directeur et l'invité ne votent pas.
        $this->assertSame('tocheck', these_jury_eligibility($members[0]));
        $this->assertSame('ok', these_jury_eligibility($members[1]));
        $this->assertNotNull(these_validate_jury($members, 3));
        $this->assertSame('tocheck', these_jury_eligibility($members[2]));
        $this->assertSame('ok', these_jury_eligibility($members[3]));

        // Liste des statuts : ceux de l'annuaire, puis ceux ajoutés (PH, CR, DR) ; pas de statut libre.
        $this->assertSame(
            array_merge(array_keys(\mod_these\local\jurors::statuses()), ['ph', 'cr', 'dr']),
            array_keys(\mod_these\local\jury::member_statuses())
        );
        $this->assertSame('premerite', \mod_these\local\jury::normalise_status('premerite'));
        $this->assertSame('', \mod_these\local\jury::normalise_status('other'));

        // Présidence : un maître de conférences sans HDR ne préside pas, qu'il vienne de l'annuaire ou non ;
        // un statut ajouté à la liste est laissé à la vérification de la DEVE.
        $president = (object) ['juryrole' => 'president', 'fullname' => 'Jean BERNARD', 'jurystatus' => 'mcf', 'jurorid' => 12];
        $this->assertSame('ko', these_jury_eligibility($president));
        $president->jurorid = 0;
        $this->assertSame('ko', these_jury_eligibility($president));
        $president->jurystatus = 'mcfhdr';
        $this->assertSame('tocheck', these_jury_eligibility($president));
        $president->jurystatus = 'ph';
        $this->assertSame('tocheck', these_jury_eligibility($president));
        $president->jurystatus = 'pr';
        $president->jurorid = 12;
        $this->assertSame('ok', these_jury_eligibility($president));

        // Chaque membre déclare son statut, directeur compris ; seul un invité peut ne pas en avoir.
        $nostatus = $data;
        $nostatus['jurystatus'][1] = '';
        $this->assertStringContainsString('Jean Bernard', these_validate_jury(these_extract_submitted_jury($nostatus), 2));
        $nostatus = $data;
        $nostatus['jurystatus'][2] = 'other';
        $this->assertStringContainsString('Claire Dupont', these_validate_jury(these_extract_submitted_jury($nostatus), 2));
        // Pas deux fois la même personne.
        $twice = $data;
        $twice['juryemail'][2] = 'Martin@example.org';
        $this->assertSame(
            get_string('juryduplicate', 'mod_these', 'Claire Dupont'),
            these_validate_jury(these_extract_submitted_jury($twice), 2)
        );

        // Président et directeur figés sur les deux premières lignes : ailleurs, ce sont des membres ;
        // sans directeur, le jury est refusé.
        $moved = $data;
        $moved['juryrole'][2] = 'president';
        $this->assertSame('member', these_extract_submitted_jury($moved)[2]->juryrole);
        $nodirector = $data;
        unset($nodirector['juryname'][1]);
        $this->assertSame(
            get_string('juryonedirector', 'mod_these'),
            these_validate_jury(these_extract_submitted_jury($nodirector), 2)
        );
        $this->assertSame([0, 1, 2], array_keys(\mod_these\local\juryform::form_rows([
            (object) ['juryrole' => 'member'], (object) ['juryrole' => 'director'], (object) ['juryrole' => 'president'],
        ])));

        // Validation de l'éligibilité par la DEVE : chaque membre votant coché.
        $data['juryeligible'] = [0 => 1, 1 => 1, 2 => 0, 3 => 0];
        $members = these_extract_submitted_jury($data, true);
        $this->assertStringContainsString('Claire Dupont', these_validate_jury_eligibility($members));
        $data['juryeligible'][2] = 1;
        $this->assertNull(these_validate_jury_eligibility(these_extract_submitted_jury($data, true)));
    }

    /**
     * Le même membre garde son accès et sa validation ; la notification donne l'accès aux
     * documents, une seule fois sauf renvoi.
     */
    public function test_notification_and_access(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setup_activity();
        $dossier = $this->generator->create_dossier($this->these, $this->student->id, [
            'status' => THESE_STATUS_DEFENSE_VALIDATED,
            'title' => 'Leptospirose',
        ]);
        $pr = $this->juror('Martin', 'pr');
        $members = [
            (object) ['juryrole' => 'president', 'fullname' => 'Jean MARTIN', 'jurytitle' => 'Pr', 'institution' => 'VetAgro Sup',
                'email' => 'martin@example.org', 'jurorid' => $pr, 'jurystatus' => 'pr', 'eligible' => true],
            (object) ['juryrole' => 'member', 'fullname' => 'Claire Dupont', 'jurytitle' => 'Dr', 'institution' => 'Clinique',
                'email' => 'claire@example.org', 'jurorid' => 0, 'jurystatus' => 'other', 'eligible' => true],
            (object) ['juryrole' => 'guest', 'fullname' => 'Luc Invité', 'jurytitle' => '', 'institution' => '',
                'email' => '', 'jurorid' => 0, 'jurystatus' => ''],
        ];
        these_save_jury($dossier->id, $members, $this->deve->id);
        $jury = these_get_jury($dossier->id);
        $this->assertEquals(1, $jury[0]->eligible);
        $this->assertEquals($this->deve->id, $jury[0]->eligibleby);

        $sink = $this->redirectEmails();
        $result = these_notify_jury($this->these, $this->cm, $dossier);
        $this->assertSame(2, $result->sent);
        $this->assertSame(['Luc Invité'], $result->missing);
        $messages = $sink->get_messages();
        $this->assertCount(2, $messages);
        $this->assertStringContainsString('jury.php?token=', quoted_printable_decode($messages[0]->body));
        $sink->clear();

        $jury = these_get_jury($dossier->id);
        $first = $this->token_sent_to($messages, 'martin@example.org', 'jury.php');
        $this->assertSame(these_token_hash($first), $jury[0]->accesstoken);
        $this->assertNotEmpty($jury[0]->notifiedtime);
        $access = these_get_jury_access($first);
        $this->assertSame((int) $dossier->id, (int) $access->dossier->id);
        $this->assertNull(these_get_jury_access('inconnu'));
        $this->assertNull(these_get_jury_access($jury[0]->accesstoken));

        // Déjà prévenus : rien de plus, sauf renvoi, qui remplace le lien.
        $this->assertSame(0, these_notify_jury($this->these, $this->cm, $dossier)->sent);
        $this->assertSame(2, these_notify_jury($this->these, $this->cm, $dossier, true)->sent);
        $token = $this->token_sent_to($sink->get_messages(), 'martin@example.org', 'jury.php');
        $this->assertNull(these_get_jury_access($first));
        $this->assertNotNull(these_get_jury_access($token));
        $hash = these_get_jury($dossier->id)[0]->accesstoken;

        // Jury modifié par l'étudiant : le même membre garde son lien et sa validation ; un
        // changement de rôle demande une nouvelle validation.
        $members[1]->juryrole = 'director';
        unset($members[0]->eligible, $members[1]->eligible);
        these_save_jury($dossier->id, $members);
        $jury = these_get_jury($dossier->id);
        $this->assertSame($hash, $jury[0]->accesstoken);
        $this->assertEquals(1, $jury[0]->eligible);
        $this->assertEquals(0, $jury[1]->eligible);

        // Dossier abandonné : plus d'accès.
        $DB->set_field('these_dossier', 'status', THESE_STATUS_CANCELLED, ['id' => $dossier->id]);
        $this->assertNull(these_get_jury_access($token));
        $sink->close();
    }

    /**
     * Pas de lien mort : un jury modifié sur un dossier clos n'est pas prévenu ; après un abandon,
     * qui annule les liens, la réouverture permet de prévenir de nouveau les membres.
     */
    public function test_no_dead_jury_links(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setup_activity();
        $sink = $this->redirectEmails();
        $dossier = $this->generator->create_dossier($this->these, $this->student->id, [
            'status' => THESE_STATUS_DEFENSE_VALIDATED, 'title' => 'Leptospirose', 'directorid' => $this->director->id,
        ]);
        $members = $this->generator->default_jury();
        foreach ($members as $member) {
            $member->eligible = true;
        }
        these_save_jury($dossier->id, $members, $this->deve->id);
        $this->assertSame(3, these_notify_jury($this->these, $this->cm, $dossier)->sent);

        // Abandon puis réouverture : liens annulés, notification à refaire.
        $dossier = \mod_these\local\dossiers::cancel_dossier($dossier, $this->deve->id, 'Abandon');
        $this->assertSame([0, 0, 0, 0], array_map('intval', array_column(these_get_jury($dossier->id), 'notifiedtime')));
        $dossier = \mod_these\local\dossiers::reopen_dossier($this->reload($dossier->id), $this->deve->id);
        $sink->clear();
        $this->assertSame(3, these_notify_jury($this->these, $this->cm, $dossier)->sent);

        // Dossier clos : la DEVE corrige le jury, personne n'est prévenu.
        $DB->set_field('these_dossier', 'status', THESE_STATUS_CLOSED, ['id' => $dossier->id]);
        $dossier = $this->reload($dossier->id);
        $this->assertFalse(\mod_these\local\juryaccess::jury_notifiable($dossier));
        $sink->clear();
        $jury = these_get_jury($dossier->id);
        $jury[2] = clone $jury[2];
        $jury[2]->fullname = 'Nouveau Membre';
        $jury[2]->email = 'nouveau@example.org';
        \mod_these\local\dossiers::edit_dossier($this->these, $this->cm, $dossier, ['defensedate' => 0], $jury, $this->deve->id);
        $this->assertNotContains('nouveau@example.org', array_column($sink->get_messages(), 'to'));
        $sink->close();
    }

    /**
     * Compte rattaché à un membre : au choix dans l'annuaire et à la validation d'éligibilité par la
     * DEVE, jamais par la seule saisie de l'étudiant ; conservé d'une saisie à l'autre, recalculé
     * quand l'adresse change ; aucun pour une adresse partagée par plusieurs comptes.
     */
    public function test_member_account_attachment(): void {
        $this->resetAfterTest();
        $this->setup_activity();
        $dossier = $this->generator->create_dossier($this->these, $this->student->id, ['status' => THESE_STATUS_DEFENSE_VALIDATED]);
        $martin = $this->getDataGenerator()->create_user(['email' => 'Martin@example.org']);
        $claire = $this->getDataGenerator()->create_user(['email' => 'claire@example.org']);
        $claire2 = $this->getDataGenerator()->create_user(['email' => 'claire.dupont@example.org']);
        $this->getDataGenerator()->create_user(['email' => 'double@example.org']);
        $this->getDataGenerator()->create_user(['email' => 'double@example.org']);
        $pr = $this->juror('Martin', 'pr');
        $members = [
            (object) ['juryrole' => 'president', 'fullname' => 'Jean MARTIN', 'jurytitle' => 'Pr', 'institution' => 'VetAgro Sup',
                'email' => 'martin@example.org', 'jurorid' => $pr, 'jurystatus' => 'pr'],
            (object) ['juryrole' => 'member', 'fullname' => 'Claire Dupont', 'jurytitle' => 'Dr', 'institution' => 'Clinique',
                'email' => 'claire@example.org', 'jurorid' => 0, 'jurystatus' => 'other'],
            (object) ['juryrole' => 'guest', 'fullname' => 'Luc Double', 'jurytitle' => '', 'institution' => '',
                'email' => 'double@example.org', 'jurorid' => 0, 'jurystatus' => ''],
        ];
        $userids = function () use ($dossier) {
            return array_map('intval', array_column(these_get_jury($dossier->id), 'userid'));
        };

        // Saisie de l'étudiant : seul l'enseignant choisi dans l'annuaire est rattaché.
        these_save_jury($dossier->id, $members);
        $this->assertSame([(int) $martin->id, 0, 0], $userids());

        // Validation de l'éligibilité par la DEVE : le membre extérieur est rattaché, pas l'adresse ambiguë.
        foreach ($members as $member) {
            $member->eligible = true;
        }
        these_save_jury($dossier->id, $members, $this->deve->id);
        $this->assertSame([(int) $martin->id, (int) $claire->id, 0], $userids());

        // Nouvelle saisie de l'étudiant : rattachement conservé ; adresse changée : recalculé.
        foreach ($members as $member) {
            unset($member->eligible);
        }
        these_save_jury($dossier->id, $members);
        $this->assertSame([(int) $martin->id, (int) $claire->id, 0], $userids());
        $this->assertSame((int) $claire->id, \mod_these\local\jury::resolve_userid($members[1]));
        $members[1]->email = 'claire.dupont@example.org';
        these_save_jury($dossier->id, $members);
        $this->assertSame([(int) $martin->id, 0, 0], $userids(), 'nouvelle adresse non validée');
        $members[1]->eligible = true;
        these_save_jury($dossier->id, $members, $this->deve->id);
        $this->assertSame([(int) $martin->id, (int) $claire2->id, 0], $userids());
    }

    /**
     * L'étudiant ne peut pas figurer dans son jury : une adresse égale à la sienne (y compris par la
     * fiche d'annuaire choisie) est refusée à la validation du formulaire, et l'enregistrement ne
     * rattache jamais un membre au compte de l'étudiant, même validé par la DEVE.
     */
    public function test_student_never_in_own_jury(): void {
        $this->resetAfterTest();
        $this->setup_activity();
        $dossier = $this->generator->create_dossier($this->these, $this->student->id, ['status' => THESE_STATUS_DEFENSE_SUBMITTED]);
        $pr = $this->juror('Martin', 'pr');
        $members = [
            (object) ['juryrole' => 'president', 'fullname' => 'Jean MARTIN', 'jurytitle' => 'Pr', 'institution' => 'VetAgro Sup',
                'email' => 'martin@example.org', 'jurorid' => $pr, 'jurystatus' => 'pr'],
            (object) ['juryrole' => 'director', 'fullname' => 'Directeur', 'jurytitle' => 'Dr', 'institution' => '',
                'email' => '', 'jurorid' => 0, 'jurystatus' => 'mcf'],
            (object) ['juryrole' => 'member', 'fullname' => 'Faux Membre', 'jurytitle' => 'Dr', 'institution' => 'Clinique',
                'email' => strtoupper($this->student->email), 'jurorid' => 0, 'jurystatus' => 'other'],
            (object) ['juryrole' => 'member', 'fullname' => 'Paul Membre', 'jurytitle' => 'Dr', 'institution' => 'Clinique',
                'email' => 'paul@example.org', 'jurorid' => 0, 'jurystatus' => 'other'],
        ];
        $error = \mod_these\local\jury::validate_jury($members, 2, $this->student->id);
        $this->assertSame(get_string('jurystudentemail', 'mod_these', 'Faux Membre'), $error);
        // Sans l'étudiant donné, la règle n'est pas contrôlée (appels existants).
        $this->assertNull(\mod_these\local\jury::validate_jury($members, 2));

        // Fiche d'annuaire portant l'adresse de l'étudiant.
        $fake = \mod_these\local\jurors::save((object) ['title' => 'Dr', 'lastname' => 'Faux', 'firstname' => 'Juré',
            'email' => $this->student->email, 'status' => 'mcf', 'institution' => '', 'active' => 1]);
        $withjuror = $members;
        $withjuror[2] = (object) ['juryrole' => 'member', 'fullname' => 'Juré FAUX', 'jurytitle' => 'Dr', 'institution' => '',
            'email' => 'autre@example.org', 'jurorid' => $fake, 'jurystatus' => 'mcf'];
        $this->assertSame(
            get_string('jurystudentemail', 'mod_these', 'Juré FAUX'),
            \mod_these\local\jury::validate_jury($withjuror, 2, $this->student->id)
        );

        // Enregistré malgré tout (import, ancien jury) et validé par la DEVE : jamais rattaché à l'étudiant.
        foreach ($members as $member) {
            $member->eligible = true;
        }
        these_save_jury($dossier->id, $members, $this->deve->id);
        these_save_jury($dossier->id, $withjuror, $this->deve->id);
        foreach (these_get_jury($dossier->id) as $member) {
            $this->assertNotEquals((int) $this->student->id, (int) $member->userid, $member->fullname);
        }
        $this->assertSame(0, \mod_these\local\jury::resolve_userid($members[2], $this->student->id));
        $this->assertSame((int) $this->student->id, \mod_these\local\jury::resolve_userid($members[2]));
    }

    /**
     * Un enseignant retiré de l'annuaire reste dans les jurys, détaché de l'annuaire.
     */
    public function test_delete_juror_keeps_jury(): void {
        $this->resetAfterTest();
        $this->setup_activity();
        $dossier = $this->generator->create_dossier($this->these, $this->student->id, []);
        $pr = $this->juror('Martin', 'pr');
        // Jury d'avant la saisie manuelle : membre repris de l'annuaire.
        these_save_jury($dossier->id, [(object) ['juryrole' => 'president', 'fullname' => 'Jean MARTIN', 'jurytitle' => 'Pr',
            'jurystatus' => 'pr', 'institution' => 'VetAgro Sup', 'email' => 'martin@example.org', 'jurorid' => $pr]]);
        jurors::delete($pr);
        $jury = these_get_jury($dossier->id);
        $this->assertSame('Jean MARTIN', $jury[0]->fullname);
        $this->assertEquals(0, $jury[0]->jurorid);
        $this->assertSame('pr', $jury[0]->jurystatus);
    }

    /**
     * Préremplissage : seuls les enseignants non éditeurs inscrits au cours et absents de l'annuaire
     * sont ajoutés ; ni la DEVE (enseignant éditeur), ni la bibliothèque, ni les étudiants.
     */
    public function test_prefill_from_course(): void {
        $this->resetAfterTest();
        $this->setup_activity();
        \mod_these\local\scopesettings::set(these_local_scope($this->these), ['institution' => 'VetAgro Sup']);
        $known = $this->getDataGenerator()->create_and_enrol($this->course, 'teacher', ['email' => 'connu@example.org']);
        $this->juror('Connu', 'pr');

        $missing = jurors::course_teachers_missing($this->context);
        $this->assertSame([(int) $this->director->id], array_map('intval', array_keys($missing)));
        $this->assertArrayNotHasKey($known->id, $missing);

        $this->assertSame(1, jurors::prefill_from_course($this->context));
        $juror = jurors::find_by_email($this->director->email);
        $this->assertNotNull($juror);
        $this->assertSame($this->director->lastname, $juror->lastname);
        $this->assertSame('Dr', $juror->title);
        $this->assertSame('mcf', $juror->status);
        $this->assertSame('VetAgro Sup', $juror->institution);
        $this->assertEquals(1, $juror->active);
        $this->assertNull(jurors::find_by_email($this->deve->email));
        $this->assertNull(jurors::find_by_email($this->librarian->email));
        $this->assertNull(jurors::find_by_email($this->student->email));
        $this->assertSame('pr', jurors::find_by_email('connu@example.org')->status);

        // Une seconde fois : rien à ajouter.
        $this->assertSame([], jurors::course_teachers_missing($this->context));
        $this->assertSame(0, jurors::prefill_from_course($this->context));
    }

    /**
     * Conflit de jury : un membre (même enseignant de l'annuaire, même adresse ou même nom) qui siège
     * dans une autre soutenance qui chevauche celle-ci (durée des paramètres du circuit, une heure par
     * défaut) est signalé ; pas au-delà, ni pour un dossier abandonné.
     */
    public function test_jury_conflicts(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setup_activity();
        $time = make_timestamp(2026, 11, 4, 14);
        $make = function (int $defensedate, array $jury) {
            $studentid = $this->getDataGenerator()->create_and_enrol($this->course)->id;
            $dossier = $this->generator->create_dossier($this->these, $studentid, [
                'status' => THESE_STATUS_DEFENSE_VALIDATED, 'defensedate' => $defensedate,
            ]);
            these_save_jury($dossier->id, these_extract_submitted_jury($jury));
            return $this->reload($dossier->id);
        };
        $president = ['juryrole' => [0 => 'president'], 'juryname' => [0 => 'Jean MARTIN'],
            'juryemail' => [0 => 'martin@example.org'], 'juryinstitution' => [0 => 'VetAgro Sup'], 'jurystatus' => [0 => 'pr']];
        $first = $make($time, ['juryrole' => [0 => 'president', 1 => 'member'],
            'juryname' => [0 => 'Jean MARTIN', 1 => 'Claire Externe'],
            'juryemail' => [0 => 'martin@example.org', 1 => 'claire@example.org'],
            'juryinstitution' => [0 => 'VetAgro Sup', 1 => 'Ailleurs'], 'jurystatus' => [0 => 'pr', 1 => 'mcf']]);
        $second = $make($time + 30 * MINSECS, $president);
        $third = $make($time + 3 * HOURSECS, $president);

        $conflicts = these_jury_conflicts($first);
        $this->assertCount(1, $conflicts);
        $this->assertSame('Pr Jean MARTIN', $conflicts[0]->member);
        $this->assertEquals($time + 30 * MINSECS, $conflicts[0]->time);
        $this->assertCount(1, these_jury_conflicts($second));
        $this->assertSame([], these_jury_conflicts($third));
        $this->assertStringContainsString('Pr Jean MARTIN', these_render_jury_conflicts($first));
        $this->assertSame('', these_render_jury_conflicts($third));

        // Soutenances de quatre heures : la troisième chevauche les deux autres.
        \mod_these\local\scopesettings::set(these_local_scope($this->these), ['defenseduration' => 240]);
        $this->assertCount(2, these_jury_conflicts($third));
        \mod_these\local\scopesettings::set(these_local_scope($this->these), ['defenseduration' => 0]);
        $this->assertSame(60, \mod_these\local\scopesettings::for_these($this->these)['defenseduration']);
        $this->assertSame([], these_jury_conflicts($third));

        // Même adresse, hors annuaire.
        $other = (object) ['jurorid' => 0, 'fullname' => 'C. Externe', 'email' => 'Claire@example.org', 'jurytitle' => ''];
        $this->assertCount(1, these_jury_conflicts($second, [$other]));

        // Dossier abandonné : plus de conflit.
        $DB->set_field('these_dossier', 'status', THESE_STATUS_CANCELLED, ['id' => $second->id]);
        $this->assertSame([], these_jury_conflicts($first));
    }

    /**
     * Salles de soutenance : une par ligne des paramètres du circuit, sans doublon ; à défaut, le lieu
     * par défaut de l'ancien réglage de l'activité.
     */
    public function test_defense_rooms(): void {
        $this->resetAfterTest();
        $this->setup_activity();
        $this->these->defaultlocation = 'Amphithéâtre';
        $this->assertSame(['Amphithéâtre'], these_defense_rooms($this->these));
        \mod_these\local\scopesettings::set(these_settings_scope($this->these), [
            'defenserooms' => "Salle du conseil\r\n\n  Salle 12  \nSalle du conseil",
        ]);
        $this->assertSame(['Salle du conseil', 'Salle 12'], these_defense_rooms($this->these));
        $this->these->defaultlocation = '';
        \mod_these\local\scopesettings::set(these_settings_scope($this->these), ['defenserooms' => '']);
        $this->assertSame([], these_defense_rooms($this->these));
    }

    /**
     * Liste du corps enseignant : enseignants actifs de l'établissement des paramètres, groupés par
     * statut (professeurs d'abord), avec leur matière, en trois colonnes (première colonne remplie
     * d'abord), rendue en PDF.
     */
    public function test_teaching_list(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setup_activity();
        $scope = these_settings_scope($this->these);
        \mod_these\local\scopesettings::set($scope, ['institution' => 'École vétérinaire']);
        $mcf = $this->juror('Bernard', 'mcf', 'Dr');
        $this->juror('Martin', 'pr');
        $external = $this->juror('Curie', 'pr');
        $inactive = $this->juror('Ancien', 'pr');
        $DB->set_field('these_juror', 'institution', 'École Vétérinaire  de la ville', ['id' => $mcf]);
        $DB->set_field('these_juror', 'institution', 'Oniris', ['id' => $external]);
        $DB->set_field('these_juror', 'active', 0, ['id' => $inactive]);
        $DB->set_field_select('these_juror', 'institution', 'École vétérinaire', 'id NOT IN (?, ?)', [$mcf, $external]);

        $data = jurors::teaching_list_context($scope, $this->these);
        $this->assertSame('École vétérinaire', $data['establishment']['name']);
        $this->assertSame(2, $data['count']);
        $labels = array_column($data['groups'], 'label');
        $this->assertSame([get_string('teachinggrouppr', 'mod_these'), get_string('teachinggroupmcf', 'mod_these')], $labels);
        $this->assertSame('Pr Jean MARTIN', $data['groups'][0]['members'][0]['name']);
        $this->assertSame('', $data['groups'][0]['members'][0]['discipline']);
        $this->assertStringStartsWith('%PDF', these_render_scope_doctemplate($scope, 'teachinglist', $data));

        // Quatre professeurs : deux lignes de trois cellules, la première colonne remplie d'abord.
        $DB->set_field('these_juror', 'discipline', 'Anatomie', ['id' => $mcf]);
        $this->juror('Albert', 'pr');
        $this->juror('Petit', 'pr');
        $this->juror('Zola', 'pr');
        $DB->set_field_select('these_juror', 'institution', 'École vétérinaire', 'id NOT IN (?, ?)', [$mcf, $external]);
        $data = jurors::teaching_list_context($scope, $this->these);
        $rows = $data['groups'][0]['rows'];
        $this->assertCount(2, $rows);
        $names = function (array $row) {
            return array_map(function ($cell) {
                return $cell['member']['name'] ?? null;
            }, $row['cells']);
        };
        $this->assertSame(['Pr Jean ALBERT', 'Pr Jean PETIT', 'Pr Jean ZOLA'], $names($rows[0]));
        $this->assertSame(['Pr Jean MARTIN', null, null], $names($rows[1]));
        $this->assertSame('Anatomie', $data['groups'][1]['members'][0]['discipline']);
        $body = \mod_these\pdf\html_document::parse(these_get_doctemplate($scope, 'teachinglist'))['body'];
        $html = \mod_these\pdf\html_document::mustache()->render($body, $data);
        $this->assertStringContainsString('Anatomie', $html);
    }

    /**
     * Annuaire en lecture seule : enseignants actifs internes et extérieurs, recherche sans accents
     * dans le nom, la matière et l'établissement, limitation à ceux qui peuvent présider ; ouvert aux
     * étudiants, avec l'adresse des seuls enseignants pouvant présider.
     */
    public function test_read_only_directory(): void {
        global $DB;
        $this->resetAfterTest();
        $this->setup_activity();
        $internal = $this->juror('Martin', 'pr');
        $external = $this->juror('Curie', 'pr');
        $mcf = $this->juror('Bernard', 'mcf', 'Dr');
        $retired = $this->juror('Ancien', 'pr');
        $DB->set_field('these_juror', 'institution', 'Faculté de médecine de Lyon', ['id' => $external]);
        $DB->set_field('these_juror', 'discipline', 'Pharmacologie vétérinaire', ['id' => $internal]);
        $DB->set_field('these_juror', 'active', 0, ['id' => $retired]);

        $ids = function (array $jurors) {
            return array_map('intval', array_column($jurors, 'id'));
        };
        $this->assertSame([$mcf, $external, $internal], $ids(jurors::directory()));
        $this->assertSame([$external, $internal], $ids(jurors::directory('', true)));
        $this->assertSame([$external], $ids(jurors::directory('faculte MEDECINE', true)));
        $this->assertSame([$internal], $ids(jurors::directory('pharmacologie')));
        $this->assertSame([], $ids(jurors::directory('Ancien')));

        $url = new \moodle_url('/mod/these/directory.php', ['id' => $this->cm->id]);
        $data = (new \mod_these\output\juror_directory($url, jurors::directory('', true), '', true))
            ->export_for_template($GLOBALS['PAGE']->get_renderer('mod_these'));
        $this->assertTrue($data['presidents']);
        $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $this->assertStringContainsString('Faculté de médecine de Lyon', $json);
        $this->assertStringContainsString('mailto:curie@example.org', $json);
        $data = (new \mod_these\output\juror_directory($url, jurors::directory()))
            ->export_for_template($GLOBALS['PAGE']->get_renderer('mod_these'));
        $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $this->assertStringContainsString('martin@example.org', $json);
        $this->assertStringNotContainsString('bernard@example.org', $json);

        // Ouvert aux étudiants : lien dans la barre de navigation, sauf pour la DEVE qui tient l'annuaire.
        $this->setUser($this->student);
        $this->assertNotEmpty(these_require_view($this->context));
        $links = (new \mod_these\output\navlinks($this->cm, $this->context))->get_links();
        $this->assertArrayHasKey(get_string('jurordirectory', 'mod_these'), $links);
        $this->setUser($this->deve);
        $links = (new \mod_these\output\navlinks($this->cm, $this->context))->get_links();
        $this->assertArrayNotHasKey(get_string('jurordirectory', 'mod_these'), $links);
    }
}
