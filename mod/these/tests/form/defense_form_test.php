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

use mod_these\local\bordereau;
use mod_these\local\documentrenderer;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once(__DIR__ . '/form_testcase.php');

/**
 * Validation du dépôt de la soutenance par l'étudiant : brouillon libre ; à la soumission, date de
 * soutenance arrêtée et dépôt dans les délais, manuscrit, composition du jury, cursus, identité et
 * bordereau, conclusions, embargo motivé, accord du directeur sur la diffusion, questionnaire et
 * signature.
 *
 * @package    mod_these
 * @copyright  2026 Sébastien Lefebvre
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_these\form\defense_form
 * @covers     \mod_these\local\jury
 * @covers     \mod_these\local\juryform
 */
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_these\form\defense_form::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_these\local\jury::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_these\local\juryform::class)]
final class defense_form_test extends form_testcase {
    /**
     * Formulaire du dépôt de la soutenance.
     *
     * @param array $customdata Données à surcharger.
     * @return defense_form
     */
    private function form(array $customdata = []): defense_form {
        return new defense_form(null, $customdata + [
            'minjury' => $this->these->minjury,
            'these' => $this->these,
            'context' => $this->context,
            'submitlabel' => 'submitdefense',
            'signername' => fullname($this->student),
            'jurycount' => 4,
            // Date arrêtée par la DEVE et cursus saisi par elle, sauf dans les tests qui les contrôlent.
            'submittable' => true,
            'studiesrecorded' => true,
        ]);
    }

    /**
     * Dépôt complet, soumis.
     *
     * @return array
     */
    private function complete(): array {
        $data = [
            'submitdefense' => 1,
            'manuscript' => $this->draft('manuscrit.pdf'),
            'contractagreed' => 1,
            'bbirthname' => 'Durand',
            'bfirstnames' => 'Hélène Marie',
            'bnationality' => 'française',
            'bstreet' => '1 avenue Bourgelat',
            'bpostcode' => '69280',
            'bcity' => 'Marcy-l\'Étoile',
            'bcountry' => 'France',
            'bpersonalemail' => 'helene.durand@example.org',
            'bnbpages' => 120,
            'bnbrefs' => 80,
            'bsummaryfr' => 'Résumé en français.',
            'bsummaryen' => 'English abstract.',
            'titleen' => 'Canine distemper in ferrets',
            'conclusions' => 'Le furet est sensible au virus.',
            'bdiffusion' => 'internet',
            'bkeyword' => ['furet', '', ''],
            'bembargo' => 0,
            'bembargoreason' => '',
        ];
        return $data + $this->jury_data() + $this->signature_data();
    }

    /**
     * Message d'erreur du jury, tel qu'affiché en tête de sa rubrique.
     *
     * @param string $identifier Chaîne de mod_these.
     * @param mixed $a
     * @return array
     */
    private function jury_error(string $identifier, $a = null): array {
        return ['juryhelp' => get_string('juryproblem', 'mod_these', get_string($identifier, 'mod_these', $a))];
    }

    /**
     * Un brouillon n'est pas contrôlé ; le dépôt complet est accepté.
     */
    public function test_draft_and_complete(): void {
        $this->setup_form_page($this->student);
        $form = $this->form();

        $this->assertSame([], $form->validation(['savedraft' => 1, 'manuscript' => 0], []));
        $this->assertSame([], $form->validation($this->complete(), []));
    }

    /**
     * Soumission vide : chaque contrôle signale son champ.
     */
    public function test_required_fields(): void {
        $this->setup_form_page($this->student);
        $errors = $this->form()->validation(['submitdefense' => 1, 'manuscript' => $this->draft(null)], []);

        $expected = ['manuscript', 'contractagreed', 'juryhelp', 'bbirthname', 'bfirstnames', 'bnationality',
            'bstreet', 'bpostcode', 'bcity', 'bcountry', 'bpersonalemail', 'bnbpages', 'bnbrefs', 'bsummaryfr', 'titleen',
            'conclusions', 'bdiffusion', 'bkeywordgroup', 'signername', 'signatureconsent'];
        $this->assert_error_fields($expected, $errors);
        $this->assertSame(get_string('manuscriptrequired', 'mod_these'), $errors['manuscript']);
        $this->assertSame(get_string('contractagreedrequired', 'mod_these'), $errors['contractagreed']);
    }

