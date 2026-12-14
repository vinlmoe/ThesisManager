<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

namespace mod_these;

use mod_these\form\dateproposal_form;
use mod_these\local\defensedate;
use mod_these\local\defenses;
use mod_these\local\scopesettings;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/these_testcase.php');

/**
 * Date de soutenance proposée par l'étudiant avant le dépôt de son dossier, puis arrêtée par la DEVE,
 * qui réserve la salle : préavis de la proposition, accord du jury, confirmation et date limite du
 * dépôt, refus, nouvelle proposition.
 *
 * @package    mod_these
 * @copyright  2026 Sébastien Lefebvre
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_these\local\defensedate
 * @covers     \mod_these\form\dateproposal_form
 * @covers     \mod_these\local\reviews
 * @covers     \mod_these\local\defenses
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_these\local\defensedate::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_these\form\dateproposal_form::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_these\local\reviews::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_these\local\defenses::class)]
final class defensedate_test extends these_testcase {
    /**
     * Dossier actif de l'étudiant.
     *
     * @return \stdClass
     */
    private function active_dossier(): \stdClass {
        return $this->generator->create_dossier($this->these, $this->student->id, [
            'status' => THESE_STATUS_ACTIVE, 'directorid' => $this->director->id, 'title' => 'Maladie de Carré',
        ]);
    }

    /**
     * Proposition, date arrêtée par la DEVE avec la salle, confirmation à l'étudiant et à son
     * directeur, puis dépôt du dossier, qui garde la date arrêtée.
     */
    public function test_proposal_and_confirmation(): void {
        $this->setup_activity(['deveemail' => 'deve@example.com']);
        $dossier = $this->active_dossier();
        $this->assertTrue(defensedate::proposable($dossier));
        $this->assertFalse(defenses::defense_submittable($dossier));
        $sink = $this->redirectEmails();

        $proposed = time() + 10 * WEEKSECS;
        defensedate::propose($this->these, $this->cm, $dossier, $this->student->id, $proposed, true);
        $dossier = $this->reload($dossier->id);
        $this->assertEquals(THESE_STATUS_DATE_PROPOSED, $dossier->status);
        $this->assertEquals($proposed, $dossier->proposeddate);
        $this->assertEquals(0, $dossier->defensedate);
        $this->assertSame(1, these_get_bordereau($dossier)['visio']);
        $this->assertSame('deve', these_step_actor($dossier->status));
        $this->assertFalse(defensedate::proposable($dossier));
        // Le dossier se prépare en brouillon, mais ne se soumet pas avant la date arrêtée.
        $this->assertTrue(these_defense_editable($dossier));
        $this->assertFalse(defenses::defense_submittable($dossier));
        $this->assertContains('deve@example.com', array_column($sink->get_messages(), 'to'));
        $sink->clear();

        // La DEVE arrête une autre date que celle proposée, et réserve la salle.
        $date = $proposed + DAYSECS;
        these_validate_step($this->these, $this->cm, $dossier, $this->deve->id, [
            'defensedate' => $date, 'defenselocation' => 'Amphithéâtre A',
        ]);
        $dossier = $this->reload($dossier->id);
        $this->assertEquals(THESE_STATUS_DATE_CONFIRMED, $dossier->status);
        $this->assertEquals($date, $dossier->defensedate);
        $this->assertSame('Amphithéâtre A', $dossier->defenselocation);
        $this->assertSame('student', these_step_actor($dossier->status));
        $this->assertTrue(defenses::defense_submittable($dossier));
        $this->assertSame($date - 5 * WEEKSECS, defenses::deposit_deadline($dossier, $this->context));

        // Confirmation à l'étudiant et à son directeur : salle seulement, dossier à déposer dans les délais.
        $messages = $sink->get_messages();
        $recipients = array_column($messages, 'to');
        $this->assertContains($this->student->email, $recipients);
        $this->assertContains($this->director->email, $recipients);
        $body = quoted_printable_decode($messages[0]->body);
        $this->assertStringContainsString('Amphithéâtre A', $body);
        $this->assertStringContainsString(
            userdate($date - 5 * WEEKSECS, get_string('strftimedate', 'langconfig')),
            $body
        );
        $sink->clear();

        // Dépôt du dossier : la date arrêtée reste celle de la DEVE.
        $data = $this->defense_data();
        unset($data->proposeddate);
        these_save_defense($this->these, $this->cm, $dossier, $data, true, $this->student->id);
        $dossier = $this->reload($dossier->id);
        $this->assertEquals(THESE_STATUS_DEFENSE_SUBMITTED, $dossier->status);
        $this->assertEquals($date, $dossier->defensedate);
        $this->assertSame('Amphithéâtre A', $dossier->defenselocation);
        $this->assertSame(1, these_get_bordereau($dossier)['visio']);
    }

    /**
     * Date refusée par la DEVE : le dossier redevient actif avec le motif, et l'étudiant en propose une
     * autre ; une date déjà arrêtée se remplace de la même façon, tant que le dossier n'est pas déposé.
     */
    public function test_refusal_and_new_proposal(): void {
        $this->setup_activity();
        $dossier = $this->active_dossier();
        $this->assertFalse(defensedate::refused($dossier));
        $sink = $this->redirectEmails();

        defensedate::propose($this->these, $this->cm, $dossier, $this->student->id, time() + 10 * WEEKSECS);
        $dossier = $this->reload($dossier->id);
        $sink->clear();
        these_return_dossier($this->these, $this->cm, $dossier, $this->deve->id, 'student', 'Aucune salle ce jour-là.');
        $dossier = $this->reload($dossier->id);
        $this->assertEquals(THESE_STATUS_ACTIVE, $dossier->status);
        $this->assertTrue(defensedate::refused($dossier));
        $this->assertSame('Aucune salle ce jour-là.', $dossier->returncomment);
        $this->assertContains($this->student->email, array_column($sink->get_messages(), 'to'));
        // Le sujet peut toujours être changé, et le dossier préparé.
        $this->assertTrue(these_subject_changeable($dossier));

        $second = time() + 11 * WEEKSECS;
        defensedate::propose($this->these, $this->cm, $dossier, $this->student->id, $second);
        $dossier = $this->reload($dossier->id);
        $this->assertEquals(THESE_STATUS_DATE_PROPOSED, $dossier->status);
        $this->assertFalse(defensedate::refused($dossier));
        $this->assertSame('', (string) $dossier->returncomment);
        these_validate_step($this->these, $this->cm, $dossier, $this->deve->id, [
            'defensedate' => $second, 'defenselocation' => 'Salle du conseil',
        ]);
        $dossier = $this->reload($dossier->id);
        $this->assertEquals(THESE_STATUS_DATE_CONFIRMED, $dossier->status);

        // Autre date proposée après la confirmation : la date et la salle arrêtées tombent.
        $this->assertTrue(defensedate::proposable($dossier));
        defensedate::propose($this->these, $this->cm, $dossier, $this->student->id, $second + WEEKSECS);
        $dossier = $this->reload($dossier->id);
        $this->assertEquals(THESE_STATUS_DATE_PROPOSED, $dossier->status);
        $this->assertEquals(0, $dossier->defensedate);
        $this->assertSame('', (string) $dossier->defenselocation);

        // Dossier déposé : plus de proposition.
        $submitted = $this->generator->create_dossier($this->these, $this->getDataGenerator()->create_user()->id, [
            'status' => THESE_STATUS_DEFENSE_SUBMITTED,
        ]);
        $this->assertFalse(defensedate::proposable($submitted));
        $this->expectException(\coding_exception::class);
        defensedate::propose($this->these, $this->cm, $submitted, $this->student->id, $second);
    }

    /**
     * Formulaire de proposition : date à venir respectant le préavis (8 semaines par défaut), accord du
     * jury sur la date, et sur la visioconférence quand elle est demandée.
     */
    public function test_proposal_form(): void {
        global $PAGE;
        $this->setup_activity();
        $this->setUser($this->student);
        $PAGE->set_url('/mod/these/dateproposal.php', ['id' => $this->cm->id]);
        $now = time();
        $this->assertSame($now + 8 * WEEKSECS, scopesettings::earliest_proposal($this->context, $now));
        scopesettings::set(these_settings_scope($this->these), ['datenoticeweeks' => 3]);
        $this->assertSame($now + 3 * WEEKSECS, scopesettings::earliest_proposal($this->context, $now));
        scopesettings::set(these_settings_scope($this->these), ['datenoticeweeks' => 8]);

        $earliest = scopesettings::earliest_proposal($this->context);
        $form = new dateproposal_form(null, ['noticeweeks' => 8, 'depositweeks' => 5, 'earliestdate' => $earliest]);
        $valid = ['proposeddate' => $earliest + DAYSECS, 'dateagreed' => 1, 'visio' => 0, 'visioagreed' => 0];

        $this->assertSame([], $form->validation($valid, []));
        $this->assertSame(
            ['proposeddate' => get_string('proposeddaterequired', 'mod_these')],
            $form->validation(['proposeddate' => 0] + $valid, [])
        );
        $this->assertSame(
            ['proposeddate' => get_string('datemustbefuture', 'mod_these')],
            $form->validation(['proposeddate' => $now - HOURSECS] + $valid, [])
        );
        $this->assertSame(
            ['proposeddate' => get_string('dateproposaltoosoon', 'mod_these', (object) [
                'weeks' => 8, 'date' => userdate($earliest, get_string('strftimedate', 'langconfig')),
            ])],
            $form->validation(['proposeddate' => $earliest - DAYSECS] + $valid, [])
        );
        $this->assertSame(
            ['dateagreed' => get_string('dateproposalagreedrequired', 'mod_these')],
            $form->validation(['dateagreed' => 0] + $valid, [])
        );
        $this->assertSame(
            ['visioagreed' => get_string('dateproposalvisioagreedrequired', 'mod_these')],
            $form->validation(['visio' => 1] + $valid, [])
        );
        $this->assertSame([], $form->validation(['visio' => 1, 'visioagreed' => 1] + $valid, []));
    }

    /**
     * Frise et libellés : la proposition et la date arrêtée précèdent le dépôt du dossier ; un dossier de
     * soutenance renvoyé garde sa date.
     */
    public function test_progress_and_labels(): void {
        $this->resetAfterTest();
        $labels = array_column(these_progress_steps(), 'label');
        $proposal = array_search(get_string('stepdateproposal', 'mod_these'), $labels);
        $this->assertSame(4, $proposal);
        $this->assertSame(get_string('stepdateconfirmation', 'mod_these'), $labels[$proposal + 1]);
        $this->assertSame(get_string('stepdefensedeposit', 'mod_these'), $labels[$proposal + 2]);
        $this->assertSame(2, these_phase(THESE_STATUS_DATE_PROPOSED));
        $this->assertSame(get_string('statusdateconfirmed', 'mod_these'), these_status_label(THESE_STATUS_DATE_CONFIRMED));
        $this->assertSame(
            THESE_STATUS_DATE_CONFIRMED,
            \mod_these\local\workflow::status_rank(THESE_STATUS_DEFENSE_RETURNED)
        );
        $returned = (object) ['status' => THESE_STATUS_DEFENSE_RETURNED];
        $this->assertTrue(defenses::defense_submittable($returned));
        $this->assertFalse(defensedate::proposable($returned));
    }
}
