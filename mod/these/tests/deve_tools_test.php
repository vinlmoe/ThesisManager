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
 * Outils de la DEVE : conflits de salle, action directe de la file « À traiter », actions groupées,
 * réglages du circuit à compléter ; agents de la bibliothèque ; comptes proposés comme agents.
 *
 * @package    mod_these
 * @copyright  2026 Sébastien Lefebvre
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_these\local\defenseconflicts::room_conflicts
 * @covers     \mod_these\local\rendering::primary_action
 * @covers     \mod_these\local\bulk
 * @covers     \mod_these\local\scopesettings::checklist
 * @covers     \mod_these\local\scopesettings::library_agents
 * @covers     \mod_these\local\scopesettings::candidate_users
 * @covers     \mod_these\local\scopesettings::listed_users
 * @covers     \mod_these\local\rights
 * @covers     \mod_these\local\calendar
 * @covers     \mod_these\local\notifications::digest_content
 * @covers     \mod_these\local\notifications::send_weekly_digests
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_these\local\defenseconflicts::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_these\local\rendering::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_these\local\bulk::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_these\local\scopesettings::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_these\local\rights::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_these\local\calendar::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_these\local\notifications::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_these\task\send_digest::class)]
final class deve_tools_test extends these_testcase {
    /**
     * Même salle (casse et espaces ignorés) sur des soutenances qui se chevauchent ; une autre salle,
     * un créneau disjoint ou un dossier abandonné ne comptent pas.
     */
    public function test_room_conflicts(): void {
        $this->setup_activity();
        $time = make_timestamp(2026, 11, 4, 14);
        $make = function (int $date, string $location, int $status = THESE_STATUS_DEFENSE_VALIDATED) {
            $studentid = $this->getDataGenerator()->create_and_enrol($this->course)->id;
            return $this->generator->create_dossier($this->these, $studentid, [
                'status' => $status, 'defensedate' => $date, 'defenselocation' => $location,
            ]);
        };
        $first = $make($time, 'Salle du conseil');
        $this->assertSame([], these_room_conflicts($first));
        $make($time + 30 * MINSECS, '  salle  DU conseil ');
        $make($time + 15 * MINSECS, 'Amphithéâtre');
        $make($time + 2 * HOURSECS, 'Salle du conseil');
        $make($time, 'Salle du conseil', THESE_STATUS_CANCELLED);
        $conflicts = these_room_conflicts($first);
        $this->assertCount(1, $conflicts);
        $this->assertSame($time + 30 * MINSECS, $conflicts[0]->time);
        $this->assertSame([], these_room_conflicts($first, 'Salle 12'));
        $this->assertSame([], these_room_conflicts($make($time, '')));
        $this->assertStringContainsString(get_string('roomconflicts', 'mod_these'), these_render_room_conflicts($first));
    }

    /**
     * Action directe : la validation de l'étape pour son acteur, les documents puis le procès-verbal
     * pour la DEVE ; rien pour qui n'est pas attendu.
     */
    public function test_primary_action(): void {
        $this->setup_activity();
        $dossier = $this->generator->create_dossier($this->these, $this->student->id, [
            'status' => THESE_STATUS_DEFENSE_APPROVED, 'directorid' => $this->director->id,
        ]);
        $rights = function ($user, $dossier) {
            return these_get_rights($this->context, $dossier, $user->id);
        };
        [$label, $url] = these_primary_action($this->cm, $dossier, $rights($this->deve, $dossier));
        $this->assertSame(get_string('reviewdevedefense', 'mod_these'), $label);
        $this->assertStringContainsString('/mod/these/review.php', $url->out(false));
        $this->assertNull(these_primary_action($this->cm, $dossier, $rights($this->director, $dossier)));

        $dossier->status = THESE_STATUS_CONFORM;
        $url = these_primary_action($this->cm, $dossier, $rights($this->deve, $dossier))[1];
        $this->assertStringContainsString('/mod/these/documents.php', $url->out(false));
        $dossier->status = THESE_STATUS_SCHEDULED;
        $url = these_primary_action($this->cm, $dossier, $rights($this->deve, $dossier))[1];
        $this->assertStringContainsString('/mod/these/minutes.php', $url->out(false));
    }

