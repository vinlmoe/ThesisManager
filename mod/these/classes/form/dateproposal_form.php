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

/**
 * Proposition de la date de soutenance par l'étudiant, avant le dépôt de son dossier de soutenance
 * (voir \mod_these\local\defensedate) : date et heure convenues avec le jury, au moins le préavis des
 * paramètres du circuit après aujourd'hui, et recours éventuel à la visioconférence, avec l'accord du
 * jury.
 *
 * customdata : noticeweeks, earliestdate, depositweeks.
 *
 * @package   mod_these
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class dateproposal_form extends base_form {
    /**
     * Defines the form fields.
     */
    public function definition() {
        $mform = $this->_form;

        $this->add_hidden_ids();

        $help = get_string('dateproposalhelp', 'mod_these', (object) [
            'notice' => (int) ($this->_customdata['noticeweeks'] ?? 0),
            'deposit' => (int) ($this->_customdata['depositweeks'] ?? 0),
        ]);
        $mform->addElement('static', 'datehelp', '', \html_writer::div($help, 'alert alert-info mb-0'));
        // Pas de date préremplie (l'heure courante serait refusée) : l'étudiant l'active et la choisit.
        $mform->addElement(
            'date_time_selector',
            'proposeddate',
            get_string('dateproposaldate', 'mod_these'),
            ['optional' => true]
        );
        $mform->addElement('advcheckbox', 'dateagreed', '', get_string('dateproposalagreed', 'mod_these'));
        $mform->addElement('advcheckbox', 'visio', '', get_string('dateproposalvisio', 'mod_these'));
        $mform->addElement('advcheckbox', 'visioagreed', '', get_string('dateproposalvisioagreed', 'mod_these'));
        $mform->hideIf('visioagreed', 'visio', 'notchecked');

        $this->add_action_buttons(true, get_string('dateproposalsubmit', 'mod_these'));
    }

    /**
     * Date à venir, respectant le préavis ; accord du jury sur la date, et sur la visioconférence si
     * elle est demandée.
     *
     * @param array $data
     * @param array $files
     * @return array
     */
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        $date = (int) ($data['proposeddate'] ?? 0);
        if (!$date) {
            $errors['proposeddate'] = get_string('proposeddaterequired', 'mod_these');
        } else if ($date <= time()) {
            $errors['proposeddate'] = get_string('datemustbefuture', 'mod_these');
        } else if (!empty($this->_customdata['earliestdate']) && $date < $this->_customdata['earliestdate']) {
            $errors['proposeddate'] = get_string('dateproposaltoosoon', 'mod_these', (object) [
                'weeks' => (int) ($this->_customdata['noticeweeks'] ?? 0),
                'date' => userdate((int) $this->_customdata['earliestdate'], get_string('strftimedate', 'langconfig')),
            ]);
        }
        if (empty($data['dateagreed'])) {
            $errors['dateagreed'] = get_string('dateproposalagreedrequired', 'mod_these');
        }
        if (!empty($data['visio']) && empty($data['visioagreed'])) {
            $errors['visioagreed'] = get_string('dateproposalvisioagreedrequired', 'mod_these');
        }
        return $errors;
    }
}
