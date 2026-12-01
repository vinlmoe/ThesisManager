<?php
// Import CSV des dossiers (import.php) arrêté en cours : lignes déjà créées, dossier sans historique, relance.
define('CLI_SCRIPT', true);
require(getenv('MOODLE_CONFIG'));
require_once($CFG->libdir . '/testing/generator/lib.php');
require_once($CFG->dirroot . '/mod/these/lib.php');
require_once($CFG->dirroot . '/mod/these/locallib.php');
\core\session\manager::set_user(get_admin());
$these = $DB->get_record('these', [], '*', IGNORE_MULTIPLE);
$tag = $argv[1];
if ($argv[2] === 'prepare') {
    $gen = new testing_data_generator();
    $role = $DB->get_field('role', 'id', ['shortname' => 'student']);
    $lines = ['student;title'];
    for ($i = 1; $i <= 40; $i++) {
        $u = $gen->create_user(['username' => "imp{$tag}_$i", 'email' => "imp{$tag}_$i@example.org"]);
        $gen->enrol_user($u->id, $these->course, $role);
        $lines[] = "imp{$tag}_$i@example.org;Sujet importé $i";
    }
    file_put_contents(__DIR__ . "/import-$tag.csv", implode("\n", $lines) . "\n");
    exit(0);
}
$count = function () use ($DB, $tag) {
    $d = $DB->count_records_sql("SELECT COUNT(*) FROM {these_dossier} d JOIN {user} u ON u.id = d.userid WHERE u.username LIKE ?", ["imp{$tag}\\_%"]);
    $nolog = $DB->count_records_sql("SELECT COUNT(*) FROM {these_dossier} d JOIN {user} u ON u.id = d.userid WHERE u.username LIKE ?
        AND NOT EXISTS (SELECT 1 FROM {these_log} l WHERE l.dossierid = d.id)", ["imp{$tag}\\_%"]);
    return "$d dossier(s) importé(s) sur 40, dont $nolog sans historique";
};
if ($argv[2] === 'count') {
    echo $count(), "\n";
    exit(0);
}
$report = \mod_these\local\import::import_dossiers($these, file_get_contents(__DIR__ . "/import-$tag.csv"), 'semicolon', 'UTF-8', false, $USER->id);
$ok = count(array_filter($report, fn($r) => $r['ok']));
$msgs = array_count_values(array_map(fn($r) => $r['ok'] ? 'créé' : $r['message'], $report));
echo "import terminé : ", json_encode($msgs, JSON_UNESCAPED_UNICODE), " → ", $count(), "\n";