    /**
     * Export du registre et file « À traiter » : les données de chaque dossier (jury, signatures, A6,
     * refus, activité) sont lues d'avance pour toute la liste, et le nombre de requêtes ne croît pas
     * avec le nombre de dossiers ; les lignes sont les mêmes qu'avec une lecture dossier par dossier.
     * Mesure du test de charge (tools/stresstest) : 4 400 requêtes et 3,4 s pour exporter une
     * promotion de 660 dossiers ; deux requêtes par soutenance programmée dans la file de la DEVE.
     */
    public function test_register_and_queue_queries_do_not_grow(): void {
        global $DB;
        $this->setup_activity();
        $make = function (int $count) {
            for ($i = 0; $i < $count; $i++) {
                $student = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
                $dossier = $this->generator->create_dossier($this->these, $student->id, [
                    'status' => THESE_STATUS_SCHEDULED, 'directorid' => $this->director->id,
                    'defensedate' => time() + WEEKSECS, 'devenumber' => '2026-' . $student->id,
                    'agreement' => json_encode(['directorfunction' => 'MCF']),
                ]);
                these_save_jury($dossier->id, $this->generator->default_jury());
                $png = these_sample_signature_image();
                these_sign_document($this->context, $dossier, 'agreement', 'director', $this->director->id, 'Directeur', $png);
                these_log($dossier->id, $this->deve->id, 'agentrefused', $dossier->status, $dossier->status, 'Refus ' . $i);
                \mod_these\local\a6::set($dossier, time(), 'lyon', $this->deve->id);
            }
        };
        $measure = function () {
            global $DB;
            $dossiers = these_get_dossiers($this->these->id);
            $rights = these_get_rights($this->context, null, $this->deve->id);
            $before = $DB->perf_get_reads();
            $preloaded = \mod_these\local\rendering::register_preload($dossiers);
            $rows = [];
            foreach ($dossiers as $dossier) {
                $rows[$dossier->id] = these_register_row($dossier, $this->context, null, null, $preloaded);
            }
            $queue = \mod_these\local\rendering::primary_action_preload($dossiers);
            foreach ($dossiers as $dossier) {
                $this->assertNotNull(these_primary_action($this->cm, $dossier, $rights, $queue));
            }
            return [$rows, $DB->perf_get_reads() - $before];
        };
        $make(2);
        // Les paramètres du circuit sont lus une fois par requête (cache), quel que soit le nombre de dossiers.
        $first = current(these_get_dossiers($this->these->id));
        \mod_these\local\scopesettings::conformity_attestation($first);
        [, $few] = $measure();
        $make(6);
        [$rows, $many] = $measure();
        $this->assertCount(8, $rows);
        $this->assertSame($few, $many, 'Requêtes de l\'export proportionnelles aux dossiers');

        // Mêmes lignes qu'avec la lecture d'un seul dossier.
        foreach (these_get_dossiers($this->these->id) as $dossier) {
            $this->assertSame(these_register_row($dossier, $this->context, null, null), $rows[$dossier->id]);
        }
        $row = reset($rows);
        $this->assertStringContainsString('Paul Président', $row['jury']);
        $this->assertStringContainsString('Refus', $row['lastrefusal']);
        $this->assertNotSame('', $row['a6']);
    }

