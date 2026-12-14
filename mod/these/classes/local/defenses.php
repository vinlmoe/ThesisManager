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

use context_module;
use stdClass;

/**
 * Dossier de soutenance (phase 2) : dépôt par l'étudiant, bordereau, rapport du directeur.
 *
 * Les fonctions these_*() correspondantes de locallib/ sont des façades de ces méthodes.
 *
 * @package   mod_these
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class defenses {
    /**
     * Indique si le dossier de soutenance peut être déposé ou modifié par l'étudiant.
     *
     * @param stdClass $dossier
     * @return bool
     */
    public static function defense_editable(stdClass $dossier) {
        return in_array((int) $dossier->status, [THESE_STATUS_ACTIVE, THESE_STATUS_DATE_PROPOSED,
            THESE_STATUS_DATE_CONFIRMED, THESE_STATUS_DEFENSE_RETURNED], true);
    }

    /**
     * Indique si le dossier de soutenance peut être soumis : la date est arrêtée et la salle réservée
     * par la DEVE, ou le dossier, déjà déposé, a été renvoyé à l'étudiant. Tant que la date n'est pas
     * arrêtée, le dépôt ne peut être que préparé (brouillon).
     *
     * @param stdClass $dossier
     * @return bool
     */
    public static function defense_submittable(stdClass $dossier) {
        return in_array((int) $dossier->status, [THESE_STATUS_DATE_CONFIRMED, THESE_STATUS_DEFENSE_RETURNED], true);
    }

    /**
     * Date limite du dépôt du dossier de soutenance : le délai minimal des paramètres du circuit (en
     * semaines) avant la date de soutenance arrêtée.
     *
     * @param stdClass $dossier
     * @param \context $context Contexte de l'activité.
     * @return int 0 sans date arrêtée ou sans délai.
     */
    public static function deposit_deadline(stdClass $dossier, \context $context) {
        $weeks = max(0, (int) scopesettings::for_context($context)['mindelayweeks']);
        if (empty($dossier->defensedate) || !$weeks) {
            return 0;
        }
        return (int) $dossier->defensedate - $weeks * WEEKSECS;
    }

    /**
     * Indique si le rapport du directeur peut être déposé : tant que le directeur n'a pas validé la
     * soutenance.
     *
     * @param stdClass $dossier
     * @return bool
     */
    public static function report_editable(stdClass $dossier) {
        return (int) $dossier->status === THESE_STATUS_DEFENSE_SUBMITTED;
    }

    /**
     * Enregistre l'avis du directeur sur son rapport (sans changer le statut du dossier) ; le rapport
     * lui-même est un fichier (zone directorreport), enregistré dans la même opération.
     *
     * @param stdClass $dossier
     * @param int $userid
     * @param bool $favorable
     * @param array $drafts Brouillons des gestionnaires de fichiers du formulaire (zone => draftitemid),
     *                      enregistrés dans l'opération (voir files::save_drafts()).
     * @return stdClass Le dossier à jour.
     */
    public static function save_report(stdClass $dossier, $userid, $favorable, array $drafts = []) {
        return dossiers::dossier_operation($dossier, function () use ($dossier, $userid, $favorable, $drafts) {
            files::save_drafts($dossier, $drafts);
            return dossiers::set_status($dossier, $dossier->status, $userid, 'reportsaved', '', [
                'reportfavorable' => $favorable ? 1 : 0,
            ]);
        });
    }

    /**
     * Données de l'étudiant soumises avec le dépôt de soutenance (voir these_bordereau_fields()),
     * fusionnées avec celles déjà enregistrées.
     *
     * @param stdClass $data
     * @param array $existing
     * @return array
     */
    public static function extract_bordereau(stdClass $data, array $existing) {
        $bordereau = $existing;
        foreach (bordereau::bordereau_fields() as $field) {
            if ($field === 'keywords') {
                if (property_exists($data, 'bkeyword')) {
                    $bordereau['keywords'] = array_values(array_filter(array_map('trim', (array) $data->bkeyword), 'strlen'));
                }
            } else if (property_exists($data, 'b' . $field)) {
                $value = $data->{'b' . $field};
                $bordereau[$field] = is_string($value) ? trim($value) : $value;
            }
        }
        // L'embargo dure désormais la durée demandée après la soutenance (voir these_embargo_until()) :
        // une date saisie avec l'ancien formulaire ne vaut plus dès que l'étudiant enregistre le nouveau.
        if (property_exists($data, 'bembargo') && !property_exists($data, 'bembargountil')) {
            $bordereau['embargountil'] = 0;
        }
        if (empty($bordereau['embargo'])) {
            unset($bordereau['embargoreason'], $bordereau['embargomonths']);
        }
        return $bordereau;
    }

    /**
     * Enregistre le dossier de soutenance : jury, données du bordereau, de la fiche signalétique et du
     * contrat de diffusion, conclusions, et, si demandé, le soumet signé (bordereau et contrat de
     * diffusion). Le manuscrit (brouillon du formulaire) est enregistré dans la même opération.
     *
     * La date de soutenance et la salle sont arrêtées avant le dépôt (voir defensedate) : le formulaire
     * de dépôt n'en transmet pas, et les pages n'ouvrent la soumission qu'une fois la date arrêtée
     * (voir defense_submittable()). Une date transmise ici (proposeddate : imports et outils) est
     * enregistrée comme proposition, que la DEVE arrête à sa validation du dossier.
     *
     * @param stdClass $these
     * @param stdClass $cm
     * @param stdClass $dossier Dossier actif ou renvoyé en phase 2.
     * @param stdClass $data Les champs de jury (voir
     *                       these_extract_submitted_jury()) et, facultativement, titleen,
     *                       proposeddate, conclusions et les champs du bordereau (préfixés « b »).
     * @param bool $submit
     * @param int $userid
     * @param stdClass|null $signature Signature de l'étudiant (voir these_signature_from_form()).
     * @param array $drafts Brouillons des gestionnaires de fichiers du formulaire (zone => draftitemid),
     *                      enregistrés dans l'opération (voir files::save_drafts()).
     * @return stdClass Le dossier à jour.
     */
    public static function save_defense(
        stdClass $these,
        stdClass $cm,
        stdClass $dossier,
        stdClass $data,
        $submit,
        $userid,
        ?stdClass $signature = null,
        array $drafts = []
    ) {
        $operation = function () use ($these, $cm, $dossier, $data, $submit, $userid, $signature, $drafts) {
            files::save_drafts($dossier, $drafts);
            $context = context_module::instance($cm->id);
            jury::save_jury($dossier->id, juryform::extract_submitted_jury($data));

            $fields = [
                'titleen' => (string) dossiers::submitted_value($data, $dossier, 'titleen'),
                'conclusions' => (string) dossiers::submitted_value($data, $dossier, 'conclusions'),
                'bordereau' => json_encode(
                    self::extract_bordereau($data, bordereau::get_bordereau($dossier)),
                    JSON_UNESCAPED_UNICODE
                ),
            ];
            // Grille de conformité remplie par l'étudiant ; le directeur la vérifie et la signe ensuite.
            if (property_exists($data, 'ethicsnumber')) {
                $grid = [];
                foreach (grid::get_grid_items(doctemplates::settings_scope($these)) as $items) {
                    foreach (array_keys($items) as $item) {
                        $grid[$item] = (int) !empty($data->{'grid_' . $item});
                    }
                }
                $fields['conformitygrid'] = json_encode($grid);
                $fields['ethicsnumber'] = trim((string) $data->ethicsnumber);
            }
            // Date transmise avec le dépôt (hors formulaire) : tant que la DEVE ne l'a pas arrêtée, la date
            // retenue suit cette proposition, y compris après un renvoi. La date arrêtée avant le dépôt, ou
            // gardée après un renvoi par une étape postérieure à la validation de la DEVE, reste en place.
            if (!empty($data->proposeddate)) {
                $fields['proposeddate'] = (int) $data->proposeddate;
                $arrested = !empty($dossier->defensedate) && (
                    (int) $dossier->status === THESE_STATUS_DATE_CONFIRMED
                    || ((int) $dossier->status === THESE_STATUS_DEFENSE_RETURNED
                        && (int) ($dossier->returnstatus ?? 0) >= THESE_STATUS_DEFENSE_VALIDATED)
                );
                if (!$arrested) {
                    $fields['defensedate'] = (int) $data->proposeddate;
                }
            }

            if (!$submit) {
                $dossier = dossiers::set_status($dossier, $dossier->status, $userid, 'defensesaved', '', $fields);
                signatures::refresh_signatures($context, $dossier);
                return $dossier;
            }

            // Le dossier déposé porte une date : une autre date demandée auparavant par la DEVE (avant un
            // renvoi, par exemple) n'est plus attendue.
            $fields['daterequested'] = 0;
            $fields['daterequestcomment'] = '';
            $previous = clone $dossier;
            foreach ($fields as $field => $value) {
                $dossier->$field = $value;
            }
            $invalidated = signatures::refresh_signatures($context, $dossier);
            $target = dossiers::resubmission_target($previous, $invalidated);
            $resubmitted = (int) $previous->status === THESE_STATUS_DEFENSE_RETURNED;
            $dossier = dossiers::set_status(
                $previous,
                $target,
                $userid,
                $resubmitted ? 'defenseresubmitted' : 'defensesubmitted',
                '',
                array_merge($fields, dossiers::cleared_return_fields())
            );
            if ($signature !== null) {
                foreach (['bordereau', 'contract'] as $doctype) {
                    signatures::sign_document($context, $dossier, $doctype, 'student', $userid, $signature->name, $signature->png);
                }
            }
            notifications::notify_actor($these, $cm, $dossier);
            return $dossier;
        };
        return dossiers::dossier_operation($dossier, $operation);
    }
}
