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
 * Dépôt des documents de soutenance par l'étudiant (phase 2, étape 1) : manuscrit, proposition de
 * date et de jury (la salle est attribuée par la DEVE), réponses au questionnaire préalable au jury.
 * Ouvert tant que le dossier est actif (préparation en plusieurs fois) ou renvoyé en phase 2.
 *
 * @package   mod_these
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/mod/these/locallib.php');

use mod_these\local\backlinks;
use mod_these\local\page;
use mod_these\output;
use mod_these\output\parts;

use mod_these\form\defense_form;

$id = required_param('id', PARAM_INT);

$activity = page::load_activity($id);
['cm' => $cm, 'course' => $course, 'these' => $these, 'context' => $context] = (array) $activity;
require_login($course, true, $cm);
require_capability('mod/these:submit', $context);

$viewurl = new moodle_url('/mod/these/view.php', ['id' => $cm->id]);
$dossier = these_get_user_dossier($these->id, $USER->id);
if (!$dossier || !these_defense_editable($dossier)) {
    redirect($viewurl, get_string('defensenoteditable', 'mod_these'), null, \core\output\notification::NOTIFY_INFO);
}

$PAGE->set_url('/mod/these/defense.php', ['id' => $cm->id]);
$PAGE->set_title(format_string($these->name) . ' - ' . get_string('depositdefense', 'mod_these'));
$PAGE->set_heading(format_string($course->fullname));
$PAGE->set_context($context);

$jury = these_get_jury($dossier->id);
$returned = (int) $dossier->status === THESE_STATUS_DEFENSE_RETURNED;
$questions = these_get_questions(these_settings_scope($these));
// Date de soutenance arrêtée par la DEVE avant le dépôt, et date limite du dépôt (premier dépôt).
$dateformat = get_string('strftimedatetime', 'langconfig');
$deadline = \mod_these\local\defenses::deposit_deadline($dossier, $context);
$deadlinepassed = '';
if (!\mod_these\local\defenses::defense_submittable($dossier)) {
    $dateinfo = get_string(
        (int) $dossier->status === THESE_STATUS_DATE_PROPOSED ? 'defensedatepending' : 'defensedatemissing',
        'mod_these',
        (object) ['date' => $dossier->proposeddate ? userdate($dossier->proposeddate, $dateformat) : '',
            'url' => \mod_these\local\defensedate::url($cm)->out()]
    );
} else {
    $info = (object) [
        'date' => $dossier->defensedate ? userdate($dossier->defensedate, $dateformat) : '',
        'location' => s(trim((string) $dossier->defenselocation)),
        'deadline' => $deadline ? userdate($deadline, get_string('strftimedate', 'langconfig')) : '',
    ];
    $dateinfo = get_string($deadline && !$returned ? 'defensedateinfo' : 'defensedateinfonodeadline', 'mod_these', $info);
    if ($deadline && !$returned && time() > $deadline) {
        $deadlinepassed = get_string('defensedeadlinepassed', 'mod_these', $info);
    }
}
// Cursus (DEFV, A6) : déclaré par l'étudiant tant que la DEVE ne l'a pas saisi.
$studiesrecorded = $DB->record_exists('these_a6', ['userid' => $dossier->userid]);
$mform = new defense_form($PAGE->url, [
    'jurycount' => count($jury),
    'jurorids' => array_map('intval', array_column($jury, 'jurorid')),
    'minjury' => $these->minjury,
    // L'étudiant ne peut pas figurer dans son jury (voir jury::validate_jury()).
    'studentid' => (int) $dossier->userid,
    'dateinfo' => $dateinfo,
    'submittable' => \mod_these\local\defenses::defense_submittable($dossier),
    'deadlinepassed' => $deadlinepassed,
    'studiesrecorded' => $studiesrecorded,
    'defvlabel' => get_string('a6bydevestatus', 'mod_these', \mod_these\local\a6::defv_label($dossier)),
    'a6label' => get_string('a6bydevestatus', 'mod_these', \mod_these\local\a6::label($dossier)),
    'teachinglisturl' => new moodle_url('/mod/these/teachinglist.php', ['cmid' => $cm->id]),
    'these' => $these,
    'context' => $context,
    'submitlabel' => $returned ? 'resubmitdefense' : 'submitdefense',
    'signername' => fullname($USER),
    // Questionnaire préalable au jury : rempli dans le dépôt.
    'questions' => $questions,
]);