    /**
     * Actions groupées : chacune ne porte que sur les dossiers dont l'étape s'y prête.
     */
    public function test_bulk(): void {
        $this->setup_activity();
        $this->assertSame(['remind', 'generate', 'notifyjury'], array_keys(\mod_these\local\bulk::actions()));
        $validated = $this->generator->create_dossier($this->these, $this->student->id, [
            'status' => THESE_STATUS_DEFENSE_VALIDATED,
        ]);
        these_save_jury($validated->id, [
            (object) ['juryrole' => 'president', 'fullname' => 'Jean MARTIN', 'jurytitle' => 'Pr', 'institution' => 'VetAgro Sup',
                'email' => 'martin@example.org', 'jurorid' => 0, 'jurystatus' => 'pr', 'eligible' => true],
        ], $this->deve->id);
        $other = $this->getDataGenerator()->create_and_enrol($this->course)->id;
        $active = $this->generator->create_dossier($this->these, $other, ['status' => THESE_STATUS_ACTIVE]);

        $apply = function ($dossier, $action) {
            return \mod_these\local\bulk::apply($this->these, $this->cm, $this->context, $dossier, $action, $this->deve->id);
        };
        $sink = $this->redirectEmails();
        $this->assertTrue($apply($validated, 'notifyjury'));
        $this->assertFalse($apply($validated, 'notifyjury'));
        $this->assertFalse($apply($active, 'notifyjury'));
        $this->assertFalse($apply($active, 'generate'));
        $this->assertFalse($apply($active, 'unknown'));
        $this->assertCount(1, $sink->get_messages());
    }

    /**
     * Réglages à compléter : les éléments manquants, puis complets une fois renseignés ; les agents
     * DEVE sont attendus (ils signent pour la direction générale), les agents de la bibliothèque et
     * le questionnaire sont facultatifs.
     */
    public function test_settings_checklist(): void {
        $this->setup_activity();
        $scope = these_settings_scope($this->these);
        $checklist = \mod_these\local\scopesettings::checklist($scope);
        $required = array_filter($checklist, function ($item) {
            return !$item['optional'];
        });
        $this->assertNotEmpty($required);
        $this->assertCount(2, array_filter($checklist, function ($item) {
            return $item['optional'];
        }));
        $this->assertNotEmpty(array_filter($required, function ($item) {
            return $item['label'] === get_string('settingscheckagents', 'mod_these');
        }));
        $rooms = array_values(array_filter($checklist, function ($item) {
            return $item['label'] === get_string('settingscheckrooms', 'mod_these');
        }))[0];
        $this->assertFalse($rooms['complete']);

        \mod_these\local\scopesettings::set($scope, ['defenserooms' => 'Salle du conseil', 'institution' => 'École',
            'university' => "l'Université"]);
        $complete = array_column(\mod_these\local\scopesettings::checklist($scope), 'complete', 'label');
        $this->assertTrue($complete[get_string('settingscheckrooms', 'mod_these')]);
        $this->assertTrue($complete[get_string('settingscheckinstitution', 'mod_these')]);
        $this->assertFalse($complete[get_string('settingscheckcontract', 'mod_these')]);
    }

    /**
     * Agents de la bibliothèque désignés dans les paramètres : droits de la bibliothèque sans rôle,
     * jamais ceux de la DEVE ni la direction de thèse, destinataires des courriels de la bibliothèque.
     */
    public function test_library_agents(): void {
        $this->setup_activity();
        $gen = $this->getDataGenerator();
        $editor = $gen->create_and_enrol($this->course, 'editingteacher', ['username' => 'biblio1']);
        $teacher = $gen->create_and_enrol($this->course, 'teacher', ['email' => 'biblio2@example.org']);
        $this->assertTrue(these_get_rights($this->context, null, $editor->id)->deve);

        \mod_these\local\scopesettings::set(these_settings_scope($this->these), ['libraryagent' => "biblio1\nBIBLIO2@example.org"]);
        $agents = array_keys(\mod_these\local\scopesettings::library_agents($this->context));
        $this->assertSame([(int) $editor->id, (int) $teacher->id], $agents);
        foreach ([$editor, $teacher] as $agent) {
            $rights = these_get_rights($this->context, null, $agent->id);
            $this->assertFalse($rights->deve);
            $this->assertTrue($rights->library);
            $this->assertTrue($rights->viewall);
        }
        $this->assertArrayNotHasKey($teacher->id, these_get_potential_directors($this->context));
        $this->assertArrayHasKey($this->director->id, these_get_potential_directors($this->context));
        $this->assertFalse(\mod_these\local\rights::can_manage($this->context, 'mod/these:managedeve', $editor->id));
        $this->assertTrue(\mod_these\local\rights::can_manage($this->context, 'mod/these:managedeve', $this->deve->id));

        $recipients = \mod_these\local\notifications::get_service_recipients($this->these, $this->context, 'library');
        $library = array_column($recipients, 'id');
        $this->assertContains($editor->id, $library);
        $this->assertContains($teacher->id, $library);
        $deve = array_column(\mod_these\local\notifications::get_service_recipients($this->these, $this->context, 'deve'), 'id');
        $this->assertNotContains($editor->id, $deve);
        $this->assertContains($this->deve->id, $deve);

        $this->setUser($editor);
        $this->expectException(\required_capability_exception::class);
        these_require_service($this->context, 'deve');
    }

