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

use mod_these\local\scopesettings;

/**
 * Paramètres du circuit d'une portée (voir \mod_these\local\scopesettings) :
 * agents DEVE signataires et de la bibliothèque, établissement, université, signataires des documents
 * et contrat type.
 *
 * customdata : fileoptions, agents (deveagent, libraryagent, ccemagent et ucblagent : identifiant => nom
 * des comptes proposés, voir \mod_these\local\scopesettings::candidate_users()).
 *
 * @package   mod_these
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class scopesettings_form extends base_form {
    /**
     * Defines the form fields.
     */
    public function definition() {
        $mform = $this->_form;

        $this->add_hidden_ids();

        $mform->addElement('header', 'agentheader', get_string('settingsdeveagent', 'mod_these'));
        $mform->setExpanded('agentheader');
        $this->add_agents_field('deveagent');

        $mform->addElement('header', 'libraryagentheader', get_string('settingslibraryagent', 'mod_these'));
        $mform->setExpanded('libraryagentheader');
        $this->add_agents_field('libraryagent');

        // Signatures de l'université : tout sur papier ou lien en ligne, et délégataires internes.
        $mform->addElement('header', 'universityheader', get_string('settingsuniversitysigning', 'mod_these'));
        $mform->setExpanded('universityheader');
        $mform->addElement('select', 'universitypaper', get_string('settingsuniversitypaper', 'mod_these'), [
            1 => get_string('settingsuniversitypaperyes', 'mod_these'),
            0 => get_string('settingsuniversitypaperno', 'mod_these'),
        ]);
        $mform->setType('universitypaper', PARAM_INT);
        $mform->addHelpButton('universitypaper', 'settingsuniversitypaper', 'mod_these');
        $this->add_agents_field('ccemagent');
        $this->add_agents_field('ucblagent');

        $mform->addElement('header', 'defenseheader', get_string('settingsdefenses', 'mod_these'));
        $mform->setExpanded('defenseheader');
        $mform->addElement('text', 'defenseduration', get_string('settingsdefenseduration', 'mod_these'), ['size' => 5]);
        $mform->setType('defenseduration', PARAM_INT);
        $mform->addRule('defenseduration', null, 'required', null, 'client');
        $mform->addRule('defenseduration', null, 'numeric', null, 'client');
        $mform->addHelpButton('defenseduration', 'settingsdefenseduration', 'mod_these');
        $mform->addElement('text', 'mindelayweeks', get_string('settingsmindelayweeks', 'mod_these'), ['size' => 5]);
        $mform->setType('mindelayweeks', PARAM_INT);
        $mform->addRule('mindelayweeks', null, 'required', null, 'client');
        $mform->addRule('mindelayweeks', null, 'numeric', null, 'client');
        $mform->addHelpButton('mindelayweeks', 'settingsmindelayweeks', 'mod_these');
        $mform->addElement('text', 'datenoticeweeks', get_string('settingsdatenoticeweeks', 'mod_these'), ['size' => 5]);
        $mform->setType('datenoticeweeks', PARAM_INT);
        $mform->addRule('datenoticeweeks', null, 'required', null, 'client');
        $mform->addRule('datenoticeweeks', null, 'numeric', null, 'client');
        $mform->addHelpButton('datenoticeweeks', 'settingsdatenoticeweeks', 'mod_these');
        $mform->addElement(
            'textarea',
            'defenserooms',
            get_string('settingsdefenserooms', 'mod_these'),
            ['rows' => 5, 'cols' => 60]
        );
        $mform->setType('defenserooms', PARAM_TEXT);
        $mform->addHelpButton('defenserooms', 'settingsdefenserooms', 'mod_these');

        $mform->addElement('header', 'conformityheader', get_string('settingsconformity', 'mod_these'));
        $mform->addElement(
            'advcheckbox',
            'conformityattestation',
            get_string('settingsconformityattestation', 'mod_these'),
            get_string('settingsconformityattestationlabel', 'mod_these')
        );
        $mform->addHelpButton('conformityattestation', 'settingsconformityattestation', 'mod_these');

        $mform->addElement('header', 'digestheader', get_string('settingsdigest', 'mod_these'));
        $mform->addElement(
            'advcheckbox',
            'weeklydigest',
            get_string('settingsweeklydigest', 'mod_these'),
            get_string('settingsweeklydigestlabel', 'mod_these')
        );
        $mform->addHelpButton('weeklydigest', 'settingsweeklydigest', 'mod_these');

        $mform->addElement('header', 'documentsheader', get_string('settingsdocuments', 'mod_these'));
        $mform->setExpanded('documentsheader');
        foreach (array_keys(scopesettings::text_defaults()) as $name) {
            $mform->addElement('text', $name, get_string('settings' . $name, 'mod_these'), ['size' => 60]);
            $mform->setType($name, in_array($name, scopesettings::EMAILS, true) ? PARAM_EMAIL : PARAM_TEXT);
            if (get_string_manager()->string_exists('settings' . $name . '_help', 'mod_these')) {
                $mform->addHelpButton($name, 'settings' . $name, 'mod_these');
            }
        }
        $mform->addElement(
            'filemanager',
            'contracttemplate',
            get_string('settingscontracttemplate', 'mod_these'),
            null,
            $this->_customdata['fileoptions']
        );
        $mform->addHelpButton('contracttemplate', 'settingscontracttemplate', 'mod_these');
        $mform->addElement(
            'filemanager',
            'reporttemplate',
            get_string('settingsreporttemplate', 'mod_these'),
            null,
            scopesettings::REPORT_TEMPLATE_OPTIONS
        );
        $mform->addHelpButton('reporttemplate', 'settingsreporttemplate', 'mod_these');

        $this->add_action_buttons(false, get_string('savechanges'));
    }

    /**
     * Choix multiple, avec recherche, des agents parmi les comptes proposés (customdata agents).
     *
     * @param string $name 'deveagent', 'libraryagent', 'ccemagent' ou 'ucblagent'.
     * @return void
     */
    protected function add_agents_field($name) {
        $mform = $this->_form;
        $mform->addElement(
            'autocomplete',
            $name,
            get_string('settings' . $name, 'mod_these'),
            $this->_customdata['agents'][$name] ?? [],
            [
                'multiple' => true,
                'noselectionstring' => get_string('settingsagentsnone', 'mod_these'),
                'placeholder' => get_string('search'),
            ]
        );
        $mform->setType($name, PARAM_USERNAME);
        $mform->addHelpButton($name, 'settings' . $name, 'mod_these');
    }

    /**
     * Durée d'une soutenance : au moins une minute ; délai minimal avant la soutenance : positif ou nul.
     *
     * @param array $data
     * @param array $files
     * @return array
     */
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        if ((int) ($data['defenseduration'] ?? 0) < 1) {
            $errors['defenseduration'] = get_string('settingsdefensedurationinvalid', 'mod_these');
        }
        foreach (['mindelayweeks', 'datenoticeweeks'] as $field) {
            if ((int) ($data[$field] ?? 0) < 0) {
                $errors[$field] = get_string('settingsmindelayweeksinvalid', 'mod_these');
            }
        }
        return $errors;
    }
}
