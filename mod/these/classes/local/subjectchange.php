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

namespace mod_these\local;

use mod_these\output;
use coding_exception;
use context;
use context_module;
use core_text;
use stdClass;

/**
 * Changement de sujet de thèse.
 *
 * Les fonctions these_*() correspondantes de locallib.php sont des façades de ces méthodes.
 *
 * @package   mod_these
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class subjectchange {
    /**
     * Indique si l'étudiant peut changer de sujet : dossier actif (sujet enregistré, soutenance pas
     * encore déposée, y compris après un ajournement) ou abandonné, que le nouveau sujet relance.
     *
     * @param stdClass $dossier
     * @return bool
     */
    public static function subject_changeable(stdClass $dossier) {
        return in_array((int) $dossier->status, [THESE_STATUS_ACTIVE, THESE_STATUS_CANCELLED], true);
    }

    /**
     * Sujet que remplace le sujet en cours de validation : le dernier sujet archivé d'un dossier dont le
     * nouveau sujet n'est pas encore enregistré par la bibliothèque. Null pour un premier dépôt, ou une
     * fois le nouveau sujet enregistré.
     *
     * @param stdClass $dossier
     * @return stdClass|null Entrée de these_subjecthistory.
     */
    public static function replaced_subject(stdClass $dossier) {
        $pending = [THESE_STATUS_SUBJECT_SUBMITTED, THESE_STATUS_SUBJECT_RETURNED, THESE_STATUS_SUBJECT_APPROVED,
            THESE_STATUS_SUBJECT_REGISTERED];
        if (!in_array((int) $dossier->status, $pending, true)) {
            return null;
        }
        $history = self::get_subject_history($dossier->id);
        return $history ? reset($history) : null;
    }

    /**
     * Parmi des dossiers, ceux dont le sujet en cours de validation remplace un sujet déjà enregistré
     * (voir replaced_subject()), en une requête pour toute une liste.
     *
     * @param stdClass[] $dossiers
     * @return array dossierid => true
     */
    public static function changing_dossiers(array $dossiers) {
        global $DB;

        $pending = [THESE_STATUS_SUBJECT_SUBMITTED, THESE_STATUS_SUBJECT_RETURNED, THESE_STATUS_SUBJECT_APPROVED,
            THESE_STATUS_SUBJECT_REGISTERED];
        $ids = [];
        foreach ($dossiers as $dossier) {
            if (in_array((int) $dossier->status, $pending, true)) {
                $ids[] = (int) $dossier->id;
            }
        }
        if (!$ids) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal($ids, SQL_PARAMS_NAMED);
        $found = $DB->get_fieldset_select('these_subjecthistory', 'DISTINCT dossierid', "dossierid $insql", $params);
        return array_fill_keys(array_map('intval', $found), true);
    }

    /**
     * Avertissement affiché à qui valide ou enregistre le sujet (directeur, DEVE, bibliothèque) quand il
     * s'agit d'un changement de sujet et non d'un premier dépôt : le sujet enregistré auparavant est à
     * remplacer par le nouveau. L'ancien titre d'une thèse confidentielle n'est cité qu'à qui le connaît.
     *
     * @param context $context
     * @param stdClass $dossier
     * @return string HTML, vide pour un premier dépôt.
     */
    public static function render_change_notice(context $context, stdClass $dossier) {
        global $PAGE, $USER;

        $entry = self::replaced_subject($dossier);
        if (!$entry) {
            return '';
        }
        $known = rights::user_knows_archived_subject($entry, $dossier, $context, $USER->id);
        $a = (object) [
            'oldtitle' => $known ? format_string($entry->title, true, ['escape' => false])
                : get_string('confidentialtitle', 'mod_these'),
            'date' => userdate($entry->timecreated, get_string('strftimedate', 'langconfig')),
        ];
        return $PAGE->get_renderer('mod_these')->render(new output\message([
            output\parts::strong(get_string('subjectchangenoticetitle', 'mod_these')),
            output\parts::br(),
            output\parts::text(get_string('subjectchangenotice', 'mod_these', $a)),
        ], 'alert alert-warning'));
    }

    /**
     * Sujets précédents d'un dossier, du plus récent au plus ancien.
     *
     * @param int $dossierid
     * @return stdClass[]
     */
    public static function get_subject_history($dossierid) {
        global $DB;
        return $DB->get_records('these_subjecthistory', ['dossierid' => $dossierid], 'timecreated DESC, id DESC');
    }

    /**
     * Change le sujet d'un dossier actif ou abandonné. L'ancien sujet est archivé (historique et PDF du dépôt de
     * sujet signé, zone subjectarchive) ; l'ancien directeur, la DEVE et la bibliothèque sont
     * prévenus ; le nouveau sujet, signé par l'étudiant, repasse toute la phase 1 : directeur
     * (éventuellement nouveau), DEVE, bibliothèque. Un dossier abandonné est ainsi relancé : il ne
     * pourra plus être rouvert dans le statut atteint lors de son abandon.
     *
     * @param stdClass $these
     * @param stdClass $cm
     * @param stdClass $dossier
     * @param stdClass $data Nouveau sujet (champs du formulaire de sujet).
     * @param int $userid
     * @param string $reason Motif du changement : il n'est plus demandé à l'étudiant (vide), mais reste
     *                       enregistré s'il est fourni.
     * @param stdClass|null $signature Signature de l'étudiant (voir these_signature_from_form()).
     * @return stdClass Le dossier à jour.
     */
    public static function change_subject(
        stdClass $these,
        stdClass $cm,
        stdClass $dossier,
        stdClass $data,
        $userid,
        $reason,
        ?stdClass $signature = null
    ) {
        return dossiers::dossier_operation($dossier, function () use ($these, $cm, $dossier, $data, $userid, $reason, $signature) {
            global $DB;

            if (!self::subject_changeable($dossier)) {
                throw new coding_exception('Changement de sujet impossible au statut ' . $dossier->status);
            }
            $context = context_module::instance($cm->id);
            // Ancien directeur dont le compte a été supprimé : ni nom à archiver, ni personne à prévenir.
            $olddirector = $dossier->directorid
                ? ($DB->get_record('user', ['id' => $dossier->directorid, 'deleted' => 0]) ?: null) : null;
            self::archive_subject($these, $context, $dossier, $olddirector, $userid, $reason);

            // Tous les documents signés (sujet, et soutenance d'un dossier abandonné relancé) sont
            // révoqués : leurs signatures sont redemandées au fil du nouveau circuit.
            signatures::revoke_signatures($context, $dossier, $userid);

            $oldtitle = (string) $dossier->title;
            $fields = subjects::subject_fields($data, $dossier);
            // Dossier abandonné relancé par le nouveau sujet : le statut atteint lors de l'abandon ne vaut plus.
            $fields['cancelledfromstatus'] = 0;
            $dossier = dossiers::set_status(
                $dossier,
                THESE_STATUS_SUBJECT_SUBMITTED,
                $userid,
                'subjectchanged',
                trim((string) $reason) === ''
                    ? get_string('subjectchangelognoreason', 'mod_these', $oldtitle)
                    : get_string(
                        'subjectchangelog',
                        'mod_these',
                        (object) ['old' => $oldtitle, 'reason' => trim((string) $reason)]
                    ),
                array_merge($fields, dossiers::cleared_return_fields())
            );
            if ($signature !== null) {
                signatures::sign_document($context, $dossier, 'subject', 'student', $userid, $signature->name, $signature->png);
            }
            // Un directeur extérieur n'est invité à signer qu'à la validation du nouveau sujet par le directeur.

            self::notify_subject_changed($these, $cm, $context, $dossier, $olddirector, $oldtitle, $reason);
            // Le (nouveau) directeur est attendu pour valider le nouveau sujet.
            notifications::notify_actor($these, $cm, $dossier);
            return $dossier;
        });
    }

    /**
     * Trace de l'ancien sujet : historique et PDF du dépôt de sujet signé (zone subjectarchive).
     *
     * @param stdClass $these
     * @param context $context
     * @param stdClass $dossier Dossier avant changement.
     * @param stdClass|null $olddirector
     * @param int $userid
     * @param string $reason
     * @return void
     */
    private static function archive_subject(
        stdClass $these,
        context $context,
        stdClass $dossier,
        ?stdClass $olddirector,
        $userid,
        $reason
    ) {
        global $DB;

        $now = time();
        $history = (object) [
            'dossierid' => $dossier->id,
            'title' => (string) $dossier->title,
            'titleen' => (string) $dossier->titleen,
            'summary' => (string) $dossier->summary,
            'keywords' => (string) $dossier->keywords,
            'studyyear' => (string) ($dossier->studyyear ?? ''),
            'confidential' => (int) ($dossier->confidential ?? 0),
            'directorid' => (int) $dossier->directorid,
            'directorname' => !empty($dossier->externaldirector) ? (string) $dossier->extdirectorname
                : ($olddirector ? fullname($olddirector) : ''),
            'libraryref' => (string) $dossier->libraryref,
            'reason' => trim((string) $reason),
            'changedby' => (int) $userid,
            'timecreated' => $now,
        ];
        $history->id = $DB->insert_record('these_subjecthistory', $history);
        try {
            get_file_storage()->create_file_from_string([
                'contextid' => $context->id,
                'component' => 'mod_these',
                'filearea' => 'subjectarchive',
                'itemid' => $dossier->id,
                'filepath' => '/',
                'filename' => 'sujet-' . userdate($now, '%Y-%m-%d') . '-' . $history->id . '.pdf',
            ], documentrenderer::signed_document_pdf($these, $context, $dossier, 'subject'));
        } catch (\Throwable $e) {
            debugging('Archivage du dépôt de sujet impossible : ' . $e->getMessage(), DEBUG_DEVELOPER);
        }
    }

    /**
     * Avertit l'ancien directeur, la DEVE et la bibliothèque du changement de sujet.
     *
     * @param stdClass $these
     * @param stdClass $cm
     * @param context $context
     * @param stdClass $dossier Dossier à jour.
     * @param stdClass|null $olddirector
     * @param string $oldtitle
     * @param string $reason
     * @return void
     */
    private static function notify_subject_changed(
        stdClass $these,
        stdClass $cm,
        context $context,
        stdClass $dossier,
        ?stdClass $olddirector,
        $oldtitle,
        $reason
    ) {
        $recipients = [];
        if ($olddirector) {
            $recipients[core_text::strtolower($olddirector->email)] = $olddirector;
        }
        foreach (['deve', 'library'] as $service) {
            foreach (notifications::get_service_recipients($these, $context, $service) as $recipient) {
                $recipients[core_text::strtolower((string) $recipient->email)] = $recipient;
            }
        }
        $vars = notifications::email_base_vars($these, $cm, $dossier);
        $vars['oldtitle'] = format_string($oldtitle);
        $vars['reason'] = trim((string) $reason);
        notifications::send_email($these, 'subjectchanged', array_values($recipients), $vars, '', '', $dossier);
    }

    /**
     * Sujets précédents d'un dossier, pour l'affichage : date, titre, directeur, motif et PDF archivé.
     *
     * @param context $context
     * @param stdClass $dossier
     * @return string HTML ('' sans changement de sujet)
     */
    public static function render_subject_history(context $context, stdClass $dossier) {
        global $PAGE;

        return $PAGE->get_renderer('mod_these')->render(new output\subject_history($context, $dossier));
    }
}
