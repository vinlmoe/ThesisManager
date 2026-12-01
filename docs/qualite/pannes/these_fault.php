<?php
// Injection de pannes dans les opérations du circuit des thèses (banc tools/stresstest).
// php these_fault.php <moodle> <stresstest> --mode=trace|kill|throw --iter=200 --students=30 --populate=40 --seed=1
define('CLI_SCRIPT', true);
require(rtrim($argv[1], '/') . '/config.php');
require_once($CFG->libdir . '/clilib.php');
require_once(rtrim($argv[2], '/') . '/runner.php');
[$o] = cli_get_params(['mode' => 'trace', 'iter' => 200, 'students' => 30, 'populate' => 40, 'seed' => 1,
    'maxk' => 40, 'out' => 'these', 'ops' => ''], []);
$trace = __DIR__ . "/{$o['out']}-{$o['mode']}.jsonl";
@unlink($trace);
$runner = new stress_runner((int) $o['seed']);
$runner->render = false;
$runner->setup((int) $o['students'], 2);
if (!$DB->count_records('these_dossier')) {
    $runner->populate((int) $o['populate'], 0, 1);
}
mtrace('Dossiers : ' . $DB->count_records('these_dossier'));
$only = array_filter(explode(',', $o['ops']));

function check_all($runner) {
    $v = [];
    foreach ($runner->dossier_ids() as $id) {
        foreach ($runner->check_dossier($id) as $m) {
            $v[] = "#$id $m";
        }
    }
    foreach ($runner->check_global() as $m) {
        $v[] = "global $m";
    }
    return $v;
}
function extra_checks() {
    global $DB;
    $v = [];
    // Orphelins et restes : lignes filles sans dossier, verrous restants, transactions ouvertes.
    foreach (['these_signature', 'these_log', 'these_jury'] as $t) {
        if ($DB->get_manager()->table_exists($t) && $DB->get_manager()->field_exists($t, 'dossierid')) {
            $n = $DB->count_records_sql("SELECT COUNT(*) FROM {{$t}} x LEFT JOIN {these_dossier} d ON d.id = x.dossierid
                                          WHERE d.id IS NULL");
            if ($n) {
                $v[] = "orphelins $t : $n";
            }
        }
    }
    usleep(300000);
    $n = $DB->count_records_sql("SELECT COUNT(*) FROM pg_locks l JOIN pg_database b ON b.oid = l.database WHERE l.locktype = 'advisory' AND b.datname = current_database()");
    $nolog = $DB->count_records_sql("SELECT COUNT(*) FROM {these_dossier} d WHERE NOT EXISTS (SELECT 1 FROM {these_log} l WHERE l.dossierid = d.id) AND d.erasedtime IS NULL");
    if ($nolog) {
        $v[] = "dossiers sans historique : $nolog";
    }
    if ($n) {
        $v[] = "verrous consultatifs restants : $n";
    }
    return $v;
}

if ($o['mode'] === 'trace') {
    for ($i = 1; $i <= $o['iter']; $i++) {
        $name = $only ? $only[array_rand($only)] : $runner->draw_operation();
        faulty_native_moodle_database::arm(0, 'none', $trace, "$name#$i");
        $out = $runner->run_operation($name);
        faulty_native_moodle_database::disarm();
        file_put_contents($trace, json_encode(['tag' => "$name#$i", 'outcome' => $out]) . "\n", FILE_APPEND);
    }
    exit(0);
}

$known = array_flip(array_merge(check_all($runner), extra_checks()));
mtrace('Écarts avant la campagne : ' . count($known));
$dir = make_request_directory();
$found = [];
$hits = 0;
for ($i = 1; $i <= $o['iter']; $i++) {
    $DB->dispose();
    $pid = pcntl_fork();
    if ($pid === 0) {
        unset($GLOBALS['DB']);
        setup_DB();
        mt_srand($o['seed'] * 100000 + $i);
        $runner->seed = $o['seed'] * 100000 + $i;
        $name = $only ? $only[array_rand($only)] : $runner->draw_operation();
        $k = mt_rand(1, 100) <= 70 ? mt_rand(1, 6) : mt_rand(7, (int) $o['maxk']);
        file_put_contents("$dir/cur", "$name k=$k");
        faulty_native_moodle_database::arm($k, $o['mode'], $trace, "$name#$i");
        $out = $runner->run_operation($name);
        $n = faulty_native_moodle_database::disarm();
        file_put_contents("$dir/cur", "$name k=$k writes=$n outcome=$out" . ($n >= $k ? ' HIT' : ''));
        $DB->dispose();
        posix_kill(getmypid(), SIGKILL);
    }
    pcntl_waitpid($pid, $status);
    unset($GLOBALS['DB']);
    setup_DB();
    $cur = file_get_contents("$dir/cur");
    $killed = strpos($cur, 'writes=') === false;
    if (!$killed && strpos($cur, 'HIT') === false) {
        continue;
    }
    $hits++;
    $runner->users = $runner->users; // Les comptes peuvent avoir changé (suppression) : les contrôles relisent la base.
    $now = array_merge(check_all($runner), extra_checks());
    foreach ($now as $m) {
        if (!isset($known[$m])) {
            $known[$m] = 1;
            $last = '';
            foreach (array_reverse(file($trace)) as $line) {
                $r = json_decode($line, true);
                if (!empty($r['hit'])) {
                    $last = "avant {$r['verb']} {$r['table']} (écriture {$r['n']}, tx={$r['tx']})";
                    break;
                }
            }
            $found[] = "[$i] $cur | $last | $m";
            mtrace("ÉCART [$i] $cur | $last | $m");
        }
    }
}
mtrace("Pannes effectives : $hits / {$o['iter']} ; écarts nouveaux : " . count($found));
file_put_contents(__DIR__ . "/{$o['out']}-{$o['mode']}-ecarts.txt", implode("\n", $found) . "\n");