    /**
     * Comptes proposés dans les paramètres du circuit : agents DEVE parmi les membres de la DEVE,
     * agents de la bibliothèque parmi les personnels inscrits ; jamais les étudiants ; un agent déjà
     * désigné reste proposé. Un identifiant qui est une adresse désigne bien son compte.
     */
    public function test_agent_candidates(): void {
        $this->setup_activity();
        $gen = $this->getDataGenerator();
        $scope = these_settings_scope($this->these);
        $former = $gen->create_user(['username' => 'ancien.agent@example.org', 'email' => 'autre@example.org']);
        \mod_these\local\scopesettings::set($scope, ['deveagent' => 'ancien.agent@example.org']);

        $deve = array_keys(\mod_these\local\scopesettings::candidate_users($scope, 'deve'));
        $this->assertContains((int) $this->deve->id, $deve);
        $this->assertContains((int) $former->id, $deve);
        foreach ([$this->student, $this->director, $this->librarian] as $user) {
            $this->assertNotContains((int) $user->id, $deve);
        }
        $library = array_keys(\mod_these\local\scopesettings::candidate_users($scope, 'library'));
        foreach ([$this->director, $this->deve, $this->librarian] as $user) {
            $this->assertContains((int) $user->id, $library);
        }
        $this->assertNotContains((int) $this->student->id, $library);
        $this->assertNotContains((int) $former->id, $library);

        $this->assertSame([(int) $former->id], array_keys(these_deve_agents($this->these)));
    }

    /**
     * Calendrier : un événement de cours quand la DEVE arrête la date, déplacé avec la soutenance,
     * supprimé à l'abandon ; le titre d'une thèse confidentielle n'y figure pas.
     */
    public function test_calendar_events(): void {
        global $DB;
        $this->setup_activity();
        $time = make_timestamp(2026, 11, 4, 14);
        $dossier = $this->generator->create_dossier($this->these, $this->student->id, [
            'status' => THESE_STATUS_DEFENSE_APPROVED, 'defensedate' => $time, 'defenselocation' => 'Salle du conseil',
            'title' => 'Sujet secret', 'confidential' => 1,
        ]);
        $events = function () use ($dossier) {
            global $DB;
            return array_values($DB->get_records('event', ['modulename' => 'these', 'uuid' => 'these-dossier-' . $dossier->id]));
        };
        $this->assertSame([], $events());

        $dossier = these_set_status($dossier, THESE_STATUS_DEFENSE_VALIDATED, $this->deve->id, 'validated');
        $event = $events()[0];
        $this->assertSame($time, (int) $event->timestart);
        $this->assertSame(HOURSECS, (int) $event->timeduration);
        $this->assertSame((int) $this->course->id, (int) $event->courseid);
        $this->assertStringContainsString(fullname($this->student), $event->name);
        $this->assertStringContainsString('Salle du conseil', $event->description);
        $this->assertStringNotContainsString('Sujet secret', $event->description);

        $dossier = these_set_status(
            $dossier,
            THESE_STATUS_DEFENSE_VALIDATED,
            $this->deve->id,
            'edited',
            '',
            ['defensedate' => $time + DAYSECS]
        );
        $this->assertCount(1, $events());
        $this->assertSame($time + DAYSECS, (int) $events()[0]->timestart);

        these_set_status($dossier, THESE_STATUS_CANCELLED, $this->deve->id, 'cancelled');
        $this->assertSame([], $events());
        // La synchronisation quotidienne ne le recrée pas.
        \mod_these\local\calendar::sync_all();
        $this->assertSame([], $events());
    }