$formdata = (object) array_merge(
    ['id' => $cm->id, 'dossierid' => $dossier->id],
    these_jury_form_data($jury),
    \mod_these\form\questionnaire_form::answers_data($questions, these_get_answers($dossier->id))
);
$draftitemid = file_get_submitted_draft_itemid('manuscript');
$fileoptions = these_filemanager_options('manuscript');
file_prepare_draft_area($draftitemid, $context->id, 'mod_these', 'manuscript', $dossier->id, $fileoptions);
$formdata->manuscript = $draftitemid;
$formdata->titleen = $dossier->titleen;
$formdata->conclusions = $dossier->conclusions;
// Données de l'étudiant : celles déjà enregistrées, à défaut son profil et sa fiche de sujet.
$bordereau = these_get_bordereau($dossier) + [
    'birthname' => core_text::strtoupper($USER->lastname),
    'firstnames' => $USER->firstname,
    'city' => $USER->city,
    'country' => $USER->country ? get_string($USER->country, 'countries') : '',
    'phone' => $USER->phone1,
    'summaryfr' => $dossier->summary,
    'keywords' => these_split_keywords($dossier->keywords),
];
foreach ($bordereau as $field => $value) {
    if ($field === 'keywords') {
        $formdata->bkeyword = array_slice(array_values((array) $value), 0, \mod_these\local\bordereau::BORDEREAU_KEYWORDS);
    } else {
        $formdata->{'b' . $field} = $value;
    }
}
// Ligne du directeur de thèse (la deuxième, figée) préremplie au premier dépôt : le directeur extérieur
// s'il y en a un, sinon le directeur du dossier.
if (empty($jury) && !empty($dossier->externaldirector) && trim((string) $dossier->extdirectorname) !== '') {
    $formdata->juryname = [1 => trim($dossier->extdirectorname)];
    $formdata->jurystatus = [1 => \mod_these\local\jury::director_status($dossier)];
    $formdata->juryemail = [1 => (string) $dossier->extdirectoremail];
    $formdata->juryinstitution = [1 => (string) $dossier->extdirectorinstitution];
} else if (empty($jury) && $dossier->directorid && ($director = $DB->get_record('user', ['id' => $dossier->directorid]))) {
    // Statut repris de l'annuaire des enseignants quand le directeur y figure ; sinon à choisir.
    $formdata->juryname = [1 => fullname($director)];
    $formdata->jurystatus = [1 => \mod_these\local\jury::director_status($dossier, $director->email)];
    $formdata->juryemail = [1 => $director->email];
    $formdata->juryinstitution = [1 => $these->establishmentname];
}
$mform->set_data($formdata);

if ($mform->is_cancelled()) {
    redirect($viewurl);
} else if ($data = $mform->get_data()) {
    $submit = !empty($data->submitdefense);
    // Réponses au questionnaire et dossier de soutenance enregistrés dans une même opération, sous le
    // verrou du dossier : un formulaire périmé (dossier soumis ou validé entre-temps) est refusé
    // avant d'avoir modifié les réponses, et un enregistrement interrompu n'en écrit aucune.
    these_dossier_operation($dossier, function () use ($these, $cm, $dossier, $questions, $data, $submit, $USER) {
        // Réponses au questionnaire, enregistrées avec le brouillon comme à la soumission.
        // Une thèse tient en un volume : le bordereau le porte sans que l'étudiant le saisisse.
        $data->bnbvolumes = 1;
        if ($questions) {
            these_save_answers($dossier, $questions, $data);
        }
        // Manuscrit enregistré dans l'opération (double envoi du formulaire).
        these_save_defense(
            $these,
            $cm,
            $dossier,
            $data,
            $submit,
            $USER->id,
            $submit ? these_signature_from_form($data) : null,
            ['manuscript' => $data->manuscript]
        );
    });
    redirect(
        $viewurl,
        get_string($submit ? 'defensesubmittedmsg' : 'draftsaved', 'mod_these'),
        null,
        \core\output\notification::NOTIFY_SUCCESS
    );
}

// Avancement : rubriques complètes repliées, rubriques à compléter dépliées et listées en tête.
$progress = null;
if (!$mform->is_submitted()) {
    $sections = $mform->section_progress((array) $formdata);
    $mform->expand_incomplete($sections);
    $items = array_map(function ($section) use ($cm) {
        $url = new moodle_url('/mod/these/defense.php', ['id' => $cm->id], 'id_' . $section['name']);
        return [
            parts::link($url, $section['label'], ''),
            parts::text(' '),
            $section['missing']
                ? parts::badge(get_string('defensesectionmissing', 'mod_these', $section['missing']), 'badge badge-warning')
                : parts::badge(get_string('defensesectioncomplete', 'mod_these'), 'badge badge-success'),
        ];
    }, $sections);
    $complete = count(array_filter(array_column($sections, 'missing'), function ($missing) {
        return !$missing;
    }));
    $progress = new output\message(array_merge(
        [parts::strong(get_string('defenseprogress', 'mod_these', (object) [
            'complete' => $complete,
            'total' => count($sections),
        ]))],
        [parts::html($PAGE->get_renderer('mod_these')->render(new output\bullet_list($items)))]
    ), 'alert alert-secondary these-defense-progress');
}

$renderer = $PAGE->get_renderer('mod_these');
echo $OUTPUT->header();
echo $OUTPUT->heading(get_string('depositdefense', 'mod_these'));
echo backlinks::render(backlinks::student_dossier($cm));
if ($returned && trim((string) $dossier->returncomment) !== '') {
    echo $renderer->render(new output\message([
        parts::strong(get_string('returncomment', 'mod_these')),
        parts::br(),
        parts::html(format_text($dossier->returncomment, FORMAT_PLAIN)),
    ], 'alert alert-warning'));
}
if (these_is_adjourned($dossier)) {
    echo $renderer->render(new output\message(get_string(
        'adjournednoticestudent',
        'mod_these',
        userdate($dossier->statustime, get_string('strftimedate', 'langconfig'))
    ), 'alert alert-warning'));
}
echo $OUTPUT->box(get_string('defenseintro', 'mod_these', (int) $these->minjury), 'generalbox mb-3');
if ($progress) {
    echo $renderer->render($progress);
}
$mform->display();
echo $OUTPUT->footer();