    /**
     * Date de soutenance : le dossier ne se soumet qu'une fois la date arrêtée par la DEVE, et avant la
     * date limite du dépôt ; un brouillon reste libre.
     */
    public function test_defense_date(): void {
        $this->setup_form_page($this->student);

        $form = $this->form(['submittable' => false]);
        $this->assertSame(
            ['dateinfo' => get_string('defenseneedsdate', 'mod_these')],
            $form->validation($this->complete(), [])
        );
        $this->assertSame([], $form->validation(['savedraft' => 1, 'manuscript' => 0], []));

        $form = $this->form(['deadlinepassed' => 'Date limite dépassée']);
        $this->assertSame(['dateinfo' => 'Date limite dépassée'], $form->validation($this->complete(), []));
    }

    /**
     * Cursus : déclaré par l'étudiant tant que la DEVE ne l'a pas saisi ; date du DEFV, et date de
     * validation de l'A6 ou case « pas encore validé ».
     */
    public function test_studies(): void {
        $this->setup_form_page($this->student);
        $form = $this->form(['studiesrecorded' => false]);

        $this->assertSame(
            ['bdefvdate' => get_string('bdefvdaterequired', 'mod_these'), 'ba6date' => get_string('a6required', 'mod_these')],
            $form->validation($this->complete(), [])
        );
        $defv = ['bdefvdate' => time() - 400 * DAYSECS];
        $this->assertSame([], $form->validation($defv + ['ba6notyet' => 1] + $this->complete(), []));
        $this->assertSame([], $form->validation($defv + ['ba6date' => time() - 30 * DAYSECS] + $this->complete(), []));
        // Saisi par la DEVE : rien n'est demandé à l'étudiant.
        $this->assertSame([], $this->form()->validation($this->complete(), []));
    }

    /**
     * Rubriques du dépôt : la date arrêtée et l'accord sur la diffusion, donnés hors saisie, ne comptent
     * pas dans l'avancement.
     */
    public function test_section_progress(): void {
        $this->setup_form_page($this->student);
        $form = $this->form(['submittable' => false]);
        $data = $this->complete();
        unset($data['contractagreed']);

        $missing = array_sum(array_column($form->section_progress($data), 'missing'));
        $this->assertSame(0, $missing);
        $data['titleen'] = '';
        $this->assertSame(1, array_sum(array_column($form->section_progress($data), 'missing')));
    }

    /**
     * Bordereau : nombres strictement positifs, adresse valide, résumés limités, au moins un mot-clé.
     */
    public function test_bordereau_fields(): void {
        $this->setup_form_page($this->student);
        $form = $this->form();

        $this->assertSame(['bnbpages' => get_string('required')], $form->validation(['bnbpages' => 0] + $this->complete(), []));
        $this->assertSame(['bnbrefs' => get_string('required')], $form->validation(['bnbrefs' => -3] + $this->complete(), []));
        $this->assertSame(
            ['bpersonalemail' => get_string('invalidemail')],
            $form->validation(['bpersonalemail' => 'helene@'] + $this->complete(), [])
        );
        $this->assertSame(
            ['bkeywordgroup' => get_string('required')],
            $form->validation(['bkeyword' => [' ', '']] + $this->complete(), [])
        );

        // Résumés : la limite se compte en caractères, pas en octets.
        $max = bordereau::BORDEREAU_SUMMARY_MAX;
        $this->assertSame([], $form->validation(['bsummaryfr' => str_repeat('é', $max)] + $this->complete(), []));
        $toolong = get_string('summarytoolong', 'mod_these', $max);
        $this->assertSame(
            ['bsummaryfr' => $toolong],
            $form->validation(['bsummaryfr' => str_repeat('é', $max + 1)] + $this->complete(), [])
        );
        $this->assertSame(
            ['bsummaryen' => $toolong],
            $form->validation(['bsummaryen' => str_repeat('a', $max + 1)] + $this->complete(), [])
        );
    }

    /**
     * Conclusions : longueur maximale.
     */
    public function test_conclusions_too_long(): void {
        $this->setup_form_page($this->student);
        $text = str_repeat('a', documentrenderer::CONCLUSIONS_MAX + 1);
        $errors = $this->form()->validation(['conclusions' => $text] + $this->complete(), []);

        $this->assertSame(['conclusions' => get_string('conclusionstoolong', 'mod_these', (object) [
            'max' => documentrenderer::CONCLUSIONS_MAX, 'length' => documentrenderer::CONCLUSIONS_MAX + 1])], $errors);
    }

    /**
     * Embargo : motif obligatoire quand il est demandé.
     */
    public function test_embargo_reason(): void {
        $this->setup_form_page($this->student);
        $form = $this->form();
        $embargo = ['bembargo' => 1, 'bembargomonths' => 6];

        $this->assertSame(
            ['bembargoreason' => get_string('bembargoreasonrequired', 'mod_these')],
            $form->validation($embargo + ['bembargoreason' => '  '] + $this->complete(), [])
        );
        $this->assertSame([], $form->validation($embargo + ['bembargoreason' => 'Brevet en cours'] + $this->complete(), []));
        // Un motif sans embargo demandé est ignoré.
        $this->assertSame([], $form->validation(['bembargoreason' => 'Brevet'] + $this->complete(), []));
    }