    /**
     * Un dossier supprimé (effacement RGPD d'un étudiant sans procès-verbal) emporte son événement de
     * soutenance, qui portait le nom de l'étudiant, sans attendre la synchronisation quotidienne.
     * Scénario relevé par le test de charge (tools/stresstest).
     */
    public function test_calendar_event_deleted_with_dossier(): void {
        global $DB;
        $this->setup_activity();
        $dossier = $this->generator->create_dossier($this->these, $this->student->id, [
            'status' => THESE_STATUS_DEFENSE_APPROVED, 'defensedate' => make_timestamp(2026, 11, 4, 14),
        ]);
        these_set_status($dossier, THESE_STATUS_DEFENSE_VALIDATED, $this->deve->id, 'validated');
        $uuid = 'these-dossier-' . $dossier->id;
        $this->assertTrue($DB->record_exists('event', ['modulename' => 'these', 'uuid' => $uuid]));

        $contextlist = new \core_privacy\local\request\approved_contextlist($this->student, 'mod_these', [$this->context->id]);
        \mod_these\privacy\provider::delete_data_for_user($contextlist);
        $this->assertFalse($DB->record_exists('these_dossier', ['id' => $dossier->id]));
        $this->assertFalse($DB->record_exists('event', ['modulename' => 'these', 'uuid' => $uuid]));
    }

    /**
     * Synchronisation quotidienne bornée : un événement à jour n'est pas réécrit ; une soutenance
     * ancienne n'est plus synchronisée si elle a son événement, mais en reçoit un s'il manque ; un
     * événement porté par une autre activité que celle de son dossier (copie) est supprimé, et
     * l'effacement du dossier supprime tous les événements portant son identifiant.
     */
    public function test_calendar_sync_all_bounded(): void {
        global $DB;
        $this->setup_activity();
        $recent = $this->generator->create_dossier($this->these, $this->student->id, [
            'status' => THESE_STATUS_DEFENSE_APPROVED, 'defensedate' => time() + WEEKSECS,
        ]);
        these_set_status($recent, THESE_STATUS_DEFENSE_VALIDATED, $this->deve->id, 'validated');
        $other = $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        $old = $this->generator->create_dossier($this->these, $other->id, [
            'status' => THESE_STATUS_CLOSED, 'defensedate' => time() - 400 * DAYSECS,
        ]);
        $event = function (\stdClass $dossier) use ($DB) {
            return $DB->get_record('event', ['modulename' => 'these', 'uuid' => 'these-dossier-' . $dossier->id,
                'instance' => $this->these->id]);
        };
        $this->assertFalse($event($old));

        // Événement manquant d'une soutenance ancienne : créé.
        \mod_these\local\calendar::sync_all();
        $this->assertNotFalse($event($old));

        // Événement à jour : pas réécrit. Ancien : plus synchronisé.
        $DB->set_field('event', 'timemodified', 1, ['id' => $event($recent)->id]);
        $DB->set_field('event', 'name', 'Nom périmé', ['id' => $event($old)->id]);
        \mod_these\local\calendar::sync_all();
        $this->assertEquals(1, $event($recent)->timemodified);
        $this->assertSame('Nom périmé', $event($old)->name);
        // Soutenance récente modifiée hors du circuit : remise à jour.
        $DB->set_field('event', 'name', 'Nom périmé', ['id' => $event($recent)->id]);
        \mod_these\local\calendar::sync_all();
        $this->assertNotSame('Nom périmé', $event($recent)->name);

        // Copie de l'événement dans une autre activité (duplication) : supprimée.
        $copy = $this->getDataGenerator()->create_module('these', ['course' => $this->course->id]);
        $record = $event($recent);
        unset($record->id);
        $record->instance = $copy->id;
        $DB->insert_record('event', $record);
        \mod_these\local\calendar::sync_all();
        $this->assertSame(1, $DB->count_records('event', ['modulename' => 'these', 'uuid' => 'these-dossier-' . $recent->id]));

        // Copie, puis effacement RGPD du dossier conservant le procès-verbal : plus aucun événement.
        $DB->insert_record('event', $record);
        \mod_these\local\calendar::sync($this->reload($recent->id));
        $this->assertSame(1, $DB->count_records('event', ['modulename' => 'these', 'uuid' => 'these-dossier-' . $recent->id]));
        $DB->insert_record('event', $record);
        $DB->set_field('these_dossier', 'erasedtime', time(), ['id' => $recent->id]);
        \mod_these\local\calendar::sync($this->reload($recent->id));
        $this->assertSame(0, $DB->count_records('event', ['modulename' => 'these', 'uuid' => 'these-dossier-' . $recent->id]));
    }

