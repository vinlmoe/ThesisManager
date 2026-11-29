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

namespace mod_these\form;

use mod_these\local\signatures;
use mod_these\local\signaturefields;

/**
 * Signature, en une seule fois, des documents qui attendent un signataire invité (président du
 * jury, direction générale, CCEM, présidence de l'université, directeur extérieur), depuis le lien
 * reçu par courriel ou sur place auprès de la DEVE (sign.php). Un signataire connecté avec le
 * compte de l'adresse invitée peut reprendre sa signature enregistrée.
 *
 * La direction générale est toujours signée par délégation (voir sign.php). Les documents à signer
 * sont présentés au-dessus du formulaire (sign.php) ; sur place, la DEVE a d'abord certifié avoir
 * vérifié l'identité du signataire (identity_form).
 *
 * @package   mod_these
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class sign_form extends base_form {
    /**
     * Defines the form fields.
     */
    public function definition() {
        $mform = $this->_form;

        // Empreinte des documents présentés (voir signatures::presented_documents_hash()) : à l'envoi,
        // la signature est refusée si un document a changé depuis l'affichage.
        $hidden = ['token' => PARAM_ALPHANUM, 'id' => PARAM_INT, 'dossierid' => PARAM_INT, 'slot' => PARAM_ALPHA,
            'documentshash' => PARAM_ALPHANUM];
        foreach ($hidden as $name => $type) {
            $mform->addElement('hidden', $name);
            $mform->setType($name, $type);
        }
        signaturefields::add_signature_fields(
            $mform,
            $this->_customdata['signername'],
            get_string('signexternalintro', 'mod_these'),
            !empty($this->_customdata['allowsaved']),
            !empty($this->_customdata['editablename'])
        );
        $this->add_action_buttons(false, get_string('signdocuments', 'mod_these'));
    }

    /**
     * Signature tracée, nom et certification obligatoires.
     *
     * @param array $data
     * @param array $files
     * @return array
     */
    public function validation($data, $files) {
        return array_merge(parent::validation($data, $files), signaturefields::signature_errors(
            $data,
            !empty($this->_customdata['allowsaved'])
        ));
    }
}
