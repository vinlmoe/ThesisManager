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

use mod_these\fixtures\failing_database;
use mod_these\local\a6;
use mod_these\local\dossiers;
use mod_these\task\notify_jury;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once(__DIR__ . '/these_testcase.php');
require_once($CFG->dirroot . '/mod/these/tests/fixtures/failing_database.php');

/**
 * Procédures interrompues en cours de route (docs/qualite/test-de-pannes-2026-11-30.tex) : une panne
 * d'écriture au milieu d'une procédure ne laisse rien, et la notification du jury manquée à la
 * validation de l'éligibilité est rattrapée.
 *
 * @package    mod_these
 * @copyright  2026 Sébastien Lefebvre
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_these\local\a6::set_for_user
 * @covers     \mod_these\local\dossiers::create_dossier
 * @covers     \mod_these\local\reviews::validate_step
 * @covers     \mod_these\task\notify_jury
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_these\local\a6::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_these\local\dossiers::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_these\local\reviews::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_these\task\notify_jury::class)]
final class interrupted_procedures_test extends these_testcase {
    /**
     * Une validation des études dont la suite échoue (invalidation des signatures, historique) n'est
     * pas enregistrée seule : rien n'est écrit, et l'enregistrer de nouveau fait tout le travail.
     */
    public function test_interrupted_studies_validation_changes_nothing(): void {
        global $DB;
        // Le test vérifie l'annulation de la transaction de la procédure : il ne doit pas tourner
        // dans celle du cadre de test.
        $this->preventResetByRollback();
        $this->setup_activity();
        $dossier = $this->generator->create_dossier($this->these, $this->student->id, [
            'status' => THESE_STATUS_ACTIVE, 'directorid' => $this->director->id,
        ]);
        $date = make_timestamp(2025, 6, 30, 12);
        $logs = $DB->count_records('these_log', ['dossierid' => $dossier->id]);

        // Première écriture : la validation ; la suivante échoue.
        $this->assertTrue(failing_database::run(2, function () use ($date) {
            a6::set_for_user($this->student->id, $date, 'lyon', $this->deve->id);
        }));
        $this->assertFalse($DB->record_exists('these_a6', ['userid' => $this->student->id]));
        $this->assertSame($logs, $DB->count_records('these_log', ['dossierid' => $dossier->id]));

        a6::set_for_user($this->student->id, $date, 'lyon', $this->deve->id);
        $this->assertSame($date, (int) $DB->get_field('these_a6', 'a6date', ['userid' => $this->student->id]));
        $this->assertSame($logs + 1, $DB->count_records('these_log', ['dossierid' => $dossier->id]));
    }

    /**
     * Un dossier dont la première ligne d'historique ne peut pas être écrite n'est pas créé.
     */
    public function test_interrupted_creation_leaves_no_dossier(): void {
        global $DB;
        $this->preventResetByRollback();
        $this->setup_activity();

        $this->assertTrue(failing_database::run(2, function () {
            dossiers::create_dossier($this->these->id, $this->student->id, $this->deve->id);
        }));
        $this->assertFalse($DB->record_exists('these_dossier', ['userid' => $this->student->id]));

        $dossier = dossiers::create_dossier($this->these->id, $this->student->id, $this->deve->id);
        $this->assertSame(1, $DB->count_records('these_log', ['dossierid' => $dossier->id, 'logaction' => 'created']));
    }

    /**
     * La validation de l'éligibilité met en file, dans son opération, la tâche qui prévient les membres
     * du jury que la page n'aurait pas prévenus ; la tâche ne fait rien quand ils l'ont été, ni quand
     * le dossier ne s'y prête plus.
     */
    public function test_jury_notification_is_caught_up(): void {
        global $DB;
        $this->setup_activity();
        $sink = $this->redirectEmails();
        $dossier = $this->generator->create_dossier($this->these, $this->student->id, [
            'status' => THESE_STATUS_DEFENSE_APPROVED, 'directorid' => $this->director->id,
            'proposeddate' => time() + 30 * DAYSECS,
        ]);
        $president = (object) ['juryrole' => 'president', 'fullname' => 'Jean MARTIN', 'jurytitle' => 'Pr',
            'institution' => 'VetAgro Sup', 'email' => 'juror@example.org', 'jurystatus' => 'pr', 'eligible' => true];
        these_save_jury($dossier->id, [$president], $this->deve->id);

        $dossier = these_validate_step($this->these, $this->cm, $dossier, $this->deve->id, [
            'devenumber' => dossiers::suggest_devenumber(), 'defensedate' => time() + 30 * DAYSECS,
        ]);
        $tasks = \core\task\manager::get_adhoc_tasks(notify_jury::class);
        $this->assertCount(1, $tasks);
        $task = reset($tasks);
        $this->assertSame((int) $dossier->id, (int) $task->get_custom_data()->dossierid);
        $this->assertGreaterThan(time(), $task->get_next_run_time());

        // La page s'est arrêtée avant de prévenir le jury : la tâche le fait.
        $member = these_get_jury($dossier->id)[0];
        $this->assertEmpty($member->notifiedtime);
        $sink->clear();
        ob_start();
        $task->execute();
        ob_end_clean();
        $this->assertNotSame('', $this->token_sent_to($sink->get_messages(), 'juror@example.org', 'jury.php'));
        $this->assertNotEmpty(these_get_jury($dossier->id)[0]->notifiedtime);

        // Jury déjà prévenu : rien de plus, et le lien envoyé reste le bon.
        $token = $DB->get_field('these_jury', 'accesstoken', ['id' => $member->id]);
        $sink->clear();
        $task->execute();
        $this->assertSame(0, $sink->count());
        $this->assertSame($token, $DB->get_field('these_jury', 'accesstoken', ['id' => $member->id]));

        // Dossier abandonné entre-temps : la tâche ne prévient personne.
        $DB->set_field('these_jury', 'notifiedtime', 0, ['id' => $member->id]);
        these_set_status($this->reload($dossier->id), THESE_STATUS_CANCELLED, $this->deve->id, 'cancelled');
        $task->execute();
        $this->assertSame(0, $sink->count());
        $sink->close();
    }
}
