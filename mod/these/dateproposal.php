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
 * Proposition de la date de soutenance par l'étudiant, avant le dépôt de son dossier de soutenance :
 * la DEVE la valide et réserve la salle (voir \mod_these\local\defensedate).
 *
 * @package   mod_these
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/mod/these/locallib.php');

use mod_these\local\backlinks;
use mod_these\local\defensedate;
use mod_these\local\page;
use mod_these\local\scopesettings;
use mod_these\output;
use mod_these\output\parts;

$id = required_param('id', PARAM_INT);

$activity = page::load_activity($id);
['cm' => $cm, 'course' => $course, 'these' => $these, 'context' => $context] = (array) $activity;
require_login($course, true, $cm);
require_capability('mod/these:submit', $context);

$viewurl = new moodle_url('/mod/these/view.php', ['id' => $cm->id]);
$dossier = these_get_user_dossier($these->id, $USER->id);
if (!$dossier || !defensedate::proposable($dossier)) {
    redirect($viewurl, get_string('dateproposalnotallowed', 'mod_these'), null, \core\output\notification::NOTIFY_INFO);
}

$PAGE->set_url(defensedate::url($cm));
$PAGE->set_title(format_string($these->name) . ' - ' . get_string('dateproposal', 'mod_these'));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_context($context);

$settings = scopesettings::for_context($context);
$mform = new \mod_these\form\dateproposal_form($PAGE->url, [
    'noticeweeks' => max(0, (int) $settings['datenoticeweeks']),
    'depositweeks' => max(0, (int) $settings['mindelayweeks']),
    'earliestdate' => scopesettings::earliest_proposal($context),
]);
$mform->set_data([
    'id' => $cm->id,
    'visio' => !empty(these_get_bordereau($dossier)['visio']) ? 1 : 0,
]);

if ($mform->is_cancelled()) {
    redirect($viewurl);
} else if ($data = $mform->get_data()) {
    defensedate::propose($these, $cm, $dossier, $USER->id, (int) $data->proposeddate, !empty($data->visio));
    redirect($viewurl, get_string('dateproposalsaved', 'mod_these'), null, \core\output\notification::NOTIFY_SUCCESS);
}

$renderer = $PAGE->get_renderer('mod_these');
echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('dateproposal', 'mod_these'));
echo backlinks::render(backlinks::student_dossier($cm));
if (defensedate::refused($dossier)) {
    // Date précédente refusée par la DEVE : son motif.
    echo $renderer->render(new output\message([
        parts::strong(get_string('dateproposalrefused', 'mod_these')),
        parts::br(),
        parts::html(format_text($dossier->returncomment, FORMAT_PLAIN)),
    ], 'alert alert-warning'));
}
if ((int) $dossier->status === THESE_STATUS_DATE_CONFIRMED) {
    // Date déjà arrêtée : une nouvelle proposition la remplace et libère la salle.
    echo $renderer->render(new output\message(get_string('dateproposalreplace', 'mod_these', (object) [
        'date' => userdate($dossier->defensedate, get_string('strftimedaydatetime', 'langconfig')),
        'location' => (string) $dossier->defenselocation,
    ]), 'alert alert-warning'));
}
$mform->display();
echo $OUTPUT->footer();
