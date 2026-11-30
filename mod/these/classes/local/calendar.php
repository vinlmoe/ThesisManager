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

namespace mod_these\local;

use stdClass;

/**
 * Soutenances dans le calendrier Moodle : un événement de cours par soutenance dont la date est
 * arrêtée par la DEVE (dossier validé et au-delà), visible des participants du cours qui voient
 * l'activité. Il porte l'étudiant, la date, la durée, la salle et le jury ; le titre d'une thèse
 * confidentielle n'y figure pas. L'événement suit le dossier : déplacé avec la soutenance, supprimé
 * à l'abandon ou à l'ajournement.
 *
 * @package   mod_these
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class calendar {
    /** @var string Type des événements de soutenance. */
    const EVENTTYPE = 'defense';

    /**
     * Identifiant de l'événement d'un dossier.
     *
     * @param stdClass $dossier
     * @return string
     */
    protected static function uuid(stdClass $dossier) {
        return 'these-dossier-' . (int) $dossier->id;
    }

    /**
     * Le dossier a-t-il une soutenance à afficher au calendrier ? Pas un dossier réduit à son
     * procès-verbal (données de l'étudiant effacées) : l'événement porte le nom de l'étudiant.
     *
     * @param stdClass $dossier
     * @return bool
     */
    public static function has_event(stdClass $dossier) {
        return !empty($dossier->defensedate) && (int) $dossier->status >= THESE_STATUS_DEFENSE_VALIDATED
            && !dossiers::is_erased($dossier);
    }

    /**
     * Crée, met à jour ou supprime l'événement de soutenance d'un dossier. L'événement est cherché
     * par son identifiant (uuid) dans toutes les activités : une copie portée par une autre activité
     * que celle du dossier (duplication ou restauration de l'activité) est supprimée, comme tous les
     * événements d'un dossier qui n'a plus de soutenance à afficher. Un événement déjà à jour n'est
     * pas réécrit.
     *
     * @param stdClass $dossier
     * @return void
     */
    public static function sync(stdClass $dossier) {
        global $CFG, $DB;

        require_once($CFG->dirroot . '/calendar/lib.php');
        $these = $DB->get_record('these', ['id' => $dossier->theseid]);
        $cm = $these ? get_coursemodule_from_instance('these', $these->id, 0, false, IGNORE_MISSING) : null;
        $existing = $DB->get_records('event', [
            'modulename' => 'these',
            'eventtype' => self::EVENTTYPE,
            'uuid' => self::uuid($dossier),
        ], 'id ASC');
        $data = $cm && self::has_event($dossier) ? self::event_data($these, $cm, $dossier) : null;
        $record = null;
        foreach ($existing as $event) {
            if ($data !== null && $record === null && (int) $event->instance === (int) $dossier->theseid) {
                $record = $event;
                continue;
            }
            // Doublon, copie dans une autre activité, ou soutenance qui n'a plus lieu d'être affichée.
            \calendar_event::load($event)->delete();
        }
        if ($data === null) {
            return;
        }
        if (!$record) {
            \calendar_event::create($data, false);
        } else if (!self::up_to_date($record, $data)) {
            \calendar_event::load($record)->update($data, false);
        }
    }

    /**
     * L'événement enregistré porte-t-il déjà les données attendues ?
     *
     * @param stdClass $record Événement (table event).
     * @param stdClass $data Voir event_data().
     * @return bool
     */
    protected static function up_to_date(stdClass $record, stdClass $data) {
        foreach ((array) $data as $field => $value) {
            if (!property_exists($record, $field) || (string) $record->$field !== (string) $value) {
                return false;
            }
        }
        return true;
    }

    /**
     * Après la restauration (ou la duplication) d'une activité : supprime ses événements de soutenance
     * qui ne correspondent à aucun de ses dossiers (événements copiés par Moodle avec l'activité, même
     * sans données d'utilisateurs, et qui désignent les dossiers de l'activité d'origine), puis crée
     * ceux des dossiers restaurés.
     *
     * @param int $theseid Activité restaurée.
     * @return void
     */
    public static function sync_instance($theseid) {
        global $CFG, $DB;

        require_once($CFG->dirroot . '/calendar/lib.php');
        $dossiers = $DB->get_records('these_dossier', ['theseid' => (int) $theseid]);
        $events = $DB->get_records('event', [
            'modulename' => 'these',
            'instance' => (int) $theseid,
            'eventtype' => self::EVENTTYPE,
        ]);
        foreach ($events as $event) {
            $id = self::dossier_id((string) $event->uuid);
            if (!$id || !isset($dossiers[$id])) {
                \calendar_event::load($event)->delete();
            }
        }
        foreach ($dossiers as $dossier) {
            self::sync($dossier);
        }
    }

    /**
     * Dossier désigné par l'identifiant d'un événement de soutenance.
     *
     * @param string $uuid
     * @return int 0 si l'identifiant n'est pas celui d'un dossier.
     */
    protected static function dossier_id($uuid) {
        return preg_match('/^these-dossier-(\d+)$/', $uuid, $match) ? (int) $match[1] : 0;
    }

    /**
     * Données de l'événement d'un dossier.
     *
     * @param stdClass $these
     * @param stdClass $cm
     * @param stdClass $dossier
     * @return stdClass
     */
    protected static function event_data(stdClass $these, stdClass $cm, stdClass $dossier) {
        global $DB;

        $student = $DB->get_record('user', ['id' => $dossier->userid]);
        $name = $student ? fullname($student) : '-';
        $lines = [];
        if (empty($dossier->confidential) && trim((string) $dossier->title) !== '') {
            $lines[] = s($dossier->title);
        }
        if (trim((string) $dossier->defenselocation) !== '') {
            $lines[] = get_string('defenselocation', 'mod_these') . ' : ' . s($dossier->defenselocation);
        }
        $roles = workflow::jury_role_options();
        $jury = array_map(function ($member) use ($roles) {
            return s(trim($member->jurytitle . ' ' . $member->fullname)) . ' — ' . ($roles[$member->juryrole] ?? '');
        }, jury::get_jury($dossier->id));
        if ($jury) {
            $lines[] = get_string('jury', 'mod_these') . ' : ' . implode(' ; ', $jury);
        }
        return (object) [
            'name' => get_string('calendardefense', 'mod_these', $name),
            'description' => implode('<br />', $lines),
            'format' => FORMAT_HTML,
            'courseid' => (int) $cm->course,
            'groupid' => 0,
            'userid' => 0,
            'modulename' => 'these',
            'instance' => (int) $these->id,
            'eventtype' => self::EVENTTYPE,
            'uuid' => self::uuid($dossier),
            'timestart' => (int) $dossier->defensedate,
            'timeduration' => defenseconflicts::defense_duration($dossier),
            'visible' => (int) $cm->visible,
        ];
    }

    /**
     * Supprime les événements de soutenance de dossiers supprimés (effacement RGPD d'un étudiant, par
     * exemple), sans attendre la synchronisation quotidienne.
     *
     * @param int[] $dossierids
     * @return void
     */
    public static function delete_events(array $dossierids) {
        global $CFG, $DB;

        if (!$dossierids) {
            return;
        }
        require_once($CFG->dirroot . '/calendar/lib.php');
        $uuids = array_map(function ($id) {
            return 'these-dossier-' . (int) $id;
        }, $dossierids);
        [$insql, $params] = $DB->get_in_or_equal($uuids, SQL_PARAMS_NAMED);
        $params['modulename'] = 'these';
        $params['eventtype'] = self::EVENTTYPE;
        $events = $DB->get_records_select('event', "modulename = :modulename AND eventtype = :eventtype AND uuid $insql", $params);
        foreach ($events as $record) {
            \calendar_event::load($record)->delete();
        }
    }

    /** Fenêtre de la synchronisation quotidienne : soutenances des derniers jours et à venir. */
    const SYNC_WINDOW = 30 * DAYSECS;

    /**
     * Remet en accord le calendrier avec les dossiers (tâche quotidienne), sans réécrire tout
     * l'historique à chaque passage :
     * - les dossiers dont la soutenance tombe dans la fenêtre (SYNC_WINDOW avant aujourd'hui, et
     *   au-delà) sont synchronisés : ce sont les seuls dont l'événement peut encore changer sans
     *   passer par une opération du circuit, qui le synchronise elle-même ;
     * - un dossier dont la soutenance est arrêtée et qui n'a pas d'événement en reçoit un, quelle que
     *   soit sa date (soutenances fixées avant cette fonction, dossiers restaurés) ;
     * - un événement qui ne désigne plus un dossier de son activité ayant une soutenance à afficher
     *   (dossier supprimé, effacé, abandonné, copie d'une autre activité) est supprimé.
     * L'historique n'est que lu (événements, puis état de leurs dossiers par lots) ; seuls les
     * événements à corriger sont écrits.
     *
     * @return int Dossiers synchronisés ou événements supprimés.
     */
    public static function sync_all() {
        global $CFG, $DB;

        require_once($CFG->dirroot . '/calendar/lib.php');
        $count = 0;
        // Événements existants et état de leur dossier, lus par lots.
        $events = $DB->get_records(
            'event',
            ['modulename' => 'these', 'eventtype' => self::EVENTTYPE],
            'id ASC',
            'id, uuid, instance'
        );
        $states = [];
        $ids = array_filter(array_unique(array_map(function ($event) {
            return self::dossier_id((string) $event->uuid);
        }, $events)));
        foreach (array_chunk($ids, 1000) as $chunk) {
            $states += $DB->get_records_list('these_dossier', 'id', $chunk, '', 'id, theseid, status, defensedate, erasedtime');
        }
        $withevent = [];
        foreach ($events as $event) {
            $state = $states[self::dossier_id((string) $event->uuid)] ?? null;
            if ($state && (int) $state->theseid === (int) $event->instance && self::has_event($state)) {
                $withevent[(int) $state->id] = true;
                continue;
            }
            \calendar_event::load($event->id)->delete();
            $count++;
        }
        // Soutenances de la fenêtre, et soutenances arrêtées sans événement.
        $records = $DB->get_records_select(
            'these_dossier',
            'defensedate > 0 AND status >= :status AND erasedtime = 0',
            ['status' => THESE_STATUS_DEFENSE_VALIDATED],
            'id ASC',
            'id, defensedate'
        );
        $since = time() - self::SYNC_WINDOW;
        foreach ($records as $record) {
            if ((int) $record->defensedate < $since && isset($withevent[(int) $record->id])) {
                continue;
            }
            $dossier = $DB->get_record('these_dossier', ['id' => $record->id]);
            if ($dossier) {
                self::sync($dossier);
                $count++;
            }
        }
        return $count;
    }
}
