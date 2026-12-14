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

use moodle_url;
use stdClass;

/**
 * Proposition de la date de soutenance, étape préalable au dépôt du dossier de soutenance : l'étudiant
 * propose à la DEVE la date convenue avec son jury (au moins le préavis des paramètres du circuit
 * avant cette date) ; la DEVE l'arrête et réserve la salle (étape de validation « devedate », voir
 * workflow::review_steps()), ou la refuse, et l'étudiant en propose une autre. La confirmation ne vaut
 * que pour la salle : le dossier de soutenance complet reste à déposer avant la date limite (voir
 * defenses::deposit_deadline()).
 *
 * @package   mod_these
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class defensedate {
    /**
     * Indique si l'étudiant peut proposer une date de soutenance : dossier actif (sujet enregistré,
     * soutenance ajournée ou date refusée), ou date déjà arrêtée qu'il veut changer avant son dépôt.
     *
     * @param stdClass $dossier
     * @return bool
     */
    public static function proposable(stdClass $dossier) {
        return in_array((int) $dossier->status, [THESE_STATUS_ACTIVE, THESE_STATUS_DATE_CONFIRMED], true);
    }

    /**
     * Indique si la DEVE a refusé la dernière date proposée : le dossier, redevenu actif, porte son motif.
     *
     * @param stdClass $dossier
     * @return bool
     */
    public static function refused(stdClass $dossier) {
        return (int) $dossier->status === THESE_STATUS_ACTIVE && !empty($dossier->returntime)
            && trim((string) $dossier->returncomment) !== '';
    }

    /**
     * Enregistre la date proposée par l'étudiant et la soumet à la DEVE, qui en est prévenue.
     *
     * @param stdClass $these
     * @param stdClass $cm
     * @param stdClass $dossier Dossier actif, ou dont la date est arrêtée.
     * @param int $userid Étudiant.
     * @param int $date Date et heure proposées.
     * @param bool $visio Soutenance en visioconférence, avec l'accord du jury.
     * @return stdClass Le dossier à jour.
     */
    public static function propose(stdClass $these, stdClass $cm, stdClass $dossier, $userid, $date, $visio = false) {
        $date = (int) $date;
        return dossiers::dossier_operation($dossier, function () use ($these, $cm, $dossier, $userid, $date, $visio) {
            if (!self::proposable($dossier)) {
                throw new \coding_exception('Date de soutenance non proposable dans le statut ' . $dossier->status);
            }
            $bordereau = bordereau::get_bordereau($dossier);
            $bordereau['visio'] = $visio ? 1 : 0;
            // La date retenue et la salle sont celles que la DEVE arrêtera : une date déjà arrêtée tombe.
            $dossier = dossiers::set_status(
                $dossier,
                THESE_STATUS_DATE_PROPOSED,
                $userid,
                'defensedateproposed',
                userdate($date, get_string('strftimedaydatetime', 'langconfig')),
                array_merge([
                    'proposeddate' => $date,
                    'defensedate' => 0,
                    'defenselocation' => '',
                    'bordereau' => json_encode($bordereau, JSON_UNESCAPED_UNICODE),
                ], dossiers::cleared_return_fields())
            );
            notifications::notify_actor($these, $cm, $dossier);
            return $dossier;
        });
    }

    /**
     * Page où l'étudiant propose sa date de soutenance.
     *
     * @param stdClass $cm
     * @return moodle_url
     */
    public static function url(stdClass $cm) {
        return new moodle_url('/mod/these/dateproposal.php', ['id' => $cm->id]);
    }
}
