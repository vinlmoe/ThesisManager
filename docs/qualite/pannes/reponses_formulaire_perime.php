<?php
// defense.php : réponses du questionnaire écrites avant l'opération du dossier (these_save_answers puis
// these_save_defense). Un formulaire périmé modifie les réponses d'un dossier déjà soumis.
define('CLI_SCRIPT', true);
require(getenv('MOODLE_CONFIG'));
require_once($CFG->dirroot . '/mod/these/lib.php');
require_once($CFG->dirroot . '/mod/these/locallib.php');
$rows = $DB->get_records_sql("SELECT d.* FROM {these_dossier} d WHERE d.status >= ? AND d.status NOT IN (?, ?)
    AND EXISTS (SELECT 1 FROM {these_answer} a WHERE a.dossierid = d.id) ORDER BY d.status DESC",
    [THESE_STATUS_DEFENSE_SUBMITTED, THESE_STATUS_CANCELLED, THESE_STATUS_DEFENSE_RETURNED]);
$dossier = reset($rows);
if (!$dossier) { die("aucun dossier soumis avec réponses\n"); }
$these = $DB->get_record('these', ['id' => $dossier->theseid]);
$cm = get_coursemodule_from_instance('these', $these->id);
$questions = these_get_questions(these_settings_scope($these));
$show = function () use ($DB, $dossier) {
    return json_encode($DB->get_records_menu('these_answer', ['dossierid' => $dossier->id], 'questionid', 'questionid, value'),
        JSON_UNESCAPED_UNICODE);
};
echo "Dossier {$dossier->id}, statut " . \mod_these\local\workflow::status_label($dossier->status) . " (soutenance déjà déposée)\n";
echo "Réponses avant : ", $show(), "\n";
// L'étudiant renvoie un formulaire ouvert quand le dossier était encore modifiable (autre onglet) :
// defense.php a lu le dossier « actif » ; ses écritures suivent dans le même ordre que la page.
\core\session\manager::set_user($DB->get_record('user', ['id' => $dossier->userid]));
$stale = clone $dossier;
$stale->status = THESE_STATUS_ACTIVE;
$data = (object) [];
foreach ($questions as $q) {
    $data->{'q' . $q->id} = '';
}
$page = function () use ($these, $cm, $stale, $questions, $data, $dossier) {
    these_save_answers($stale, $questions, $data);
    these_save_defense($these, $cm, $stale, (object) ['proposeddate' => time() + 90 * DAYSECS], false, $dossier->userid, null, []);
};
try {
    if (($argv[1] ?? '') === 'avant') {
        // Ordre de la page avant correction : réponses, puis opération du dossier.
        $page();
    } else {
        // Page corrigée : les deux dans une même opération du dossier.
        these_dossier_operation($stale, $page);
    }
    echo "enregistrement accepté ?!\n";
} catch (moodle_exception $e) {
    echo "enregistrement refusé : {$e->errorcode}\n";
}
echo "Réponses après : ", $show(), "\n";
