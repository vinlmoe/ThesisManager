# Évolutions

Format : une section par version publiée de `mod_these` (et de `mod_thesesynthesis`
quand il change), de la plus récente à la plus ancienne. Une version publiée est
étiquetée `vX.Y.Z` : la CI crée l'étiquette et la publication GitHub, avec le
guide PDF, quand une nouvelle valeur de `release` arrive sur `main`.

**Première version publiée : `v0.11.3`** (`mod_these` et `mod_thesesynthesis`
2026102501). Le module n'ayant jamais été installé auparavant, les versions de
développement (0.9.0 à 0.11.2) sont regroupées dans celle-ci : une seule
structure de base (`db/install.xml`), sans étape de mise à jour, et des numéros
de version recalés sur la date. Les numéros entre parenthèses des sections de
développement ne correspondent à aucune version installable ; 0.11.2 n'a jamais
été étiquetée.

## mod_these 0.27.0 (2026121400) — retours de l'équipe (DEVE et bibliothèque)

Prise en compte du bilan des remarques de l'équipe de décembre 2026. Pas de
changement de schéma : deux nouveaux statuts, une étape de mise à jour pour le
délai du circuit et l'attestation de conformité ; `mod_thesesynthesis` est inchangé.

- **Date de soutenance proposée avant le dépôt du dossier.** Nouvelle étape en
  tête de la phase 2 : l'étudiant propose sa date (au moins 8 semaines à
  l'avance, paramètre « Préavis de la proposition de date »), après l'avoir
  convenue avec son jury (case à cocher, et accord du jury sur la
  visioconférence quand elle est demandée) ; la DEVE arrête la date, l'heure et
  le lieu et réserve la salle, ou refuse la date avec un motif. L'étudiant et
  son directeur reçoivent une confirmation (courriel modifiable « Date de
  soutenance arrêtée ») qui précise qu'elle ne porte que sur la salle et
  rappelle la date limite du dépôt. Nouveaux statuts « Date de soutenance
  proposée à la DEVE » (45) et « Date de soutenance arrêtée, dossier à
  déposer » (47) ; la frise compte deux étapes de plus. La date arrêtée figure
  au planning dès sa confirmation.
- **Dépôt du dossier 5 semaines avant la soutenance.** Le délai du circuit
  (4 semaines après le dépôt) devient le délai de dépôt avant la date retenue,
  de 5 semaines par défaut : le dossier se prépare en brouillon à tout moment,
  mais ne se soumet qu'une fois la date arrêtée et avant la date limite,
  rappelée dans le dossier et en tête du dépôt. Les portées restées à 4 semaines
  passent à 5 à la mise à jour. `defenses::save_defense()` accepte toujours une
  date transmise avec le dépôt (imports, outils).
- **Dépôt de soutenance par l'étudiant.** Cursus déclaré par l'étudiant (date
  du DEFV, date de validation de l'A6 ou « Je n'ai pas encore validé mon A6 »),
  tant que la DEVE ne l'a pas saisi ; nombre de volumes retiré (toujours 1) ;
  5 mots-clés au plus ; grille de conformité retirée du dépôt (le directeur la
  remplit à sa validation) ; case confirmant que confidentialité, embargo et
  diffusion ont été validés avec le directeur.
- **Jury saisi à la main, annuaire pour l'établissement.** Plus de champ « Titre
  ou qualité ». Un enseignant de l'établissement se choisit dans l'annuaire
  (liste « Enseignant de l'établissement » : nom, statut, établissement et
  courriel repris de sa fiche, éligible d'office) ; toute autre personne se
  saisit : nom, statut, établissement et courriel. Le statut
  est demandé à tous (seul un invité peut ne pas en avoir), dans la liste des
  statuts de l'annuaire, à laquelle s'ajoutent professeur hospitalier (PH),
  chargé de recherche (CR) et directeur de recherche (DR) ; pas de statut
  libre. La règle de présidence de l'annuaire est conservée (maître de
  conférences HDR, professeur, émérites) ; pour un PH, un CR ou un DR, la DEVE
  tranche. La civilité d'un membre saisi se déduit de son statut ; l'éligibilité
  de chaque membre votant saisi est vérifiée par la DEVE. Les jurys déjà enregistrés
  gardent leurs données.
- **Attestation de conformité en option.** Nouveau paramètre du circuit
  « Attestation de conformité », décoché d'origine : sans lui, la bibliothèque
  déclare le manuscrit conforme sans signer de document, et l'attestation n'est
  ni générée ni attendue. La mise à jour coche l'option sur un site qui a déjà
  signé une attestation.
- **Champs de l'étudiant formulés en questions.** Les libellés des formulaires
  de l'étudiant (sujet, dépôt de soutenance, corrections, nouvelle date)
  deviennent des questions ou des consignes (« Quel est le titre de votre
  thèse ? ») : chaînes `<champ>question`, les libellés d'origine restant ceux
  du dossier, des exports et des documents.
- **Dépôt du sujet.** Résumé retiré ; grade du directeur extérieur choisi dans
  une liste, avec une case attestant qu'il a été vérifié auprès de lui ; rappel
  de contacter la DEVE quand le directeur ne figure pas dans la liste ; liens
  vers les thèses en cours et les thèses soutenues (adresses modifiables dans
  les paramètres du circuit) pour vérifier que le sujet n'a pas été traité.
- **Sujet : DEVE et bibliothèque.** La DEVE renvoie un sujet à l'étudiant, sans
  choix du destinataire. La bibliothèque coche « Pris en charge par la BU » :
  plus de référence de notice ; l'étudiant et son directeur sont prévenus.
- **Changement de sujet.** Plus de motif demandé. Jusqu'à sa prise en charge par
  la bibliothèque, le dossier est signalé « Changement de sujet » dans le
  tableau de bord et sur les pages de validation, avec le titre du sujet
  remplacé.
- **Documents générés.** L'étudiant reçoit une « confirmation de soutenance »
  (`confirmation-etudiant.pdf`) au lieu d'une convocation ; la feuille de jury
  n'est plus générée (modèle retiré).
- **Frise.** « dossier dormant » devient « rédaction de la thèse ».
- Guide : version 2.24 ; les captures des écrans modifiés restent à régénérer.

## mod_these 0.26.2 (2026113000) — corrections du test de pannes

Corrections des constats du test de pannes du 30 novembre 2026
(`docs/qualite/test-de-pannes-2026-11-30.tex`) : ce qui reste en base quand une
procédure s'arrête en cours de route. Pas de changement de schéma ;
`mod_thesesynthesis` est inchangé.

- **Validation des études (A6, DEFV) : enregistrée avec l'invalidation des
  signatures, ou pas du tout.** La validation, l'invalidation des signatures
  des documents qui l'impriment et les lignes d'historique sont écrites dans
  une même transaction. Avant : quand un dossier de l'étudiant était retenu par
  une autre opération (ou la requête interrompue), la validation était
  enregistrée sans que les signatures soient invalidées, et l'enregistrer de
  nouveau ne les invalidait plus.
- **Dossier de soutenance : réponses au questionnaire dans l'opération du
  dossier.** `defense.php` les enregistrait avant ; un formulaire périmé
  (soutenance déposée ou validée entre-temps) les remplaçait sur un dossier qui
  n'était plus modifiable, tout en répondant que le dossier avait changé.
- **Création et import des dossiers : dossier et première ligne d'historique
  créés ensemble.** Un import ou une création interrompus ne laissent plus de
  dossier sans historique. L'import reste ligne par ligne : interrompu, il se
  relance avec le même fichier.
- **Signature sur place : ligne d'historique écrite dans l'opération** qui
  enregistre les signatures, et non après.
- **Jury prévenu même si la page de validation s'arrête.** La validation de
  l'éligibilité met en file, dans son opération, une tâche ponctuelle
  (`task\notify_jury`) qui passe cinq minutes plus tard et prévient les
  membres du jury que la page n'aurait pas prévenus. Elle ne fait rien si tous
  l'ont été, ou si le dossier a été renvoyé, clos ou abandonné. Elle ne porte
  que l'identifiant du dossier : aucun lien d'accès n'est stocké.
- Tests `interrupted_procedures_test` : une base de données de test qui échoue
  à sa k-ième écriture (`tests/fixtures/failing_database.php`) vérifie qu'une
  validation des études ou une création de dossier interrompues ne laissent
  rien.
- Banc d'injection de pannes (`docs/qualite/pannes/`) : pilote de base de
  données qui arrête un traitement à sa k-ième écriture, trace des écritures de
  chaque page, coupures au hasard des opérations du banc de charge.

## mod_these 0.26.1 (2026112900) et mod_thesesynthesis 0.8.2 (2026112900) — corrections de la relecture avant production

Corrections des constats de la relecture du 29 novembre 2026
(`docs/qualite/relecture-avant-production-2026-11-29.tex`). Les deux modules
passent en maturité `MATURITY_STABLE`. Pas de changement de schéma ; les
capacités du suivi déclarent de nouveaux risques (mise à jour de version
nécessaire).

- **Sécurité (bloquant) : liaison d'un suivi réservée à la DEVE.** Seule la
  DEVE d'une activité « Gestion des thèses » (capacité de la DEVE sans être
  agent de la bibliothèque) peut la lier à un suivi, qui devient la portée de
  tous ses paramètres ; le droit de tout voir ne suffit plus. Même contrôle à
  la restauration d'un suivi : un lien vers une activité non restaurée n'est
  gardé que si l'utilisateur qui restaure y a les droits de la DEVE.
  `managelinks` et `managesettings` déclarent RISK_CONFIG et RISK_PERSONAL.
