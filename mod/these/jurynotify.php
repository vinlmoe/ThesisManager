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

/**
 * Renvoi à tous les membres du jury de leur désignation et de leur lien d'accès aux documents
 * (DEVE), une fois l'éligibilité validée.
 *
 * @package   mod_these
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/mod/these/locallib.php');

use mod_these\local\page;

$id = required_param('id', PARAM_INT);
$dossierid = required_param('dossierid', PARAM_INT);

$activity = page::load_activity($id);
['cm' => $cm, 'course' => $course, 'these' => $these, 'context' => $context] = (array) $activity;
require_login($course, true, $cm);
these_require_service($context, 'deve');
require_sesskey();

$dossier = $DB->get_record('these_dossier', ['id' => $dossierid, 'theseid' => $these->id], '*', MUST_EXIST);
// Dossier réduit à son procès-verbal (données de l'étudiant effacées) : plus aucune action.
\mod_these\local\dossiers::require_in_circuit($dossier);
// Jury non encore validé, ou accès révoqué (dossier clos) : aucun lien à envoyer.
if (!\mod_these\local\juryaccess::jury_notifiable($dossier)) {
    throw new moodle_exception('invalidparameter', 'debug');
}
$result = these_notify_jury($these, $cm, $dossier, true);
$message = get_string('juryaccessresent', 'mod_these', $result->sent)
    . ($result->missing ? ' ' . get_string('jurynotifiedmissing', 'mod_these', s(implode(', ', $result->missing))) : '');
redirect(
    new moodle_url('/mod/these/dossier.php', ['id' => $cm->id, 'dossierid' => $dossier->id]),
    $message,
    null,
    \core\output\notification::NOTIFY_SUCCESS
);
