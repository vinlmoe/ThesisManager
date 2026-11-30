<?php
// Retient le verrou d'un dossier pendant N secondes (une opération en cours sur ce dossier).
define('CLI_SCRIPT', true);
require(getenv('MOODLE_CONFIG'));
$lock = \core\lock\lock_config::get_lock_factory('mod_these')->get_lock('dossier' . (int) $argv[1], 1);
echo $lock ? "verrou pris\n" : "verrou indisponible\n";
sleep((int) $argv[2]);
$lock->release();
