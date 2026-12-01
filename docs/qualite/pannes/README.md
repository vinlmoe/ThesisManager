# Banc d'injection de pannes de mod_these

Scripts du test décrit dans `../test-de-pannes-2026-11-30.tex` : chaque procédure est arrêtée à
l'une de ses écritures en base, puis l'état laissé est contrôlé. Ils tournent contre un Moodle 4.5
de test (PostgreSQL 16) où `mod_these` et `mod_thesesynthesis` sont copiés, avec le jeu de données
de `tools/stresstest/`.

**Jamais sur un site réel** : le pilote arrête des traitements en plein milieu, c'est son objet.

## Pilote

`faulty_native_moodle_database.php` étend le pilote PostgreSQL de Moodle. Il compte les écritures
(`INSERT`, `UPDATE`, `DELETE`, hors tables de session, de journal et de configuration), note pour
chacune si une transaction est ouverte, et peut arrêter le processus juste avant la k-ième.

```sh
cp faulty_native_moodle_database.php <moodle>/lib/dml/
# config.php du Moodle de test : $CFG->dbtype = 'faulty';
```

Sans réglage, il se comporte comme le pilote d'origine.

- **Ligne de commande** : variables `FAULT_AT=k`, `FAULT_MODE=kill|exit|throw`,
  `FAULT_TRACE=fichier.jsonl`, ou `faulty_native_moodle_database::arm(k, mode)` dans un script.
  `kill` : `SIGKILL` (processus tué) ; `exit` : fin du script, fonctions d'arrêt de Moodle exécutées
  (délai d'exécution ou mémoire dépassés) ; `throw` : erreur d'écriture de la base.
- **Web** : le fichier `<dataroot>/fault.json`
  (`{"match": "/mod/these/defense.php", "at": 2, "mode": "exit", "post": true}`) est consommé par
  la première requête qui correspond.
- **Trace** : tant que `<dataroot>/fault-trace.on` existe, chaque écriture des pages de `/mod/`
  est ajoutée à `<dataroot>/fault-trace.jsonl` (requête, table, transaction ouverte ou non).

## Scripts

`MOODLE_CONFIG` donne le chemin de `config.php` (qui doit contenir `$CFG->noemailever = true;`).

- `analyse_web.py fault-trace.jsonl` : pages dont les écritures dans les tables du module se font en
  plusieurs temps. La trace du rapport vient des parcours Playwright (dépôt StageCompagnon,
  `docs/audit/parcours/`) rejoués avec la trace activée.
- `static_scan.php mod/these mod/thesesynthesis` : fonctions qui font au moins deux écritures sans
  ouvrir de transaction ; candidats dont il reste à remonter les appelants.
- `these_fault.php <moodle> tools/stresstest --mode=kill|throw|trace --iter=1500 --seed=9` : tire
  des opérations du banc de charge et arrête chacune à une écriture tirée au hasard, dans un
  processus séparé, puis vérifie les invariants du banc sur tous les dossiers, les dossiers sans
  historique et les verrous restants. `--mode=trace` écrit seulement la suite des écritures de
  chaque opération (`analyse.py` la résume). Les opérations du banc reproduisent les pages à la main :
  une écriture hors transaction relevée ici est à confirmer sur la page elle-même.
- `a6_coupe.php state|cut|save <n>` : validation des études modifiée sur un dossier dont la fiche
  signalétique ou les agréments sont signés et non scellés ; `cut` tue le processus après
  l'enregistrement de la validation.
- `hold_lock.php <dossier> <secondes>` : retient le verrou d'un dossier, comme une opération en cours ;
  lancé avant `a6_coupe.php save`, il reproduit le constat sans aucune panne.
- `reponses_formulaire_perime.php avant|apres` : formulaire du dossier de soutenance renvoyé alors
  que le dossier n'est plus modifiable, dans l'ordre des écritures de la page avant et après
  correction.
- `import_coupe.php <tag> prepare|run|count` : import CSV de quarante dossiers ;
  `FAULT_AT=22 FAULT_MODE=kill php import_coupe.php <tag> run` l'arrête à la onzième ligne.

## Journaux

`logs/` garde les sorties des campagnes du rapport : `parcours-trace.jsonl` (écritures des pages de
`mod_these` et `mod_thesesynthesis` pendant les parcours), `coupures-au-hasard-ecarts.txt` (écarts des
deux campagnes de coupures), `charge-1500x8.json` (rapport de `stress.php` à 1 500 dossiers et huit
processus) et `pages-1449-dossiers.json` (rapport de `perf.php` sur ce jeu de données).
`charge-400x6-code-corrige.json` est le rapport de `stress.php` rejoué sur le code corrigé.