- **Jury** : l'étudiant ne peut plus figurer dans son jury (adresse de son
  compte, directement ou par la fiche d'annuaire choisie) ; aucun membre n'est
  jamais rattaché à son compte.
- **Signatures conformes au document signé** :
  - la modification du dossier par la DEVE recalcule les signatures dans la
    même opération et liste celles qui sont annulées ;
  - la validation d'une étape recontrôle ses prérequis sous le verrou, sans
    les signatures que le recalcul va invalider, et la page de validation
    recalcule les signatures avant de les afficher ; le jury saisi par la DEVE
    est enregistré dans l'opération de la validation ;
  - le formulaire de signature (lien et sur place) porte l'empreinte des
    documents présentés : un document modifié, apparu ou retiré entre
    l'affichage et l'envoi fait refuser la signature, la page présente les
    documents à jour ; un emplacement déjà signé n'est pas remplacé par une
    seconde signature simultanée ; aucun emplacement n'est signé sans image ni
    nom, ni avec une signature enregistrée là où elle n'est pas proposée ; la
    signature sur place, cassée par ce changement (variable propre au lien à
    jeton lue à l'envoi), fonctionne à nouveau, défaut relevé par les tests de
    parcours sur le serveur de test ;
  - président du jury ou directeur remplacé : leurs signatures non scellées
    sont annulées et tracées, le nouveau président est invité ;
  - validation des études (DEFV, A6) modifiée : signatures non scellées de la
    fiche signalétique et de l'agrément administratif annulées sur les dossiers
    de l'étudiant (ces données sont lues dans `these_a6`, hors de l'empreinte) ;
  - une retouche de modèle n'annule plus les signatures d'une pièce scellée
    pour l'université ; la page des modèles avertit de l'effet d'une retouche.
- **Circuit** : après un renvoi, la date de soutenance retenue suit de
  nouveau la date proposée ; message juste après un ajournement ; pas de
  relance de la DEVE pour une soutenance programmée avant qu'elle ait eu lieu ;
  pas de lien de jury envoyé pour un dossier clos, notification à refaire
  après abandon puis réouverture.
- **Exploitation** : événements de calendrier copiés par la duplication ou la
  restauration d'une activité supprimés ; synchronisation quotidienne bornée
  (soutenances des 30 derniers jours et à venir, événements manquants ou
  orphelins), sans réécrire un événement à jour ; tâche de relance isolée par
  dossier et par signataire ; courriels aux destinataires sans compte envoyés
  après la validation de la transaction.
- **Données personnelles** : `daterequestcomment` effacé avec le dossier réduit
  au procès-verbal ; `these_setting` et les champs personnels de
  `these_dossier` et `these_jury` déclarés ; `these_a6.usermodified` dissocié
  à la suppression du compte ; jamais d'utilisateur 0 dans les listes.
- **Divers** : recherche du suivi limitée à 10 mots de 50 caractères (signalé
  à l'utilisateur) ; export tableur protégé aussi contre une formule précédée
  d'une tabulation, d'un retour chariot ou d'un saut de ligne ; INSTALL (PHP
  8.0) et commentaire de la CI (Moodle 4.1) corrigés. Guide 2.23.
- **Tests** : 334 + 37 (315 + 34 auparavant), un ou plusieurs par correction.

## mod_these 0.26.0 (2026103100) et mod_thesesynthesis 0.8.1 (2026103100) — jury reconnu par son compte, procès-verbal conservé, fin de la dette, test de charge

- **Membres du jury reconnus par leur compte, plus par leur adresse.** Le
  dernier constat de sécurité de l'analyse du 30 octobre est fermé : la
  connaissance du sujet d'une thèse confidentielle, l'accès aux documents
  depuis le compte et les jurys du suivi reposent sur le compte rattaché au
  membre (`these_jury.userid`), actif seulement (ni suspendu ni supprimé).
  Le compte est rattaché quand le membre est choisi dans l'annuaire et quand
  la DEVE valide son éligibilité, recalculé si l'adresse change ; la DEVE
  voit si un membre a un compte rattaché. Sans compte, le membre accède
  toujours par son lien. L'étape 2026103003 ajoute la colonne et rattache les
  membres existants (compte unique, confirmé et actif portant l'adresse de la
  fiche d'annuaire ou du membre ; aucun si l'adresse est ambiguë).
  Sauvegarde, restauration et confidentialité suivent. Chaînes
  `juryuseraccount`, `jurynoaccount`.
- **Procès-verbal conservé intact lors des suppressions de données
  personnelles** (archives publiques ; RGPD art. 17.3 b et d) : un dossier dont
  le PV est enregistré garde, après la suppression de l'étudiant, les champs
  du PV, le jury et les fichiers du PV ; le reste est effacé. La suppression
  d'un membre du personnel ne touche jamais le PV. L'export inclut toujours
  le PV. Décrit dans INSTALL (§ 4 bis) et le guide.
- **Code** : `dossiers` scindée par étape du circuit (`subjects`, `defenses`,
  `reviews`, `minutes`) ; méthodes longues découpées (import des paramètres,
  changement de sujet, import des dossiers, demande de signatures aux agents,
  apposition d'une signature, export du dossier, suivi des signatures,
  export RGPD) ; erreurs des `catch (\Throwable)` tracées en mode
  développeur.
- **Tests** : 287 + 26 (231 + 26 auparavant) — validation de 23 formulaires,
  import CSV dans les formats réels (BOM, `;` et Windows-1252 d'Excel,
  ISO-8859-1, guillemets, en-têtes), assertions structurelles sur le HTML
  rendu au lieu de balises exactes, attributs PHPUnit `CoversClass` et
  `CoversFunction` (PHPUnit 11), trois scénarios Behat pour le suivi.
- **Test de charge** (`tools/stresstest/`) : peuplement de milliers de
  dossiers, opérations du circuit tirées au hasard (annulations,
  réouvertures, changements de sujet, renvois, signatures, procès-verbaux,
  suppressions RGPD, comptes suspendus) avec vérification d'invariants,
  plusieurs processus concurrents sur les mêmes dossiers, mesure des pages
  lourdes. Défauts trouvés et corrigés, chacun avec un test :
  - ancien sujet d'une thèse confidentielle visible par la scolarité après
    un changement pour un sujet public (historique, PDF archivé) ;
  - lien de signature encore utilisable sur un dossier abandonné ;
  - modification du dossier par la DEVE, génération des documents,
    signature hors validation et relance des signatures faites hors du
    verrou du dossier : une action concurrente pouvait rétablir un statut
    périmé, recréer une signature révoquée ou supprimer les fichiers en
    cours d'envoi ;
  - événement « Soutenance » resté au calendrier après l'effacement du
    dossier ;
  - erreur au changement de sujet quand le compte du directeur est
    supprimé ;
  - nouvelle date demandée par la DEVE restée en attente après un renvoi et
    une nouvelle soumission.
- **Performances avec 2 000 dossiers** : le lien « Mes signatures (n) » de la
  navigation coûtait une quinzaine de requêtes par signature d'agent en
  attente sur tout le site ; signatures en attente, planning, export du
  registre, file « À traiter » et portée des paramètres lus par lot. Tableau
  de bord DEVE de 6 188 à 62 lectures (1,7 s à 0,35 s), export du registre de
  4 415 à 147 requêtes (3,2 s à 0,42 s).
- **Numéro d'enregistrement DEVE unique sur tout le site** (auparavant par
  activité : deux promotions la même année recevaient toutes deux 2026-001).
  La numérotation AAAA-NNN continue d'une promotion à l'autre ; le numéro est
  attribué sous un verrou commun au site (s'il est pris entre-temps, le
  dossier reçoit le suivant, annoncé à la DEVE) et garanti par un index
  unique ; un numéro saisi déjà pris est refusé. L'étape 2026103100 convertit
  les numéros vides en NULL et liste les doublons existants à corriger :
  l'index reste alors non unique jusqu'à `php mod/these/cli/devenumber_index.php`
  (voir INSTALL). Une restauration vide un numéro déjà attribué sur le site.
- **Grille de conformité enregistrée à la création de l'activité** (et de
  l'activité de suivi, à la restauration, et par l'étape 2026103100 pour les
  activités existantes) au lieu de la première lecture, qui échouait quand
  deux lectures étaient simultanées.
- **Dossier réduit à son procès-verbal après effacement RGPD : clos, archivé
  et sorti du circuit** (champ `these_dossier.erasedtime`) : plus aucune
  action possible, procès-verbal en lecture seule avec un avis d'archivage,
  soutenance retirée du calendrier. L'effacement prend le verrou de chaque
  dossier. L'étape 2026103100 reconnaît les dossiers déjà effacés.
- **Fichiers des formulaires enregistrés sous le verrou du dossier**
  (soutenance, rapport, procès-verbal, corrections, scans) : un double envoi
  est refusé proprement au lieu d'échouer.
- **Suivi des thèses paginé** (50 dossiers par page, « À traiter » comprise)
  et **recherche faite en base**, droits et sujet confidentiel compris : avec
  2 000 dossiers, suivi de la DEVE de 1,07 s à 0,33 s, recherche de 1,56 s à
  0,27 s. Le filtre texte cherche chaque mot, sans casse ni accents
  (« oedeme » trouve « Œdème », aussi sous MySQL et MariaDB) ; les dossiers
  suivis sont triés par dernière modification sur toutes les promotions.
- Guide 2.22.

## mod_these 0.25.0 (2026103002) et mod_thesesynthesis 0.8.0 (2026103002) — dette architecturale, messagerie et événements

Actions 12 à 14 du plan de `docs/qualite/analyse-qualite-2026-10-30.tex`.
Aucun changement de schéma ; `mod_thesesynthesis` 0.8.0 exige `mod_these`
2026103002 (rappels de composant).