    /**
     * Composition du jury : un président, un directeur, assez de membres votants, un statut de la liste
     * pour chaque membre (seul un invité peut ne pas en avoir), des adresses valides, pas deux fois la
     * même personne.
     */
    public function test_jury_composition(): void {
        $this->setup_form_page($this->student);
        $form = $this->form();
        $check = function (array $members) use ($form): array {
            return $form->validation($this->jury_data($members) + $this->complete(), []);
        };

        $this->assertSame($this->jury_error('juryonepresident'), $check($this->jury_with(0, ['juryrole' => 'member'])));
        $this->assertSame($this->jury_error('juryonedirector'), $check($this->jury_with(1, ['juryrole' => 'guest'])));
        // Le directeur et l'invité ne votent pas : sans le membre, il ne reste qu'un votant pour deux exigés.
        $members = $this->generator->default_jury();
        unset($members[2]);
        $this->assertSame($this->jury_error('juryminmembers', 2), $check(array_values($members)));
        // Parmi les statuts de l'annuaire, seuls certains président ; pour ceux ajoutés à la liste (PH, CR,
        // DR), la DEVE vérifie l'éligibilité.
        $this->assertSame(
            $this->jury_error('jurypresidentnoteligible', 'Paul Président'),
            $check($this->jury_with(0, ['jurystatus' => 'mcf']))
        );
        $this->assertSame([], $check($this->jury_with(0, ['jurystatus' => 'mcfhdr'])));
        $this->assertSame([], $check($this->jury_with(0, ['jurystatus' => 'ph'])));
        // Le statut est demandé à chaque membre, directeur compris ; pas à un invité.
        $this->assertSame(
            $this->jury_error('jurystatusrequired', 'Dora Directrice'),
            $check($this->jury_with(1, ['jurystatus' => '']))
        );
        $this->assertSame([], $check($this->jury_with(3, ['jurystatus' => ''])));
        $this->assertSame(
            $this->jury_error('jurystatusrequired', 'Albert Membre'),
            $check($this->jury_with(2, ['jurystatus' => '']))
        );
        // Statut inconnu : traité comme absent.
        $this->assertSame(
            $this->jury_error('jurystatusrequired', 'Albert Membre'),
            $check($this->jury_with(2, ['jurystatus' => 'inconnu']))
        );
        $this->assertSame(
            $this->jury_error('juryinvalidemail', 'Iris Invitée'),
            $check($this->jury_with(3, ['email' => 'iris@']))
        );
        // L'adresse de l'étudiant pour un membre extérieur : refusée, avec le nom du membre.
        $studentform = $this->form(['studentid' => (int) $this->student->id]);
        $this->assertSame(
            $this->jury_error('jurystudentemail', 'Paul Président'),
            $studentform->validation(
                $this->jury_data($this->jury_with(0, ['email' => strtoupper($this->student->email)])) + $this->complete(),
                []
            )
        );
        $this->assertSame([], $studentform->validation($this->complete(), []));

        // Même personne sur deux lignes (même adresse).
        $errors = $check($this->jury_with(2, ['email' => 'PRESIDENT@example.com']));
        $this->assertSame(['juryhelp'], array_keys($errors));
        $this->assertStringContainsString(
            strstr(get_string('juryduplicate', 'mod_these', '#'), '#', true),
            $errors['juryhelp']
        );
    }

    /**
     * Le président et le directeur ne peuvent occuper que leurs lignes : plus loin, ils comptent
     * comme membres.
     */
    public function test_jury_fixed_roles(): void {
        $this->setup_form_page($this->student);
        $data = $this->jury_data();
        $data['juryrole'][2] = 'president';
        $this->assertSame([], $this->form()->validation($data + $this->complete(), []));
    }

    /**
     * Questionnaire préalable au jury : ses questions obligatoires conditionnent la soumission.
     */
    public function test_questionnaire(): void {
        $this->setup_form_page($this->student);
        $scope = these_settings_scope($this->these);
        $question = these_save_question($scope, (object) ['qtype' => 'text', 'label' => 'Laboratoire', 'options' => '',
            'required' => 1]);
        $form = $this->form(['questions' => these_get_questions($scope)]);

        $this->assertSame(['q' . $question => get_string('required')], $form->validation($this->complete(), []));
        $this->assertSame([], $form->validation(['q' . $question => 'Virologie'] + $this->complete(), []));
    }
}
