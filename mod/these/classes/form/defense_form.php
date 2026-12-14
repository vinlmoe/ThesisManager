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

use mod_these\local\files;
use mod_these\local\jury;
use mod_these\local\signatures;
use mod_these\local\bordereau;
use mod_these\local\signaturefields;
use mod_these\local\documentrenderer;
use mod_these\local\juryform;

/**
 * Dépôt des documents de soutenance : manuscrit (seul document déposé), composition du jury, puis
 * les données des documents de l'établissement qui reviennent à l'étudiant : identité et cursus
 * (fiche signalétique), bordereau de thèse (ABES), conclusions et contrat de diffusion électronique.
 * La soumission signe le bordereau et le contrat. Le dépôt peut être préparé en plusieurs fois ;
 * tout n'est exigé qu'à la soumission.
 *
 * La date de soutenance et la salle sont arrêtées avant le dépôt (voir \mod_these\local\defensedate) :
 * elles sont rappelées, avec la date limite du dépôt, et la soumission n'est possible qu'une fois la
 * date arrêtée. Le cursus (DEFV, A6) est déclaré par l'étudiant tant que la DEVE ne l'a pas saisi sur
 * la page de validation des études (voir \mod_these\local\a6). La grille de conformité est remplie
 * par le directeur de thèse, à sa validation.
 *
 * customdata : dateinfo (HTML), submittable (date arrêtée ou dossier renvoyé), deadlinepassed (date
 * limite du dépôt dépassée, message), studiesrecorded (cursus saisi par la DEVE), defvlabel, a6label,
 * jurycount, minjury, studentid, teachinglisturl, these, context, submitlabel, signername, questions.
 *
 * @package   mod_these
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class defense_form extends base_form {
    /**
     * Defines the form fields.
     */
    public function definition() {
        $mform = $this->_form;

        $this->add_hidden_ids(true);

        $mform->addElement('header', 'documentsheader', get_string('defensedocuments', 'mod_these'));
        $mform->setExpanded('documentsheader');
        // Rappel avant le dépôt : la liste à jour du corps enseignant est une page du manuscrit
        // (« Présence de la liste à jour du corps enseignant » de la grille de conformité).
        $reminder = get_string('teachinglistreminder', 'mod_these');
        if (!empty($this->_customdata['teachinglisturl'])) {
            $reminder .= ' ' . \html_writer::link($this->_customdata['teachinglisturl'], get_string('teachinglist', 'mod_these'));
        }
        $mform->addElement('static', 'teachinglist', '', \html_writer::div($reminder, 'alert alert-warning mb-0'));
        $mform->addElement(
            'filemanager',
            'manuscript',
            get_string('manuscript', 'mod_these'),
            null,
            files::filemanager_options('manuscript')
        );
        $mform->addHelpButton('manuscript', 'manuscript', 'mod_these');

        // Date de soutenance et salle : arrêtées par la DEVE avant le dépôt, rappelées ici avec la date
        // limite du dépôt.
        $mform->addElement('header', 'dateheader', get_string('defensedateheader', 'mod_these'));
        $mform->setExpanded('dateheader');
        $mform->addElement('static', 'dateinfo', '', \html_writer::div(
            (string) ($this->_customdata['dateinfo'] ?? ''),
            'alert alert-info mb-0'
        ));

        juryform::add_jury_fields($this, $mform, $this->_customdata['jurycount'] ?? 0);

        // Identité et coordonnées : communes au bordereau ABES, à la fiche signalétique et au
        // contrat de diffusion.
        $mform->addElement('header', 'identityheader', get_string('identity', 'mod_these'));
        $mform->setExpanded('identityheader');
        $mform->addElement('static', 'identityhelp', '', get_string('identityhelp', 'mod_these'));
        foreach (['birthname', 'firstnames', 'usagename', 'publicationname'] as $field) {
            $mform->addElement('text', 'b' . $field, get_string('b' . $field, 'mod_these'), ['size' => 48]);
            $mform->setType('b' . $field, PARAM_TEXT);
        }
        $mform->addElement('date_selector', 'bbirthdate', get_string('bbirthdate', 'mod_these'), [
            'startyear' => 1950, 'stopyear' => (int) date('Y'),
        ]);
        $fields = ['birthplace', 'birthdept', 'nationality', 'street', 'postcode', 'city', 'country', 'phone', 'personalemail'];
        foreach ($fields as $field) {
            $mform->addElement('text', 'b' . $field, get_string('b' . $field, 'mod_these'), ['size' => 48]);
            $mform->setType('b' . $field, $field === 'personalemail' ? PARAM_RAW_TRIMMED : PARAM_TEXT);
        }
        $mform->addHelpButton('bpersonalemail', 'bpersonalemail', 'mod_these');
        $mform->addElement('advcheckbox', 'bemailconsent', '', get_string('bemailconsent', 'mod_these'));

        // Cursus (fiche signalétique) : déclaré par l'étudiant ; une fois saisi par la DEVE (voir
        // \mod_these\local\a6), il est seulement rappelé.
        $mform->addElement('header', 'cursusheader', get_string('cursus', 'mod_these'));
        if (!empty($this->_customdata['studiesrecorded'])) {
            $mform->addElement(
                'static',
                'defvstatus',
                get_string('bdefvdate', 'mod_these'),
                s($this->_customdata['defvlabel'] ?? get_string('a6bydeve', 'mod_these'))
            );
            $mform->addElement(
                'static',
                'a6status',
                get_string('ba6date', 'mod_these'),
                s($this->_customdata['a6label'] ?? get_string('a6bydeve', 'mod_these'))
            );
        } else {
            $mform->addElement('static', 'cursushelp', '', get_string('cursushelp', 'mod_these'));
            $years = ['optional' => true, 'startyear' => (int) date('Y') - 15, 'stopyear' => (int) date('Y') + 1];
            $mform->addElement('date_selector', 'bdefvdate', get_string('bdefvdatequestion', 'mod_these'), $years);
            $mform->addElement('select', 'bdefvschool', get_string('bdefvschool', 'mod_these'), bordereau::school_options());
            $mform->addElement('date_selector', 'ba6date', get_string('ba6datequestion', 'mod_these'), $years);
            $mform->addElement('select', 'ba6school', get_string('ba6school', 'mod_these'), bordereau::school_options());
            $mform->addElement('advcheckbox', 'ba6notyet', '', get_string('ba6notyet', 'mod_these'));
            $mform->hideIf('ba6date', 'ba6notyet', 'checked');
            $mform->hideIf('ba6school', 'ba6notyet', 'checked');
        }

        // Bordereau de thèse (ABES).
        $mform->addElement('header', 'bordereauheader', get_string('docbordereau', 'mod_these'));
        $mform->addElement('textarea', 'titleen', get_string('subjecttitleen', 'mod_these'), ['rows' => 2, 'cols' => 80]);
        $mform->setType('titleen', PARAM_TEXT);
        // Le nombre de volumes n'est pas demandé : une thèse tient toujours en un volume.
        foreach (['nbpages', 'nbrefs'] as $field) {
            $mform->addElement('text', 'b' . $field, get_string('b' . $field, 'mod_these'), ['size' => 6]);
            $mform->setType('b' . $field, PARAM_INT);
        }
        foreach (['summaryfr', 'summaryen'] as $field) {
            $mform->addElement('textarea', 'b' . $field, get_string('b' . $field, 'mod_these'), ['rows' => 8, 'cols' => 80]);
            $mform->setType('b' . $field, PARAM_TEXT);
            $mform->addHelpButton('b' . $field, 'bsummary', 'mod_these');
        }
        $keywords = [];
        for ($i = 0; $i < bordereau::BORDEREAU_KEYWORDS; $i++) {
            $keywords[] = $mform->createElement('text', "bkeyword[$i]", '', ['size' => 22]);
        }
        $mform->addGroup($keywords, 'bkeywordgroup', get_string('bkeywords', 'mod_these'), ' ', false);
        for ($i = 0; $i < bordereau::BORDEREAU_KEYWORDS; $i++) {
            $mform->setType("bkeyword[$i]", PARAM_TEXT);
        }
        $mform->addHelpButton('bkeywordgroup', 'bkeywords', 'mod_these');

        // Conclusions, signées ensuite par le directeur, le président du jury et les autorités.
        $mform->addElement('header', 'conclusionsheader', get_string('docconclusions', 'mod_these'));
        $mform->addElement('textarea', 'conclusions', get_string('conclusionstext', 'mod_these'), [
            'rows' => 14,
            'cols' => 80,
            'maxlength' => documentrenderer::CONCLUSIONS_MAX,
        ]);
        $mform->setType('conclusions', PARAM_TEXT);
        $mform->addHelpButton('conclusions', 'conclusionstext', 'mod_these');

        // Contrat de diffusion électronique.
        $mform->addElement('header', 'contractheader', get_string('doccontract', 'mod_these'));
        $mform->addElement('static', 'contracthelp', '', get_string('contracthelp', 'mod_these'));
        $mform->addElement('date_selector', 'bconfidentialuntil', get_string('bconfidentialuntil', 'mod_these'), [
            'optional' => true, 'startyear' => (int) date('Y'), 'stopyear' => (int) date('Y') + 30,
        ]);
        $mform->addHelpButton('bconfidentialuntil', 'bconfidentialuntil', 'mod_these');
        // Embargo : diffusion différée d'au plus bordereau::EMBARGO_MAX_MONTHS mois après la soutenance,
        // sur demande motivée.
        $mform->addElement('advcheckbox', 'bembargo', '', get_string('bembargo', 'mod_these', bordereau::EMBARGO_MAX_MONTHS));
        $mform->addHelpButton('bembargo', 'embargo', 'mod_these');
        $months = [];
        for ($n = 1; $n <= bordereau::EMBARGO_MAX_MONTHS; $n++) {
            $months[$n] = get_string('embargomonthsoption', 'mod_these', $n);
        }
        $mform->addElement('select', 'bembargomonths', get_string('bembargomonths', 'mod_these'), $months);
        $mform->setType('bembargomonths', PARAM_INT);
        $mform->setDefault('bembargomonths', bordereau::EMBARGO_MAX_MONTHS);
        $mform->hideIf('bembargomonths', 'bembargo', 'notchecked');
        $mform->addElement('textarea', 'bembargoreason', get_string('bembargoreason', 'mod_these'), ['rows' => 3, 'cols' => 80]);
        $mform->setType('bembargoreason', PARAM_TEXT);
        $mform->hideIf('bembargoreason', 'bembargo', 'notchecked');
        $mform->addElement('select', 'bdiffusion', get_string('bdiffusion', 'mod_these'), [
            '' => get_string('choosedots'),
            'internet' => get_string('diffusioninternet', 'mod_these'),
            'restricted' => get_string('diffusionrestricted', 'mod_these'),
        ]);
        $mform->addHelpButton('bdiffusion', 'bdiffusion', 'mod_these');
        // Confidentialité, embargo et diffusion : convenus avec le directeur de thèse.
        $mform->addElement('advcheckbox', 'contractagreed', '', get_string('contractagreed', 'mod_these'));

        // Questionnaire préalable au jury, rempli avec le dépôt : ses questions obligatoires conditionnent la soumission.
        $questions = $this->_customdata['questions'] ?? [];
        if ($questions) {
            $mform->addElement('header', 'questionnaireheader', get_string('questionnaire', 'mod_these'));
            $mform->setExpanded('questionnaireheader');
            $mform->addElement('static', 'questionnairehelp', '', get_string('questionnaire_desc', 'mod_these'));
            questionnaire_form::add_question_fields($mform, $questions);
        }

        signaturefields::add_signature_fields(
            $mform,
            $this->_customdata['signername'],
            get_string('signdefenseintro', 'mod_these')
        );

        $buttons = [];
        $buttons[] = $mform->createElement('submit', 'submitdefense', get_string($this->_customdata['submitlabel'], 'mod_these'));
        $buttons[] = $mform->createElement('submit', 'savedraft', get_string('savedraft', 'mod_these'));
        $buttons[] = $mform->createElement('cancel');
        $mform->addGroup($buttons, 'buttonar', '', [' '], false);
        $mform->closeHeaderBefore('buttonar');
    }

    /**
     * À la soumission : date de soutenance arrêtée et dépôt dans les délais, manuscrit déposé, jury
     * valide, cursus et données des documents renseignés, questionnaire préalable au jury rempli.
     *
     * @param array $data
     * @param array $files
     * @return array
     */
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        if (empty($data['submitdefense'])) {
            return $errors;
        }
        if (files::count_draft_files($data['manuscript']) < 1) {
            $errors['manuscript'] = get_string('manuscriptrequired', 'mod_these');
        }
        // Date de soutenance arrêtée et salle réservée par la DEVE avant le dépôt, lui-même attendu
        // avant la date limite (un dossier renvoyé garde sa date).
        if (empty($this->_customdata['submittable'])) {
            $errors['dateinfo'] = get_string('defenseneedsdate', 'mod_these');
        } else if (!empty($this->_customdata['deadlinepassed'])) {
            $errors['dateinfo'] = (string) $this->_customdata['deadlinepassed'];
        }
        // Cursus déclaré par l'étudiant, tant que la DEVE ne l'a pas saisi.
        if (empty($this->_customdata['studiesrecorded'])) {
            if (empty($data['bdefvdate'])) {
                $errors['bdefvdate'] = get_string('bdefvdaterequired', 'mod_these');
            }
            if (empty($data['ba6notyet']) && empty($data['ba6date'])) {
                $errors['ba6date'] = get_string('a6required', 'mod_these');
            }
        }
        if (empty($data['contractagreed'])) {
            $errors['contractagreed'] = get_string('contractagreedrequired', 'mod_these');
        }
        $juryerror = jury::validate_jury(
            juryform::extract_submitted_jury($data),
            $this->_customdata['minjury'],
            (int) ($this->_customdata['studentid'] ?? 0)
        );
        if ($juryerror !== null) {
            $errors['juryhelp'] = get_string('juryproblem', 'mod_these', $juryerror);
        }
        $required = ['bbirthname', 'bfirstnames', 'bnationality', 'bstreet', 'bpostcode', 'bcity', 'bcountry', 'bpersonalemail',
            'bnbpages', 'bnbrefs', 'bsummaryfr', 'titleen', 'conclusions', 'bdiffusion'];
        foreach ($required as $field) {
            $value = trim((string) ($data[$field] ?? ''));
            $isnumber = in_array($field, ['bnbpages', 'bnbrefs'], true);
            if ($value === '' || ($isnumber && (int) $value <= 0)) {
                $errors[$field] = get_string('required');
            }
        }
        if (!isset($errors['conclusions'])) {
            $conclusionserror = documentrenderer::conclusions_error(
                $this->_customdata['these'],
                $this->_customdata['context'] ?? null,
                (string) $data['conclusions']
            );
            if ($conclusionserror !== null) {
                $errors['conclusions'] = $conclusionserror;
            }
        }
        if (!empty($data['bembargo']) && trim((string) ($data['bembargoreason'] ?? '')) === '') {
            $errors['bembargoreason'] = get_string('bembargoreasonrequired', 'mod_these');
        }
        if (!isset($errors['bpersonalemail']) && !validate_email($data['bpersonalemail'])) {
            $errors['bpersonalemail'] = get_string('invalidemail');
        }
        foreach (['bsummaryfr', 'bsummaryen'] as $field) {
            if (\core_text::strlen((string) ($data[$field] ?? '')) > bordereau::BORDEREAU_SUMMARY_MAX) {
                $errors[$field] = get_string('summarytoolong', 'mod_these', bordereau::BORDEREAU_SUMMARY_MAX);
            }
        }
        if (!array_filter(array_map('trim', (array) ($data['bkeyword'] ?? [])), 'strlen')) {
            $errors['bkeywordgroup'] = get_string('required');
        }
        $errors = array_merge($errors, questionnaire_form::question_errors($this->_customdata['questions'] ?? [], $data));
        return array_merge($errors, signaturefields::signature_errors($data));
    }

    /**
     * Rappel affiché avant la date proposée : date et heure convenues avec le jury et la DEVE, délai
     * minimal après le dépôt.
     *
     * @param array $customdata mindelayweeks.
     * @return string
     */
    public static function date_help(array $customdata) {
        $weeks = (int) ($customdata['mindelayweeks'] ?? 0);
        if ($weeks > 0) {
            return get_string('proposeddatehelp', 'mod_these', $weeks);
        }
        return get_string('proposeddatehelpnodelay', 'mod_these');
    }

    /**
     * Message d'une date proposée trop proche du dépôt.
     *
     * @param array $customdata mindelayweeks, earliestdate.
     * @return string
     */
    public static function too_soon_error(array $customdata) {
        return get_string('proposeddatetoosoon', 'mod_these', (object) [
            'weeks' => (int) ($customdata['mindelayweeks'] ?? 0),
            'date' => userdate((int) $customdata['earliestdate'], get_string('strftimedate', 'langconfig')),
        ]);
    }

    /**
     * Avancement du dépôt, rubrique par rubrique : les contrôles de la soumission (voir validation())
     * appliqués aux données enregistrées. La signature et l'attestation sur la diffusion, données au
     * moment de soumettre, ne comptent pas, ni la date de soutenance, arrêtée par la DEVE.
     *
     * @param array $data Données du formulaire, telles que passées à set_data().
     * @return array[] Rubriques dans l'ordre du formulaire : name (en-tête), label, missing (champs à compléter).
     */
    public function section_progress(array $data): array {
        $errors = $this->validation(['submitdefense' => 1] + $data, []);
        // Attestations données au moment de soumettre ; la date arrêtée ne dépend pas de la saisie.
        unset($errors['contractagreed'], $errors['dateinfo']);
        $sections = [];
        $header = null;
        foreach ($this->_form->_elements as $element) {
            $name = $element->getName();
            if ($element->getType() === 'header') {
                $header = $name === 'signatureheader' ? null : $name;
                if ($header !== null) {
                    $sections[$header] = ['name' => $header, 'label' => strip_tags($element->_text), 'missing' => 0];
                }
            } else if ($header !== null && isset($errors[$name])) {
                $sections[$header]['missing']++;
            }
        }
        return array_values($sections);
    }

    /**
     * Déplie les rubriques à compléter et replie les rubriques complètes (voir section_progress()).
     *
     * @param array[] $sections Voir section_progress().
     * @return void
     */
    public function expand_incomplete(array $sections) {
        foreach ($sections as $section) {
            $this->_form->setExpanded($section['name'], $section['missing'] > 0);
        }
    }
}