    /**
     * Récapitulatif hebdomadaire : dossiers qui attendent la DEVE et soutenances de la semaine, envoyé
     * à la DEVE ; rien quand il est désactivé.
     */
    public function test_weekly_digest(): void {
        $this->setup_activity();
        $now = time();
        $this->generator->create_dossier($this->these, $this->student->id, ['status' => THESE_STATUS_SUBJECT_APPROVED]);
        $other = $this->getDataGenerator()->create_and_enrol($this->course)->id;
        $this->generator->create_dossier($this->these, $other, [
            'status' => THESE_STATUS_DEFENSE_VALIDATED, 'defensedate' => $now + 2 * DAYSECS, 'defenselocation' => 'Salle 12',
        ]);
        $content = \mod_these\local\notifications::digest_content($this->these, $now);
        $this->assertCount(1, $content['todo']);
        $this->assertCount(1, $content['defenses']);
        $this->assertStringContainsString('Salle 12', $content['defenses'][0]);

        $sink = $this->redirectEmails();
        $this->assertSame(1, \mod_these\local\notifications::send_weekly_digests($now));
        $this->assertContains($this->deve->email, array_column($sink->get_messages(), 'to'));
        \mod_these\local\scopesettings::set(these_settings_scope($this->these), ['weeklydigest' => 0]);
        $this->assertSame(0, \mod_these\local\notifications::send_weekly_digests($now));
    }

    /**
     * Récapitulatif envoyé une fois par semaine : une seconde exécution de la tâche, même le
     * lendemain, ne renvoie rien ; la semaine suivante, si.
     *
     * @covers \mod_these\task\send_digest
     */
    public function test_digest_sent_once_a_week(): void {
        $this->setup_activity();
        $now = time();
        $this->generator->create_dossier($this->these, $this->student->id, ['status' => THESE_STATUS_SUBJECT_APPROVED]);

        $sink = $this->redirectEmails();
        $task = new \mod_these\task\send_digest();
        ob_start();
        $task->execute();
        $task->execute();
        $output = ob_get_clean();
        $this->assertCount(1, $sink->get_messages());
        $this->assertStringContainsString('1 récapitulatif(s)', $output);
        $this->assertStringContainsString('0 récapitulatif(s)', $output);
        $this->assertStringContainsString('déjà envoyé', $output);
        $this->assertEqualsWithDelta($now, (int) get_config('mod_these', 'lastdigest' . $this->these->id), 5);

        $lines = [];
        $trace = function ($line) use (&$lines) {
            $lines[] = $line;
        };
        $this->assertSame(0, \mod_these\local\notifications::send_weekly_digests($now + 5 * DAYSECS, $trace));
        $this->assertSame(1, \mod_these\local\notifications::send_weekly_digests($now + 7 * DAYSECS, $trace));
        $this->assertCount(2, $sink->get_messages());
        $this->assertCount(2, $lines);
        $this->assertStringContainsString('envoyé à la DEVE', $lines[1]);
    }
}
