<?php
// Validation des études (A6/DEFV) modifiée : l'enregistrement et l'invalidation des signatures des documents
// qui l'impriment ne sont pas dans la même transaction. Arrêt entre les deux, puis nouvel enregistrement.
define('CLI_SCRIPT', true);
require(getenv('MOODLE_CONFIG'));
require_once($CFG->dirroot . '/mod/these/lib.php');
require_once($CFG->dirroot . '/mod/these/locallib.php');
\core\session\manager::set_user(get_admin());
$sql = "SELECT d.id, d.userid, COUNT(s.id) AS n FROM {these_dossier} d JOIN {these_signature} s ON s.dossierid = d.id
         WHERE s.timesigned > 0 AND s.doctype IN ('signaletique', 'agreement') AND s.slot NOT IN ('director', 'extdirector')
           AND d.erasedtime = 0
           AND NOT EXISTS (SELECT 1 FROM {files} f WHERE f.component = 'mod_these' AND f.filearea = 'sealed' AND f.itemid = d.id
                            AND f.filename = " . $DB->sql_concat('s.doctype', "'.pdf'") . ")
      GROUP BY d.id, d.userid ORDER BY d.id";
$candidates = array_values($DB->get_records_sql($sql));
$mode = $argv[1];
$signed = function ($dossierid) use ($DB) {
    return $DB->count_records_select('these_signature', "dossierid = ? AND timesigned > 0 AND doctype IN ('signaletique', 'agreement')
        AND slot NOT IN ('director', 'extdirector')", [$dossierid]);
};
if ($mode === 'list') {
    echo count($candidates), " dossier(s) avec fiche signalétique ou agréments signés et non scellés\n";
    exit(0);
}
$dossier = $candidates[(int) $argv[2]] ?? null;
if (!$dossier) {
    die("pas de dossier candidat\n");
}
$a6 = \mod_these\local\a6::get_for_user($dossier->userid);
$newdate = make_timestamp((int) (getenv("A6Y") ?: 2025), 6, 30);
if ($mode === 'state') {
    echo "dossier {$dossier->id} : A6 = ", userdate((int) ($a6['date'] ?? 0), '%d/%m/%Y'), ", signatures valides = ", $signed($dossier->id), "\n";
    exit(0);
}
if ($mode === 'cut') {
    faulty_native_moodle_database::arm(2, 'kill');
}
\mod_these\local\a6::set_for_user($dossier->userid, $newdate, 'VetAgro Sup', $USER->id, ['date' => $newdate, 'school' => 'VetAgro Sup']);
echo "enregistré sans coupure\n";