- **Notifications par la messagerie de Moodle** pour les destinataires qui
  ont un compte : cinq fournisseurs (`dossierawaiting`, `statuschanged`,
  `signaturerequest`, `juryconvocation`, `digest`, courriel et notification
  web par défaut), réglables dans les préférences de notification de chaque
  utilisateur. Les destinataires extérieurs et les envois avec pièce jointe
  restent en courriel. Chaînes `messageprovider:*`.
- **Événements Moodle** du cycle de vie d'un dossier (`dossier_created`,
  `subject_submitted`, `dossier_status_changed`, `document_signed`,
  `defense_scheduled`, `minutes_recorded`), visibles dans les journaux.
- **Code** : façades `these_*()` plus appelées depuis `classes/` (716 appels
  remplacés par des appels de classe), constantes métier dans les classes de
  domaine (les `THESE_*` de `locallib/` restent des alias), code mort
  supprimé (`these_render_file_links`, `these_render_actions`,
  `these_render_progress`, `these_sign_from_form`, `these_import_columns`,
  chaînes `closedossier` et `ba6notyet`), amorce des pages factorisée
  (`\mod_these\local\page`), classe de base des formulaires
  (`\mod_these\form\base_form`).
- **Classes scindées** : `signatures` → `seals`, `signaturetokens`,
  `signaturefields`, `grid`, `bordereau` ; `doctemplates` →
  `documentcontext` (contexte documentaire découpé par bloc),
  `documentsamples`, `documentrenderer` ; `jury` → `juryform`, `juryaccess`,
  `defenseconflicts`. Contrôleurs des pages communes dans
  `\mod_these\page\`. Plus aucun fichier de plus de 1 000 lignes parmi
  ceux visés ; méthodes de plus de 80 lignes de 23 à 18.
- **Suivi des thèses** : classes de domaine `\mod_thesesynthesis\local\`
  (`links`, `dossiers`, `signatures`, `search`, `navigation`, `scope`),
  `locallib.php` réduit aux façades ; réponses, jurys, étudiants et sujets
  lus par lot (le nombre de requêtes ne croît plus avec les dossiers).
- **Dépendance inversée supprimée** : `mod_these` ne lit plus les tables ni
  la configuration de `mod_thesesynthesis` ; le suivi fournit la portée des
  paramètres partagés, les liens de retour et le droit de vue par des rappels
  de composant (`these_settings_scope`, `these_settings_scope_for_cm`,
  `these_scope_cmids`, `these_scope_urls`, `these_require_view`), documentés
  dans son INSTALL.
- `$plugin->requires` : Moodle 4.1 (plancher testé par la CI).

## mod_these 0.24.0 (2026103001) et mod_thesesynthesis 0.7.3 (2026103001) — corrections de l'analyse qualité du 30 octobre

Mise en œuvre des actions 1 à 3 et 5 à 11 du plan de
`docs/qualite/analyse-qualite-2026-10-30.tex`.

- **Directeur extérieur** : le lien de signature n'est plus envoyé à la
  soumission du sujet par l'étudiant, mais à la validation de l'examinateur
  interne, qui voit l'adresse, le nom, le grade et l'établissement saisis. La
  relance groupée et les rappels automatiques ne redemandent que les documents
  déjà demandés. « Mes signatures » ne propose plus les signatures à lien
  (directeur extérieur, université) sur simple égalité d'adresse : elles se
  signent par le lien reçu. Chaîne `externaldirector_help` revue.
- **Droits et courriels** : `mod/these:managedeve` déclare le risque XSS
  (édition et import du HTML des modèles) ; balises `<tcpdf>` retirées des
  modèles avant rendu ; balises `{{...}}` des courriels substituées en une
  seule passe ; tous les envois reçoivent le dossier. Le titre d'une thèse
  confidentielle reste en clair pour l'université, le jury et les signataires
  extérieurs, qui doivent le connaître.
- **Constats faibles** : noms échappés dans les messages de redirection ;
  l'import CSV n'accepte que des comptes inscrits au cours (chaîne
  `importusernotenrolled`) ; cellules commençant par `=`, `+`, `-` ou `@`
  neutralisées dans les exports ; jeton retiré de l'URL de page ; manuscrit
  limité au PDF ; 2 Mo au plus pour les fichiers d'import ; section des
  éléments de grille contrôlée au transfert des paramètres.
- **Sauvegarde et restauration** : empreinte du modèle (`templatehash`) et
  agent validateur conservés ; sur un autre site, la fiche d'annuaire est
  retrouvée par adresse et la question de suivi détachée ; dossiers ignorés
  journalisés ; règles de décodage renommées `THESESYNTHESIS*`. Tests
  d'aller-retour pour les deux modules.
- **Schéma** (étape 2026103001) : index sur `these_log.userid`,
  `these_signature.userid`, `these_dossier.defensedate`,
  `these_subjecthistory.directorid` et `changedby` ; clé étrangère
  `these_question.theseid` ; `these_juror.email` à 255 caractères. L'étape
  2026102504 ne dépend plus du code courant.
- **Confidentialité** : métadonnées complétées (directeur extérieur,
  commentaires, `eligibleby`, jetons, empreintes, historique du sujet),
  destinations externes déclarées (université, signataires extérieurs, boîtes
  de service), comptes cités par `eligibleby`, `verifiedby`, `validatedby`
  et l'historique du sujet trouvés et dissociés. Conservation des
  procès-verbaux décrite dans INSTALL (comportement inchangé).
- **Tâches** : le récapitulatif hebdomadaire n'est envoyé qu'une fois par
  semaine et par activité ; journal systématique des deux tâches.
- **Suivi des thèses** : étudiants, directeurs et connaissance du sujet
  chargés par lot, le nombre de requêtes ne croît plus avec le nombre de
  dossiers.
- **CI** : annulation des exécutions limitée aux demandes de fusion, job du
  guide sans droit d'écriture, `moodle-cs` épinglé (`^3.7`), délais par job,
  Moodle 5.0 avec PHP 8.3 ajouté à la matrice, couverture Clover en artefact,
  publication refusée si la première section de `CHANGES.md` ne porte pas la
  version.
- **Dépôt et documentation** : fichier `LICENSE` (GPL v3) ; README et INSTALL
  mis à jour (tests, badge PHP, embargo d'un an, rapport déposé, renvoi vers
  CONTRIBUTING) ; 11 captures inutilisées retirées ; formats de date
  localisés (chaîne `strftimemonthyear`). Guide 2.20.

## mod_these 0.23.1 (2026103000) — titre des enseignants internes repris de l'annuaire

- **Plus de titre à saisir pour le directeur ou l'examinateur interne** au
  dépôt du sujet : les champs « Titre du directeur » et « Titre de
  l'examinateur interne » sont retirés du formulaire, le titre (Dr, Pr) étant
  toujours repris de l'annuaire des enseignants à l'enregistrement. Chaînes
  `directortitle_help` et `internalexaminertitle` supprimées. Guide 2.19.

## mod_these 0.23.0 (2026102901) et mod_thesesynthesis 0.7.2 (2026102901) — dépôt simplifié, rapport déposé, validation des études, date redemandée par la DEVE

- **Plus de co-directeur.** Un directeur extérieur à l'établissement est
  suppléé par un **examinateur interne**, choisi par l'étudiant dans la liste
  des enseignants : il est enregistré comme directeur du dossier et fait les
  démarches (validations, rapport, signatures en qualité de membre). Le
  dossier affiche le directeur extérieur et l'examinateur ; l'export remplace
  les colonnes du co-directeur par « Directeur extérieur » ; l'import n'a plus
  de colonne `codirector`. Colonnes `codirectorname` et `codirectorjurorid`
  supprimées (et `codirectorname` de l'historique des sujets).
- **Dépôts réduits au nécessaire** : plus de pièces jointes au sujet, ni
  d'« autres documents » à la soutenance, seulement le manuscrit. Les fichiers
  déjà déposés restent consultables. Un rappel, en tête du dépôt, demande
  d'inclure la page de la liste à jour du corps enseignant, avec le lien.
- **Questionnaire préalable au jury rempli dans le dépôt de la soutenance** :
  ses questions font partie du formulaire, sont enregistrées avec le brouillon,
  comptées dans l'avancement, et les questions obligatoires bloquent la
  soumission. La page du questionnaire reste pour la DEVE.
- **Rapport du directeur déposé** (PDF ou Word), obligatoire pour valider la
  soutenance, avec l'avis favorable : il n'est plus rédigé dans le module. Le
  document « rapport » généré et signé disparaît (modèle, signature,
  prérequis) ; le fichier déposé est joint à l'archive de l'université.
  **Modèle Word du rapport** dans les paramètres du circuit, téléchargeable
  depuis la page de dépôt (`reporttemplate.php`). Colonne `reporttext`
  supprimée.
- **Grille de conformité du directeur non préremplie** par celle de
  l'étudiant.
- **Validation des études** (ancienne page « Validation de l'A6 ») : la DEVE y
  saisit l'obtention du DEFV (date, école) avec l'A6, par étudiant ou par
  import (colonnes `defv`, `ecole defv`). L'étudiant ne renseigne plus son
  DEFV ; l'agrément administratif et la fiche signalétique le reprennent, et
  la validation du dossier par la DEVE l'exige. Champs `defvdate` et
  `defvschool` ajoutés à `these_a6`.
- **Salle attribuée par la DEVE** : l'étudiant ne propose plus de lieu.
- **Nouvelle date demandée par la DEVE** (`daterequest.php`) quand l'horaire
  proposé n'est pas disponible : le dossier n'est pas renvoyé (statut,
  documents et signatures conservés), mais ne peut pas être validé tant que
  l'étudiant n'a pas proposé une autre date (`newdate.php`). Courriels
  personnalisables « Nouvelle date demandée » et « Nouvelle date proposée ».
  Champs `daterequested` et `daterequestcomment` ajoutés à `these_dossier`.
- **Renvoi et changement de sujet révoquent les documents signés** et
  redemandent les signatures (signatures apposées, liens envoyés et demandes
  aux agents). Renvoyé à l'étudiant, par une étape de validation ou par le refus
  d'un agent DEVE, le dossier refait toute sa phase (directeur, DEVE,
  bibliothèque) au lieu de revenir directement à l'étape qui l'a renvoyé ;
  renvoyé au directeur, seules les signatures de l'étudiant (et du directeur
  extérieur sur le dépôt de sujet) sont conservées. Un changement de sujet
  révoque tous les documents signés, soutenance comprise. Les corrections
  gardent le retour direct.
- **Jury : président et directeur figés.** Dans la saisie du jury (dépôt de
  l'étudiant, validation et modification par la DEVE), la première ligne est
  celle du président, la deuxième celle du directeur de thèse (préremplie, le
  directeur extérieur s'il y en a un) ; les suivantes ne proposent que membre
  du jury ou invité. Un jury sans directeur de thèse est refusé.
- **Embargo de diffusion d'un an au plus** (au lieu de 5 ans) : l'étudiant en
  choisit la durée, d'un à douze mois (douze par défaut), reportée au contrat
  de diffusion (variable `{{contract.embargomonths}}`, qui remplace
  `{{contract.embargoyears}}`). Un embargo déjà demandé sans durée vaut un an ;
  une date saisie avec l'ancien formulaire est ramenée à un an après la
  soutenance au plus.
- **Délai minimal entre le dépôt et la soutenance**, en semaines, dans les
  paramètres du circuit (`mindelayweeks`, 4 par défaut, 0 pour aucun délai) :
  une date proposée plus proche est refusée, au dépôt comme à la nouvelle date
  demandée par la DEVE. Un rappel indique que la date et l'heure doivent être
  convenues au préalable avec le jury et la DEVE.
- `mod_thesesynthesis` : recherche sans le co-directeur, sauvegarde du modèle
  de rapport des paramètres partagés.

## mod_these 0.22.0 (2026102900) et mod_thesesynthesis 0.7.1 (2026102900) — liens de retour revus, changement de sujet d'un dossier abandonné, date dans le nom des documents scellés

- **Liens de retour** sur chaque page des deux modules (classe
  `\mod_these\local\backlinks`), sous le titre, avec le nom de la page où ils
  mènent (« Retour : Dossier de thèse »). La page d'origine est mémorisée dans
  la session : tableau de bord ou planning de l'activité, accueil, recherche ou
  planning d'une activité « Suivi des thèses » qui la suit (filtres et critères
  compris). **Venu du suivi des thèses, on y revient** depuis toutes les pages
  de l'activité :
  - un dossier revient à la page d'origine ;
  - une page d'un dossier (validation, documents, signatures…) revient au
    dossier s'il a été ouvert d'abord, sinon (action ouverte directement depuis
    « À traiter » ou le suivi des signatures) à la page d'origine ; le bouton
    « Annuler » de ses formulaires fait de même. Après une action enregistrée
    (validation, renvoi, procès-verbal, scan, modification, abandon ou
    réouverture, transmission des documents, rapport, questionnaire), on revient
    directement au suivi, qui affiche le message ; venu d'ailleurs, au dossier. L'étudiant revient à son
    dossier ; la signature sur place revient au suivi des signatures ;
  - les autres pages de l'activité (création, import, export, paramètres,
    annuaire, A6…) reviennent à la page d'origine ;
  - sans origine valable pour l'activité (lien d'un courriel), à l'accueil de
    l'activité : tableau de bord, ou dossier de l'étudiant ;
  - les pages du suivi reviennent à l'accueil du suivi ; la
    page d'un modèle, d'une question ou d'un membre de l'annuaire revient à la
    liste ; la saisie de l'A6 à la page d'où elle a été ouverte ;
  - « Mes signatures » et la page d'un jury ouverte depuis « Mes jurys »
    reviennent à la dernière page d'origine, à défaut au tableau de bord
    Moodle ; le refus de signer revient à « Mes signatures » ;
  - les pages d'accueil (dossier de l'étudiant, tableau de bord, accueil du
    suivi, listes des activités du cours) reviennent au cours ;
  - corrigés : l'annuaire revenait toujours à la page de l'étudiant, la gestion
    des activités suivies et les pages de l'étudiant (sujet, changement de
    sujet, soutenance, corrections, questionnaire) n'avaient pas de retour,
    l'annuaire du suivi n'avait pas sa barre de navigation, la signature sur
    place n'avait de retour qu'une fois tout signé.
- **Changement de sujet d'un dossier abandonné** : l'étudiant peut changer le
  sujet d'un dossier abandonné ; le nouveau sujet relance le dossier en phase 1
  (directeur, DEVE, bibliothèque), qui ne peut plus être rouvert dans le statut
  atteint lors de son abandon.
- **Documents scellés** : le nom du PDF porte la date du scellement
  (`report-2026-10-29.pdf`), au téléchargement, dans les documents générés,
  dans l'archive transmise à l'université et dans celle des pièces scellées
  pour l'université.
- Guide 2.17.

## mod_these 0.21.0 (2026102806) — signatures de l'université au choix (papier, en ligne, délégataires internes), liste des dossiers bloqués, captures du guide refaites, scénarios Behat, import et export complétés

Les modifications prévues pour 0.20.1, jamais publiée, sont reprises dans cette version.

- Paramètres du circuit, rubrique « Signatures de l'université » :
  - **mode de signature** du président du CCEM et de la présidence de
    l'université : tout sur papier (par défaut, comme depuis 0.20.0 : pièces
    scellées envoyées, scans déposés au retour) ou en ligne (lien de signature
    par courriel). Sur papier, plus aucun lien ne leur est envoyé (ni à la
    validation, ni en relance, ni en action groupée) ;
  - **délégataires internes** de chacun d'eux (`ccemagent`, `ucblagent`),
    choisis parmi les personnels inscrits : s'il y en a, la demande leur part
    à la validation du dossier de soutenance, comme aux agents DEVE pour la
    direction générale ; l'un d'eux signe « par délégation » depuis « Mes
    signatures », avec le compte validateur de la DEVE. Ils priment sur le mode
    choisi et ne peuvent pas refuser de signer. Le suivi des signatures les
    présente sur une ligne à part, avec la relance.
  - Les pièces pour l'université (scellement, téléchargement, dépôt des scans)
    et l'avertissement du procès-verbal ne concernent plus que les signataires
    sur papier.
- Scénarios Behat de l'import (simulation puis import, à plusieurs statuts) et
  de l'export du registre (nouvelles colonnes), `import_export.feature`.
- Guide 2.16 : signatures de l'université, capture des paramètres
  correspondants et de l'import refaites.
- Commande `php mod/these/cli/blocked_dossiers.php [--these=ID] [--csv]` :
  dossiers bloqués par des signatures manquantes (voir 0.20.0), à lancer après
  la mise à jour pour que la DEVE fasse signer ou dépose les scans des dossiers
  en cours.
- Guide 2.15 : captures refaites (formulaire de sujet, signatures, validation),
  nouvelles captures de la page de l'A6, d'une étape bloquée, des pièces pour
  l'université et du refus de signer ; mise en service du blocage décrite.
- Scénarios Behat des nouveaux parcours : étape bloquée pour la bibliothèque,
  refus de signer de l'agent DEVE (validateur affiché, dossier renvoyé),
  procès-verbal en attente des scans de l'université (`signatures.feature`) ;
  co-directeur interne choisi dans l'annuaire, nom de signataire imposé, page
  de l'A6 (`subject_a6.feature`). Le générateur Behat crée les agents DEVE,
  les demandes de signature aux agents, les signatures et les enseignants de
  l'annuaire.
- Import des dossiers : fichiers Excel (`.xlsx`, `.xls`) et OpenDocument
  (`.ods`) acceptés, comme pour l'A6 ; colonne `status` pour reprendre une
  thèse soutenue dont les corrections sont en cours (`corrections`) ou un
  dossier clôturé (`closed`), avec `defensedate` (obligatoire),
  `defenselocation`, `mention` et `corrections` ; un co-directeur dont le nom
  est celui d'un enseignant interne de l'annuaire y est rattaché.
- Export du registre : nouvelles colonnes validation de l'A6, titre du
  directeur, co-directeur interne ou extérieur, signatures manquantes pour
  passer à l'étape suivante, pièces pour l'université (scellées ou à sceller)
  et dernier refus de signer d'un agent DEVE.
- Jeu de données des captures (`docs/guides/captures/seed.php`) : les
  signatures attendues sont apposées avant chaque étape (agent DEVE, président
  du jury, scans de l'université), comme l'exige désormais le circuit.

## mod_these 0.20.0 (2026102803) et mod_thesesynthesis 0.7.0 (2026102800) — titre du directeur repris de l'annuaire, co-directeur interne ou extérieur, nom de signature imposé, signatures centralisées dans le suivi, page de l'A6, signatures préalables aux étapes, pièces pour l'université

- Dépôt du sujet : l'étudiant ne saisit plus le titre (Dr, Pr) d'un directeur
  présent dans l'annuaire des enseignants ; le champ n'apparaît que pour un
  directeur absent de l'annuaire, et le titre de l'annuaire est enregistré dans
  le dossier.
- Co-directeur : « Aucun », « Interne à l'établissement » (choisi parmi les
  enseignants internes de l'annuaire, nom repris de l'annuaire) ou « Extérieur
  à l'établissement » (titre, nom et qualité saisis). Même choix dans la
  modification d'un dossier par la DEVE. Nouveau champ
  `these_dossier.codirectorjurorid` (étape de mise à jour 2026102800).
- Nom du signataire : celui du compte Moodle (ou de l'invitation, pour un
  signataire sans compte), affiché sans pouvoir être modifié. Seule la DEVE le
  saisit : signature sur place, direction générale par délégation (validation
  d'une étape de la DEVE, « Mes signatures » d'un agent).
- Validation de l'A6 sur une page à part (« Validation de l'A6 » dans la barre
  de navigation de la DEVE) : tous les étudiants de l'activité, avec ou sans
  dossier, filtrables (validée ou non, nom), saisie d'un étudiant,
  enregistrement groupé pour les étudiants cochés, lien vers l'import. Le
  dossier, sa modification et la validation du dossier de soutenance ne la
  saisissent plus : ils la rappellent avec le bouton « Saisir l'A6 », qui
  ramène ensuite à la page d'origine. L'action groupée « Enregistrer la
  validation de l'A6 » du tableau de bord est retirée.
- Correction : « voir le PDF » dans « Mes signatures », et l'aperçu d'un
  document sur la page de signature par lien, échouaient (« Call to undefined
  function send_file() ») : la bibliothèque de fichiers de Moodle n'était pas
  chargée hors d'un cours.
- Signatures préalables : un dossier ne passe pas à l'étape suivante tant que
  les documents des étapes précédentes ne sont pas signés. Validation d'étape,
  transmission des documents et procès-verbal affichent « Étape bloquée » avec
  les signatures manquantes (le renvoi reste possible) et, pour la DEVE, les
  liens vers le suivi des signatures et le dépôt d'un scan.
- Pièces pour l'université (présidence de l'université, CCEM) : un document qui
  n'attend plus que l'université est scellé tel quel et téléchargé pour l'envoi
  (« Sceller et télécharger les pièces pour l'université », page des documents
  de soutenance et du procès-verbal) ; au retour, la DEVE dépose les scans
  (« Déposer les scans revenus de l'université », aussi dans « À traiter ») ;
  le procès-verbal attend ces signatures. Nouvelle zone de fichiers
  `universityseal`.
- Signatures par délégation : le compte de l'équipe DEVE qui a validé l'étape
  est enregistré avec la demande aux agents (`these_signature.validatedby`,
  étape de mise à jour 2026102802), gardé à la relance, et affiché dans le
  courriel, « Mes signatures », le suivi des signatures, l'historique et sous la
  signature imprimée (« documents validés par … (DEVE) »).
- Date de la validation de l'équipe DEVE enregistrée avec le compte validateur
  (`these_signature.validatedtime`, étape de mise à jour 2026102803) :
  « validé par … le … » partout où le validateur apparaît, et « documents
  validés par … (DEVE) le … » sous la signature imprimée.
- Refus de signer d'un agent DEVE (« Refuser de signer… » dans « Mes
  signatures », page `refuse.php`) : motif obligatoire, documents cochés
  d'office ; le dossier revient à l'étape de création des documents refusés
  (étudiant pour le sujet, la fiche signalétique, le contrat et les
  conclusions, avec reprise à la validation de la DEVE ; validation de la DEVE
  pour la fiche d'agréments), la première s'il y en a plusieurs. Demandes de la
  même validation retirées ; équipe DEVE et validateur prévenus (nouveau
  courriel personnalisable « Signature refusée par l'agent DEVE »). Nouvelle
  transition « Dossier validé par la DEVE » → « Soutenance validée par le
  directeur ».
- Suivi des signatures : bouton « Scan » à côté de « PDF » pour ouvrir le scan
  d'un document signé à la main (« PDF » reste le document du module).
- Suivi des thèses : dans « À traiter », chaque dossier propose directement
  l'action attendue (validation de l'étape, documents de soutenance,
  procès-verbal), à côté de « Ouvrir ». Signatures centralisées, toutes
  promotions confondues : « Signatures à apposer » (documents qui attendent
  l'utilisateur — agent DEVE signataire, bibliothèque, directeur, juré —, bouton
  « Signer » vers « Mes signatures ») et, pour la DEVE, « Signatures attendues
  d'autres signataires » (bouton « Suivi des signatures » du dossier, pour
  relancer ou faire signer sur place). Une ligne par dossier, avec les
  documents attendus et la date de la première demande.

## mod_these 0.19.0 (2026102708) — direction générale signée par délégation des agents DEVE, relance des agents, agents choisis parmi les inscrits, plus de rôles des services, matière des enseignants, annuaire pour les étudiants

- La direction générale ne signe jamais elle-même : ses documents (fiche
  signalétique, contrat de diffusion, conclusions) sont toujours signés par
  délégation, par les agents DEVE signataires. Ils leur sont demandés avec
  l'agrément administratif, à la validation du dossier de soutenance, dans un
  seul courriel « Documents à signer », et apparaissent dans « Mes
  signatures » avec « (Direction générale, par délégation) » ; la signature
  porte le nom de l'agent suivi de « (par délégation) ». Plus de lien ni
  d'adresse pour la direction générale (paramètre « Direction générale
  (courriel) » retiré ; nom et qualité restent imprimés). Sans agent désigné,
  ses documents se signent sur place ou par scan, toujours par délégation :
  la case « Signature par délégation » disparaît de la signature sur place et
  des scans. Les agents DEVE signataires deviennent un réglage attendu de
  « Réglages à compléter ».
- Relance des agents DEVE : bouton « Relancer » (au lieu de « Envoyer le
  lien ») sur la ligne des agents du suivi des signatures, message « Relance
  envoyée aux agents DEVE. ». La relance, comme la relance automatique et
  l'action groupée « Relancer les signataires », porte sur leurs signatures et
  sur celles de la direction générale.
- Agents DEVE signataires et agents de la bibliothèque choisis dans une liste
  (choix multiple avec recherche) au lieu d'être saisis : membres de la DEVE
  inscrits aux cours des activités de la portée (droit ou rôle de la DEVE)
  pour les premiers ; personnels inscrits (hors étudiants) et détenteurs du
  rôle de la bibliothèque pour les seconds. Un agent déjà désigné reste
  proposé. Le paramètre garde son format (identifiants, un par ligne) : les
  réglages existants, le transfert et la sauvegarde ne changent pas ; un
  identifiant qui est une adresse de courriel désigne désormais bien son
  compte (`\mod_these\local\scopesettings::candidate_users()`).
- Plus de rôles des services ni de rôle « Bibliothèque (thèses) » : la DEVE est
  reconnue à la capacité `mod/these:managedeve` (rôle « Enseignant »), la
  bibliothèque à la liste de ses agents (ou à `mod/these:managelibrary`).
  Section « Rôles des services » retirée des paramètres du circuit ; le rôle
  n'est plus créé à l'installation. Mise à jour 2026102707 : les détenteurs du
  rôle choisi pour la bibliothèque sont ajoutés aux agents de la bibliothèque
  (droits et courriels conservés), puis les réglages `deverole` et
  `libraryrole` sont supprimés ; le rôle existant n'est pas supprimé. Un site
  qui avait choisi pour la DEVE un rôle sans la capacité `managedeve` doit la
  lui accorder.
- Annuaire du jury : matière enseignée (champ `discipline` de `these_juror`,
  mise à jour 2026102708), saisie dans la fiche de l'enseignant, affichée dans
  l'annuaire, importable (colonne CSV facultative `discipline`, la matière
  connue étant gardée sans elle) et déclarée pour la vie privée. Liste du
  corps enseignant en PDF : chaque section sur trois colonnes aussi égales que
  possible (première colonne d'abord), la matière sous chaque nom. Une liste dont le modèle a été
  personnalisé garde sa mise en page : la rétablir depuis les modèles pour en
  profiter (variable `rows` de chaque groupe, lignes de `cells` avec leur
  `member`, et `discipline` de chaque enseignant).
- Annuaire des enseignants en lecture seule (`directory.php`), ouvert à
  quiconque consulte l'activité, étudiants compris : bouton sur la page de
  l'étudiant et lien de la barre de navigation (sauf pour la DEVE, qui tient
  l'annuaire). Enseignants actifs internes et extérieurs : nom, statut,
  matière, établissement, présidence possible ; recherche (nom, matière,
  établissement, sans accents) et filtre « Seulement ceux pouvant présider un
  jury ». Adresse (lien de courriel) des seuls enseignants pouvant présider,
  pour que l'étudiant les contacte ; aucune modification ; lien vers la liste
  en PDF.

## mod_these 0.18.0 (2026102703) — directeur non votant, liste du corps enseignant, aides pour la DEVE

- Validation de l'A6 saisie par la DEVE, plus par l'étudiant (le dépôt de la
  soutenance la rappelle) : à la validation du dossier de soutenance, dans
  « Modifier un dossier », en lot depuis le tableau de bord (action
  « Enregistrer la validation de l'A6 », date et école) ou par import d'un
  fichier Excel, OpenDocument ou CSV (`a6import.php`, colonnes etudiant, date,
  ecole, avec simulation). Elle est liée à l'étudiant, pas au dossier :
  nouvelle table `these_a6` (une ligne par étudiant, commune à toutes les
  activités), enregistrable avant la création du dossier, valable pour tous
  ses dossiers ; reprise par l'agrément administratif et la fiche
  signalétique, inscrite à l'historique de ses dossiers, déclarée pour la vie
  privée (export, suppression). Mise à jour 2026102703 : création de la table,
  reprise des saisies déjà faites dans l'agrément ; à défaut de saisie, la
  déclaration antérieure de l'étudiant (`\mod_these\local\a6`).
- Relance automatique des signatures : la tâche quotidienne redemande les
  signatures en attente depuis plus que le délai de relance de l'activité
  (nouveau lien aux signataires sans compte qui ont une adresse, rappel aux
  agents DEVE) ; le délai repart à zéro à chaque relance.
- Récapitulatif hebdomadaire de la DEVE (tâche du lundi, 7 h 30) : dossiers
  qui l'attendent, signatures en attente depuis plus d'une semaine,
  soutenances des sept prochains jours, conflits de jury ou de salle des
  quinze prochains jours ; courriel personnalisable « Récapitulatif
  hebdomadaire de la DEVE », désactivable dans les paramètres du circuit
  (`weeklydigest`). Rien n'est envoyé sans rien à signaler.
- Calendrier Moodle : un événement de cours par soutenance dont la date est
  arrêtée (étudiant, date, durée, salle, jury ; titre sauf thèse
  confidentielle), déplacé avec la soutenance, supprimé à l'abandon ou à
  l'ajournement (`\mod_these\local\calendar`, synchronisé à chaque
  changement du dossier et chaque jour).
- « Modifier un dossier » allégé : sujet et enregistrements repliés, jury en
  lecture comme à la validation (31 champs visibles ramenés à 8).
- Téléphone : le tableau du jury présenté en lecture défile dans sa colonne
  au lieu d'élargir la page de 300 pixels.

- Jury : le directeur de thèse siège sans voter (rôle « Directeur de thèse
  (non votant) »). Il faut au moins deux membres votants, président compris :
  minimum par défaut de l'activité ramené de 3 à 2, et activités restées à 3
  passées à 2 à la mise à jour. Le directeur n'a pas d'éligibilité à valider
  et ne signe plus le procès-verbal parmi les membres votants.
- Liste du corps enseignant en PDF, à inclure dans les thèses : enseignants
  actifs de l'annuaire dont l'établissement est celui des paramètres du
  circuit, groupés par statut (professeurs d'abord), à jour au jour du
  téléchargement. Nouveau modèle de document « Liste du corps enseignant »,
  modifiable par la DEVE ; téléchargeable depuis l'annuaire du jury et, pour
  l'étudiant, depuis le dépôt de la soutenance (`teachinglist.php`).
- Mise à jour 2026102700 : valeur par défaut de `minjury` à 2.

## mod_these 0.17.0 (2026102609) et mod_thesesynthesis 0.6.0 (2026102609) — signature sur place de l'étudiant et du directeur, vérification d'identité préalable, grille remplie par l'étudiant, ergonomie, simplifications pour la DEVE

- Simplifications pour la DEVE :
  - validation du dossier de soutenance : jury présenté en tableau ; seules
    les cases d'éligibilité à vérifier (membres extérieurs votants) restent,
    au nom du membre ; « Modifier la composition du jury » rouvre la saisie
    complète. Date et lieu proposés repris, salles proposées ;
  - « À traiter » : chaque dossier propose directement l'action attendue
    (validation de l'étape, documents, procès-verbal), à côté d'« Ouvrir » ;
  - actions groupées sur les dossiers cochés du tableau de bord : relancer
    les signataires, générer les documents de soutenance, prévenir les
    membres du jury pas encore prévenus (`bulk.php`, `\mod_these\local\bulk`) ;
  - conflits de salle : une autre soutenance dans la même salle sur un
    créneau qui chevauche est signalée (planning, dossier, modification,
    validation) ;
  - « Réglages à compléter » en tête des paramètres du circuit (signataires,
    contrat type, images des modèles, salles…), rappelé sur le tableau de
    bord de la DEVE tant qu'il manque quelque chose ;
  - agents de la bibliothèque : listés dans les paramètres du circuit
    (identifiants ou adresses), sans rôle à attribuer ; ils ont les droits de
    la bibliothèque et seulement ceux-là (ni boutons ni pages de la DEVE, ni
    gestion de l'activité de suivi, même avec un rôle d'enseignant), ne sont
    pas proposés comme directeurs et reçoivent les courriels de la
    bibliothèque ;
  - moins de texte : explications des pages de la DEVE repliées sous
    « Aide », descriptions des paramètres du circuit derrière l'icône d'aide,
    aides du jury et des validations de la DEVE ramenées à une ligne.

- Dépôt de la soutenance (audit, amélioration 3) : encadré « Avancement du
  dépôt » en tête du formulaire, rubrique par rubrique, avec le nombre de
  champs à compléter (les contrôles de la soumission appliqués aux données
  enregistrées) ; rubriques complètes repliées, rubriques à compléter
  dépliées. La date proposée n'est plus préremplie avec l'heure courante :
  l'étudiant l'active et la choisit.
- Téléphone (amélioration 4) : la frise ne montre que l'étape en cours
  (« Étape 5 sur 11 », acteur attendu) ; la frise complète est repliée sous
  « Voir toutes les étapes ».
- Navigation de la DEVE (amélioration 6) : boutons des pages de travail
  (tableau de bord, planning, création, import, export, Mes signatures) et
  menu « Paramètres » (courriels, annuaire du jury, transfert, paramètres du
  circuit, modèles, grille, questionnaire). Dans une activité suivie, les
  quatre pages qui ne faisaient que renvoyer à l'activité de suivi laissent la
  place à un seul lien vers ses paramètres. Même menu dans l'activité de suivi
  (`mod_thesesynthesis` 0.6.0).
- Jury : les erreurs de composition (président, membres votants, éligibilité)
  et l'avertissement des conflits s'affichent en tête de la rubrique « Jury »
  des formulaires (dépôt, modification, validation par la DEVE) et au-dessus
  du tableau du jury dans le dossier, et non plus sur la ligne du premier
  membre ou en haut de la page.
- Salles de soutenance : nouveau paramètre du circuit (rubrique
  « Soutenances », une salle par ligne), proposé à la saisie du lieu (liste
  de suggestions, un autre lieu reste possible) ; la première salle est
  proposée par défaut à l'étudiant. Le « lieu de soutenance proposé par
  défaut » disparaît des réglages de l'activité ; sa valeur sert encore tant
  qu'aucune salle n'est saisie.

- Grille de conformité remplie par l'étudiant : au dépôt de la soutenance, il
  renseigne le numéro d'avis du comité d'éthique, coche les éléments de la
  grille (ceux qui ne sont pas « selon la thèse » sont obligatoires) et atteste
  qu'elle correspond à son manuscrit. Le directeur la reçoit préremplie
  (« Grille préremplie et attestée par l'étudiant »), la vérifie, la corrige au besoin et
  la signe à sa validation. Un brouillon enregistré conserve la grille.

- Signature sur place ouverte à l'étudiant et au directeur (suivi des
  signatures, « Signatures à recueillir ») pour les documents dont la signature
  a commencé ; la signature est enregistrée sous leur compte.
- Vérification d'identité préalable : la DEVE coche « Je certifie avoir vérifié
  l'identité du signataire », puis la page de signature s'ouvre. La
  vérification est inscrite à l'historique à son nom (« Identité du signataire
  vérifiée par la DEVE »), conservée avec la signature et imprimée sous elle.
- Page de signature : les informations du document (qualité du signataire,
  étudiant, titre, n° DEVE, soutenance, documents à consulter) sont affichées
  au-dessus de la signature.
- Scan signé : le nom du signataire n'est plus demandé. Chaque signataire coché
  porte le nom connu du module (étudiant, directeur, signataires des paramètres,
  président du jury), sinon le libellé de l'emplacement ; une signature par
  délégation de la direction générale porte « Direction générale (par
  délégation) ». Le nom des fichiers reprend les emplacements signés.
- Planification du jury : un membre déjà engagé dans un autre jury sur le même
  créneau (soutenances, ou dates proposées, qui se chevauchent ; toutes
  promotions confondues, dossiers abandonnés exclus) est signalé. La durée
  d'une soutenance est un nouveau paramètre du circuit (rubrique
  « Soutenances », 60 minutes par défaut). Badge
  « Conflit » sous le jury dans le planning (personnel qui voit tous les
  dossiers), avertissement en tête du dossier, de sa modification et de sa
  validation. Un même membre est reconnu à l'enseignant de l'annuaire, à son
  adresse ou, à défaut, à son nom.
- Ergonomie (audit du 26 octobre 2026, `docs/qualite/`) :
  - pages de validation (directeur, DEVE, bibliothèque) : résumé du dossier
    (étudiant, titre, statut, directeur, n° DEVE, soutenance, manuscrit)
    au-dessus de la décision, dossier complet replié en dessous ; pages deux
    fois moins longues ;
  - « Renvoyer le dossier » devient un bouton secondaire, en rouge, distinct
    de « Valider » (commentaire toujours obligatoire) ;
  - accueil et tableau de bord : le nom et la description de l'activité ne
    sont plus affichés deux fois (l'en-tête d'activité de Moodle les montre) ;
  - « Mes signatures » : documents groupés par dossier (étudiant, titre,
    n° DEVE), aucune case cochée d'office.
- Sans changement de schéma.

## mod_these 0.16.0 (2026102603) — signataires des scans, délégation, vérification d'identité

- Scan d'un document signé hors module : la DEVE coche les signataires dont la
  signature figure sur le scan, parmi les signatures encore attendues du
  document choisi. Ils sont inscrits comme ayant signé à la main à la date du
  document : le PDF porte « Signé à la main par … le …, scan joint au dossier
  par la DEVE (Prénom Nom) », le suivi des signatures est mis à jour et le
  document est scellé une fois toutes ses signatures réunies.
- Direction générale : signature par délégation, par le lien, sur place ou par
  scan (case « Signature par délégation de la direction générale ») ; « (par
  délégation) » suit le nom de la personne qui signe, sur le document, dans le
  suivi et à l'historique.
- Signature sur place recueillie par la DEVE (suivi des signatures) : case
  obligatoire certifiant que l'identité du signataire a été vérifiée. Le compte
  DEVE est conservé avec la signature, inscrit à l'historique et imprimé sous la
  signature (« identité vérifiée par la DEVE (Prénom Nom) »).
- Table `these_signature` : champs `method` (online, inperson, scan),
  `delegated` et `verifiedby` (étape `db/upgrade.php` 2026102603), sauvegardés
  et restaurés.

## mod_these 0.15.0 (2026102602) et mod_thesesynthesis 0.5.0 (2026102600) — plus aucun réglage du site, modèles des documents sans valeur propre à un établissement

- Plus aucun réglage du site (page d'administration du module supprimée). Rôles
  DEVE et Bibliothèque, agents DEVE signataires, établissement, université,
  signataires (direction générale, CCEM, présidence de l'université), lien
  HeTOP, lieu du visa, direction des études et contrat type de diffusion sont
  des **paramètres du circuit** : bouton « Paramètres du circuit » de l'activité
  « Suivi des thèses », valables pour toutes les promotions qu'elle suit ; une
  activité « Gestion des thèses » qu'aucune activité de suivi ne suit a les
  siens, sous le même bouton. Nouvelle table `these_setting` ; le contrat type
  est rangé dans la zone `contracttemplate` de l'activité. La DEVE,
  responsable de l'activité, règle tout, rôles des services compris.
- Mise à jour (`db/upgrade.php`, 2026102602) : les anciens réglages du site et
  le contrat type sont recopiés dans chaque activité « Suivi des thèses » et
  « Gestion des thèses », puis supprimés du site.
- Sauvegarde et restauration : les paramètres du circuit et le contrat type
  suivent l'activité qui les porte.

- Modèles d'origine des documents PDF : plus aucun nom d'établissement, de
  personne ou d'adresse écrit en dur (VetAgro Sup, Université Claude Bernard
  Lyon 1, Marcy-l'Étoile, adresse de la DEVE, centre CICV, Vetagrotice), ni
  référence de formulaire (ENS-INI-P308-…). Ces valeurs viennent des réglages
  du circuit (Établissement, nouvelle Université, intitulés de la direction
  générale et de la présidence), de la ville et de l'adresse DEVE de
  l'activité. Ils n'ont plus de valeur par défaut nominative ; sur un site
  déjà installé, les valeurs enregistrées sont reprises.
- Images : le module n'en fournit plus aucune. Les modèles d'origine appellent
  `logo`, `ministere`, `universite`, `bibliotheque` et `abes`, à déposer par la
  DEVE dans *Images des modèles* ; la page indique celles qui manquent, et une
  image absente est omise du document. Les anciennes images correspondent à :
  `vetagrosup` → `logo`, `marianne` → `ministere`, `lyon1` → `universite`,
  `bulyon1` → `bibliotheque`. Un modèle modifié qui appelle encore un ancien
  nom ne l'affiche plus.
- Mention « Signature » retirée là où la signature électronique est apposée
  (dépôt du sujet, grille de conformité, rapport du directeur) ; « Signature
  de l'Auteur » devient « L'Auteur » sur le contrat de diffusion. La feuille de
  jury et le procès-verbal, signés à la main, gardent la leur.
- À la mise à jour : les modèles d'origine changent, donc les signatures déjà
  apposées sur un document **pas encore entièrement signé** qui utilise un
  modèle d'origine sont annulées (contrôle du modèle signé) et doivent être
  données de nouveau. Les documents scellés ne sont pas touchés.
- Guide : images des modèles, captures de l'annuaire du jury (bouton de
  préremplissage), de la page des modèles et des documents PDF refaites.
- Sans changement de schéma.

## mod_these 0.14.0 (2026102600) — annuaire prérempli, compatibilité musl

- Annuaire du jury : bouton « Préremplir avec les enseignants du cours ». Il
  ajoute les enseignants non éditeurs inscrits au cours de l'activité
  (capacité `mod/these:direct`) qui ne sont pas encore dans l'annuaire (même
  adresse, ou mêmes nom et prénom). La DEVE (enseignant éditeur, capacité ou
  rôle DEVE) et la bibliothèque sont exclues. Une page de confirmation liste les
  enseignants ajoutés ; ils sont créés avec le titre Dr, le statut maître de
  conférences et l'établissement par défaut, à vérifier par la DEVE. Les
  enseignants déjà présents ne sont pas modifiés. Disponible aussi depuis
  l'activité « Suivi des thèses ».
- Compatibilité avec les PHP compilés avec musl (Alpine) : suppression de
  `GLOB_BRACE`. Les images des modèles de documents (`doctemplates/images/`)
  sont lues par un appel à `glob()` par extension. Le module s'arrêtait sur
  « Undefined constant "mod_these\local\GLOB_BRACE" » sur ces installations
  (image Docker `erseco/alpine-moodle`). La CI échoue si `GLOB_BRACE`
  réapparaît.
- Sans changement de schéma.

## mod_these 0.13.0 (2026102504) — scans signés, agents DEVE signataires

- Documents générés : le rapport du directeur et la grille de conformité,
  réservés au personnel, n'étaient plus masqués à l'étudiant une fois les
  documents de soutenance générés (zone « Documents générés », consultable par
  lui). Ils n'y sont plus rangés ; l'archive transmise à l'université les
  contient toujours, rendus dans leur état de signature au moment de l'envoi.
  Première étape de `db/upgrade.php` : elle retire de cette zone les
  documents réservés déjà déposés par les générations précédentes.
- Plusieurs agents DEVE signataires : le réglage « Agents DEVE signataires »
  accepte une liste d'identifiants ou d'adresses (virgules, points-virgules ou
  un par ligne). Chaque agent est prévenu et voit les documents en attente dans
  « Mes signatures » ; le premier qui signe appose la signature. Avec un seul
  agent, comportement inchangé. Un agent retiré du réglage ne voit plus les
  documents en attente.
- Scans signés hors module : la DEVE joint au dossier le scan d'un document
  signé à la main par un signataire sans compte (contrat de diffusion, fiche
  d'agréments, fiche signalétique, conclusions, dépôt de sujet). Page
  `scan.php`, zone de fichiers `signedscan`, empreinte SHA-256 de chaque
  fichier inscrite à l'historique. Aucune signature du module n'en est modifiée.
  Sans changement de schéma.
- Planning : le champ « Aller au » garde le zéro initial du jour (« 2026-11-04 ») ;
  il s'affichait vide du 1er au 9 du mois, la valeur « 2026-11-4 » n'étant pas
  une date valide pour le navigateur.
- Style Moodle : quatre fichiers de la version précédente remis au standard
  (la vérification « Style Moodle » échouait sur `main`).

## mod_these 0.12.0, mod_thesesynthesis 0.4.0 (2026102502) — rendu par gabarits Mustache

Passage du rendu HTML à l'architecture Moodle standard (composants `renderable`
et `templatable`, gabarits Mustache, renderer de plugin), en quatre demandes de
fusion. Affichage inchangé, sans changement de schéma. Hors champ : documents
PDF (TCPDF) et formulaires `moodleform`.

- Étape 1, vue du dossier : renderer `mod_these\output\renderer` ; composants
  `status_badge`, `file_links`, `actions`, `detail_section`, `progress`,
  `jury`, `history`, `embargo`, `subject_history`, `signed_documents`,
  `dossier_table` et `dossier` dans `classes/output/`, chacun avec son gabarit
  dans `templates/` (partiels communs `table` et `part`, au balisage de
  `html_writer::table()`). Les fonctions `these_render_*()` et les méthodes de
  `mod_these\local\rendering` gardent leur signature et rendent ces composants.
  Les décisions d'accès (sujet d'une thèse confidentielle, motifs masqués,
  documents et zones de fichiers visibles) restent dans `export_for_template()` :
  le gabarit ne reçoit jamais le sujet masqué.
- Étape 2, planning des soutenances : composants `planning` (soutenances de la
  période, un tableau par jour), `planning_nav` (vue par semaine ou par mois,
  période précédente, courante et suivante, accès à une date), `planning_print`
  (planning imprimable) et `planning_upcoming` (semaines à venir) ;
  `these_render_planning()` et la page du planning (activité et suivi des
  thèses) les rendent. Le titre d'une thèse confidentielle reste masqué par
  `these_defense_row()` avant d'entrer dans le contexte.
- Étape 3, `mod_thesesynthesis` : renderer `mod_thesesynthesis\output\renderer` ;
  composants `navlinks`, `message`, `dossier_table` (dossiers à traiter et
  suivis), `jury_table` (mes jurys), `dossier_filters`, `search_form` et
  `search_results`, avec les partiels `select` (balisage de
  `html_writer::select()`) et `search_field`. Les pages du tableau de bord et de
  la recherche les rendent ; `thesesynthesis_render_navlinks()` et
  `thesesynthesis_render_search_results()` gardent leur signature. Le titre, les
  mots-clés, le résumé et les réponses d'une thèse confidentielle n'entrent dans
  le contexte que pour qui connaît le sujet. Nouveau fragment `pdetails` (bloc
  dépliable) dans le partiel `mod_these/part`.
- Étape 4, pages restantes : barre de navigation (`navlinks`) ; tableau de bord
  (`status_counts`, `dossier_filter`) ; suivi des signatures
  (`external_signers`) ; modèles de documents (`doctemplate_list`,
  `doctemplate_variables`) ; questionnaire (`question_list`) ; annuaire du jury
  (`juror_list`, `single_button_block`) ; mes signatures (`saved_signature`) ;
  promotions suivies de `mod_thesesynthesis` (`links_form`). Composants
  génériques pour les autres pages : `message`, `link`, `fragment`,
  `bullet_list`, `table`. Les partiels `select` et `message` passent de
  `mod_thesesynthesis` à `mod_these`, qui les partage ; nouveaux fragments
  `pcode` et `pcheckbox`, cible des liens. `html_writer` ne sert plus qu'à la
  construction des formulaires `moodleform`.
- Les noms de personnes (étudiant, directeur, auteur d'une entrée d'historique)
  sont désormais échappés à l'affichage, comme le reste du texte.
- Tests : un test par composant (contexte exporté, rendu du gabarit), dont un
  contrôle sur le contexte entier sérialisé en JSON pour une thèse
  confidentielle.

## mod_these 0.11.3, mod_thesesynthesis 0.3.3 (2026102501) — première version publiée

- Publication automatique : sur `main`, une fois la CI verte, la version de
  `mod_these` (`release` de `version.php`) qui n'a pas encore d'étiquette est
  étiquetée `vX.Y.Z` et publiée sur GitHub, notes tirées de ce fichier et guide
  PDF joint.
- CI : paquet `lmodern` installé pour le guide ; JIT de PHP désactivé (son
  avertissement avec pcov bloquait l'installation de Moodle 4.5) ; test du
  formulaire du jury compatible PHP 8.0 (Moodle 4.1).

## mod_these 0.11.2, mod_thesesynthesis 0.3.2 (2026102500) — non publiée

- Base : les étapes de `db/upgrade.php` (développement) sont supprimées, le
  module n'ayant jamais été installé ; numéros de version recalés sur la date
  (2026102500).

- Planning : le rôle d'un membre du jury suit son nom après un tiret (« Dr DURAND
  Anne – Directeur de thèse (membre du jury) ») au lieu de parenthèses imbriquées.
- Recherche des thèses : texte d'introduction mis à jour (thèses confidentielles
  trouvables, sujet masqué).
- Machine à états explicite : `these_status_transitions()` déclare toutes les
  transitions de statut autorisées, et `these_set_status()` refuse les autres
  (test de cohérence avec les étapes et les renvois).
- CI : couverture des tests mesurée (pcov) sur la configuration Moodle 4.5 ;
  mesure locale : environ 41 % des lignes des fonctions et classes, hors pages.
- Guide : captures du planning (semaine, mois, PDF), d'une thèse confidentielle
  (dossier, recherche), de la demande d'embargo et d'un document scellé.

- Thèse confidentielle **trouvable** : dans « Suivi des thèses », un enseignant
  la trouve comme les autres thèses enregistrées (étudiant, directeur, jury,
  année, promotion), jamais par son sujet ou ses réponses ; elle figure aussi au
  planning des soutenances. Pour qui ne doit pas connaître le sujet, titre,
  titre anglais, mots-clés et résumé sont tous remplacés par « Thèse
  confidentielle » (dossier, recherche, export).
- Correction : les résultats de recherche de « Suivi des thèses » affichaient
  les mots-clés et le résumé d'une thèse confidentielle dont le titre était
  masqué. Le tableau des résultats passe par
  `thesesynthesis_render_search_results()`, testé.

## mod_these 0.11.1 (2026103104)

- Thèse confidentielle : la **bibliothèque** connaît désormais le sujet, comme
  la DEVE, le directeur et le jury (rôle de service, `mod/these:managelibrary`
  ou boîte de service) : titre, documents, recherche, planning, export et
  courriels. Le sujet reste masqué aux détenteurs de `mod/these:viewall` sans
  rôle de service, aux autres enseignants et aux autres étudiants.
- L'attestation de conformité imprime de nouveau le titre.
- Tests d'accès mis à jour : la bibliothèque parmi les profils autorisés, un
  détenteur de `mod/these:viewall` comme profil refusé qui voit le dossier.

## mod_these 0.11.0 (2026103103), mod_thesesynthesis 0.3.1 (2026102903)

### Nouveautés

- **Thèse confidentielle** : le sujet (titre, titre anglais, résumé, mots-clés)
  n'est connu que de l'étudiant, de la DEVE, du directeur et du jury. Pour les
  autres (bibliothèque, autres enseignants, `mod/these:viewall`), il est
  remplacé par « Thèse confidentielle » dans le dossier, les listes, le
  planning, la recherche, l'export et les courriels ; les fichiers et documents
  qui portent le titre leur sont masqués, sauf le manuscrit et l'attestation de
  conformité de la bibliothèque. La case existait mais ne masquait rien.
- **Demande d'embargo de diffusion de 5 ans** au dépôt de la soutenance, motivée ;
  la fin de l'embargo est calculée depuis la date de soutenance et reportée au
  contrat de diffusion, au dossier et à l'export. Elle remplace la date
  d'embargo libre ; une date déjà saisie vaut jusqu'au prochain enregistrement.

### Corrections

- Thèse confidentielle : le rapport du directeur restait téléchargeable par la
  bibliothèque et les détenteurs de `mod/these:viewall` (règle de zone vérifiée
  avant celle de la confidentialité). Relevé par les nouveaux tests d'accès.

### Tests

- `confidentiality_access_test` : pour chaque profil (étudiant, DEVE, directeur,
  membre du jury par adresse ou par l'annuaire ; bibliothèque, `viewall`, autre
  directeur, autre étudiant, ancien directeur, ancien membre du jury, utilisateur
  sans rôle), marqueurs dans chaque donnée qui révèle le sujet, vérifiés absents
  ou présents dans les droits, les fichiers de chaque zone, les documents
  signés, la page du dossier, les listes, la recherche, l'export du registre,
  le planning (page, tableur, PDF) et les courriels (comptes et boîtes de
  service). Recherche et liste du suivi multi-promotions.
- L'export du registre passe par `these_register_row()`, testable.

## mod_these 0.10.0 (2026103102), mod_thesesynthesis 0.3.0 (2026102902)

### Nouveautés

- **Planning des soutenances** (`planning.php`, dans chaque activité et dans
  « Suivi des thèses » pour toutes les promotions suivies) : soutenances de la
  semaine ou du mois, jour par jour, avec date proposée ou arrêtée, jury et lieu ;
  navigation d'une période à l'autre, accès à une date, semaines à venir qui ont
  des soutenances ; planning imprimable en PDF (paysage) et téléchargeable en
  tableur. Toutes les soutenances pour la DEVE et la bibliothèque, les siennes
  pour un directeur.
- Nouveau modèle de document « Planning des soutenances », modifiable par la
  DEVE comme les autres ; les modèles acceptent l'orientation paysage
  (`orientation="L"` dans la directive `@page`).

## mod_these 0.9.1 (2026103101), mod_thesesynthesis 0.2.1 (2026102901)

### Sécurité et intégrité

- Documents signés **scellés** : une fois toutes les signatures apposées, le PDF
  est conservé tel quel et son empreinte SHA-256 inscrite à l'historique. Une
  modification ultérieure d'un modèle, d'une image ou du contrat type ne change
  plus un document signé.
- Tant qu'un document attend des signatures, modifier son modèle invalide celles
  déjà apposées (auparavant, une modification de modèle n'annulait rien).
- Le contrat de diffusion n'est pas scellé sans contrat type lisible, et la DEVE
  en est avertie sur le dossier.
- Opérations sur un dossier atomiques : verrou, transaction, refus si le dossier
  a changé de statut entre-temps (double envoi, validations simultanées).
- Liens à jeton : seule l'empreinte est conservée (conversion des jetons
  existants à la mise à jour) ; lien de signature valable 60 jours ; accès du
  jury jusqu'à 60 jours après la soutenance, révoqué à la clôture ou à l'abandon.
- Un membre du jury ayant un compte consulte les documents depuis « Suivi des
  thèses » sans jeton.
- Les modèles de documents ne peuvent plus faire lire à TCPDF un fichier du
  serveur ou une adresse réseau (images limitées à celles du module).

### Corrections

- Page d'accès du jury : contexte défini avant le titre (avertissement Moodle sur
  un lien invalide).
- PHPDoc complétée (le contrôle échouait sans bloquer la CI).

### Code et processus

- `locallib.php` découpé en quinze fichiers par domaine (`mod/these/locallib/`).
- CI : Moodle 4.1 LTS (PHP 8.0, MariaDB) et 4.5 LTS (PHP 8.2, PostgreSQL),
  PHPDoc bloquant, tests Behat, guide PDF produit par la CI au lieu d'être
  versionné.
- `CONTRIBUTING.md`, modèle de demande de fusion, Dependabot pour les actions.

## mod_these 0.9.0 (2026103100), mod_thesesynthesis 0.2.0 (2026102900)

Première version complète, fusionnée par la demande #1 :

- circuit en deux phases (sujet, soutenance) avec renvois motivés, relances,
  historique, courriels personnalisables, import CSV, export du registre ;
- documents officiels reconstitués et signés dans le module, modèles modifiables
  par la DEVE, rôle Bibliothèque, agent DEVE signataire, signature enregistrée ;
- rapport du directeur rédigé dans le module, grille de conformité, conclusions,
  questionnaire préalable au jury, annuaire et éligibilité du jury ;
- numéro DEVE après le dépôt de la thèse, décisions du jury, circuit des
  corrections, ajournement, changement de sujet ;
- activité « Suivi des thèses » : suivi multi-promotions, paramètres partagés,
  recherche des thèses ;
- transfert des paramètres entre activités et par fichier ;
- confidentialité, sauvegarde et restauration.
