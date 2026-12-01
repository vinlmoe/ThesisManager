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

namespace mod_these\task;

use mod_these\local\juryaccess;

/**
 * Tâche ponctuelle : filet de la notification du jury à la validation de l'éligibilité.
 *
 * La page de validation prévient le jury juste après l'opération qui valide le dossier. Si la requête
 * s'arrête entre les deux, le dossier est validé et personne n'est prévenu. Cette tâche est mise en
 * file dans l'opération de validation, donc annulée avec elle, et passe quelques minutes plus tard :
 * elle prévient les membres qui ne l'ont pas été, et ne fait rien si la page a fini son travail. Elle
 * ne porte que l'identifiant du dossier : les liens d'accès sont créés à l'envoi, jamais stockés.
 *
 * @package   mod_these
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class notify_jury extends \core\task\adhoc_task {
    /** @var int Délai avant le passage, en secondes : la page a largement fini, ou ne finira plus. */
    const DELAY = 300;

    /**
     * Met en file la vérification pour un dossier.
     *
     * @param int $dossierid
     * @return void
     */
    public static function queue(int $dossierid): void {
        $task = new self();
        $task->set_component('mod_these');
        $task->set_custom_data((object) ['dossierid' => $dossierid]);
        $task->set_next_run_time(time() + self::DELAY);
        \core\task\manager::queue_adhoc_task($task);
    }

    /**
     * Prévient les membres du jury qui ne l'ont pas été, si le dossier s'y prête encore.
     *
     * @return void
     */
    public function execute() {
        global $CFG, $DB;

        require_once($CFG->dirroot . '/mod/these/lib.php');

        $dossier = $DB->get_record('these_dossier', ['id' => (int) $this->get_custom_data()->dossierid]);
        // Dossier supprimé, renvoyé, clos, abandonné ou effacé depuis : plus rien à annoncer.
        if (!$dossier || !juryaccess::jury_notifiable($dossier)) {
            return;
        }
        $these = $DB->get_record('these', ['id' => $dossier->theseid]);
        $cm = $these ? get_coursemodule_from_instance('these', $these->id, 0, false, IGNORE_MISSING) : null;
        if (!$cm) {
            return;
        }
        $result = juryaccess::notify_jury($these, $cm, $dossier);
        if ($result->sent) {
            mtrace("mod_these : dossier {$dossier->id}, {$result->sent} membre(s) du jury prévenu(s) après coup.");
        }
    }
}
