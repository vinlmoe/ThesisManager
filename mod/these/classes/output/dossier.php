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

namespace mod_these\output;

use context;
use mod_these\local\minutes;
use mod_these\local\rendering;
use mod_these\local\rights;
use mod_these\local\subjects;
use mod_these\local\workflow;
use moodle_url;
use stdClass;

/**
 * Dossier complet : progression, statut, renvoi en cours, actions, sujet, diffusion, enregistrements,
 * soutenance, corrections, questionnaire, jury, documents signés et historique. Utilisé par la page de
 * l'étudiant, dossier.php et review.php.
 *
 * Toutes les décisions d'accès sont prises ici, à partir des droits reçus (these_get_rights()) : pour
 * qui ne connaît pas le sujet d'une thèse confidentielle, le titre, le titre anglais, le résumé, les
 * mots-clés, l'historique du sujet et les réponses au questionnaire n'entrent pas dans le contexte du
 * gabarit, remplacés par la mention « Thèse confidentielle ».
 *
 * @package   mod_these
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class dossier implements \renderable, \templatable {
    /** @var stdClass */
    protected $these;
    /** @var stdClass */
    protected $cm;
    /** @var context */
    protected $context;
    /** @var stdClass */
    protected $dossier;
    /** @var stdClass */
    protected $rights;
    /** @var bool */
    protected $withactions;

    /**
     * Constructeur.
     *
     * @param stdClass $these
     * @param stdClass $cm
     * @param context $context
     * @param stdClass $dossier
     * @param stdClass $rights Voir these_get_rights().
     * @param bool $withactions Affiche les boutons d'action (pas sur les pages d'action elles-mêmes).
     */
    public function __construct(
        stdClass $these,
        stdClass $cm,
        context $context,
        stdClass $dossier,
        stdClass $rights,
        $withactions = true
    ) {
        $this->these = $these;
        $this->cm = $cm;
        $this->context = $context;
        $this->dossier = $dossier;
        $this->rights = $rights;
        $this->withactions = (bool) $withactions;
    }

    /**
     * Valeur texte d'une ligne de détail, omise si vide.
     *
     * @param string|null $value
     * @return array|null
     */
    protected static function text(?string $value): ?array {
        return (string) $value !== '' ? [parts::text($value)] : null;
    }

    /**
     * Valeur HTML formatée (format_text(), format_string()) d'une ligne de détail, omise si vide.
     *
     * @param string $value
     * @return array|null
     */
    protected static function html(string $value): ?array {
        return $value !== '' ? [parts::html($value)] : null;
    }

    /**
     * Fichiers d'une zone, si l'utilisateur peut la voir et qu'elle n'est pas vide.
     *
     * @param string $filearea
     * @param \renderer_base $output
     * @return array|null
     */
    protected function files(string $filearea, \renderer_base $output): ?array {
        if (!rights::can_view_filearea($filearea, $this->rights)) {
            return null;
        }
        $links = new file_links($this->context, $filearea, $this->dossier->id);
        return $links->is_empty() ? null : [parts::files($links->export_for_template($output))];
    }

    /**
     * Section du sujet ; pour qui ne connaît pas le sujet d'une thèse confidentielle, ses champs sont
     * remplacés par la mention « Thèse confidentielle ».
     *
     * @param \renderer_base $output
     * @return detail_section
     */
    protected function subject_section(\renderer_base $output): detail_section {
        global $DB;

        $dossier = $this->dossier;
        $student = $DB->get_record('user', ['id' => $dossier->userid]);
        $director = $dossier->directorid ? $DB->get_record('user', ['id' => $dossier->directorid]) : null;
        if ($this->rights->knowssubject) {
            $title = format_string($dossier->title);
            $title = [$title ? parts::html($title) : parts::text('-')];
            $titleen = self::html(format_string((string) $dossier->titleen));
            $summary = self::html(format_text((string) $dossier->summary, FORMAT_PLAIN));
            $keywords = self::text($dossier->keywords);
        } else {
            $masked = [parts::em(get_string('confidentialtitle', 'mod_these'))];
            $title = $titleen = $summary = $keywords = $masked;
        }
        $extdirector = subjects::external_director_summary($dossier);
        return new detail_section(get_string('subject', 'mod_these'), [
            get_string('student', 'mod_these') => [parts::text($student ? fullname($student) : '-')],
            get_string('subjecttitle', 'mod_these') => $title,
            get_string('confidentialitylabel', 'mod_these') => !empty($dossier->confidential)
                ? [parts::badge(get_string('confidentialbadge', 'mod_these'), 'badge badge-danger')] : null,
            get_string('subjecttitleen', 'mod_these') => $titleen,
            get_string('subjectsummary', 'mod_these') => $summary,
            get_string('subjectkeywords', 'mod_these') => $keywords,
            // Directeur extérieur (nom, grade, établissement, adresse) : l'enseignant suivi dans le module est
            // l'examinateur interne.
            get_string('director', 'mod_these') => [parts::text($extdirector !== '' ? $extdirector
                : ($director ? fullname($director) : '-'))],
            get_string('internalexaminer', 'mod_these') => !empty($dossier->externaldirector)
                ? [parts::text($director ? fullname($director) : '-')] : null,
            // Pièces jointes des dépôts antérieurs : le dépôt n'en accepte plus, celles déposées restent consultables.
            get_string('subjectdocs', 'mod_these') => $this->files('subjectdocs', $output),
        ]);
    }

    /**
     * Section de la soutenance.
     *
     * @param \renderer_base $output
     * @return detail_section
     */
    protected function defense_section(\renderer_base $output): detail_section {
        $dossier = $this->dossier;
        $status = (int) $dossier->status;
        $dateformat = get_string('strftimedaydatetime', 'langconfig');
        $rows = [
            get_string('proposeddate', 'mod_these') =>
                $dossier->proposeddate ? [parts::text(userdate($dossier->proposeddate, $dateformat))] : null,
            // Nouvelle date demandée par la DEVE : le dossier attend la proposition de l'étudiant.
            get_string('daterequestedlabel', 'mod_these') => \mod_these\local\daterequest::pending($dossier) ? [
                parts::badge(get_string('daterequestedbadge', 'mod_these'), 'badge badge-warning'),
                parts::text(' ' . (string) $dossier->daterequestcomment),
            ] : null,
            get_string('defensedate', 'mod_these') =>
                $dossier->defensedate ? [parts::text(userdate($dossier->defensedate, $dateformat))] : null,
            get_string('defenselocation', 'mod_these') => self::text($dossier->defenselocation),
            get_string('manuscript', 'mod_these') => $this->files('manuscript', $output),
            get_string('defensedocs', 'mod_these') => $this->files('defensedocs', $output),
            get_string('directorreport', 'mod_these') => $this->files('directorreport', $output),
            get_string('generateddocuments', 'mod_these') => $this->files('generated', $output),
            get_string('signedscans', 'mod_these') => $this->files('signedscan', $output),
        ];
        if ($status === THESE_STATUS_CLOSED || workflow::in_corrections($status)) {
            $rows[get_string('defenseresult', 'mod_these')] = self::text(workflow::result_label($dossier->defenseresult));
            $rows[get_string('mention', 'mod_these')] = self::text(workflow::mention_label($dossier->mention));
            $rows[get_string('prizeproposal', 'mod_these')] = $dossier->prizeproposal ? [parts::text(get_string('yes'))] : null;
            $rows[get_string('minutes', 'mod_these')] = $this->files('pv', $output);
        }
        $rows[get_string('minutesadjourned', 'mod_these')] = $this->files('pvadjourned', $output);
        return new detail_section(get_string('defense', 'mod_these'), $rows);
    }

    /**
     * Section des corrections demandées par le jury.
     *
     * @param \renderer_base $output
     * @return detail_section
     */
    protected function corrections_section(\renderer_base $output): detail_section {
        $dossier = $this->dossier;
        return new detail_section(get_string('corrections', 'mod_these'), [
            get_string('correctionsnote', 'mod_these') => self::html(format_text((string) $dossier->correctionsnote, FORMAT_PLAIN)),
            get_string('correctionsdone', 'mod_these') => trim((string) $dossier->correctionsdone) !== ''
                ? self::html(format_text((string) $dossier->correctionsdone, FORMAT_PLAIN)) : null,
            get_string('correctedmanuscript', 'mod_these') => $this->files('corrections', $output),
        ]);
    }

    /**
     * Renvoi en cours, affiché au personnel et à son destinataire, avec le motif. Un renvoi de la DEVE
     * au directeur ne s'adresse pas à l'étudiant, qui n'en voit que le statut.
     *
     * @return array|false title, comment (HTML formaté)
     */
    protected function return_notice() {
        global $DB;

        $dossier = $this->dossier;
        $rights = $this->rights;
        // Renvoyé à l'étudiant, ou date de soutenance refusée par la DEVE (le dossier est redevenu actif).
        $returnedtostudent = in_array((int) $dossier->status, [THESE_STATUS_SUBJECT_RETURNED, THESE_STATUS_DEFENSE_RETURNED], true)
            || \mod_these\local\defensedate::refused($dossier);
        $showreturn = $rights->viewall || $rights->director || ($rights->owner && $returnedtostudent);
        if (!$showreturn || empty($dossier->returntime) || trim((string) $dossier->returncomment) === '') {
            return false;
        }
        $returner = $DB->get_record('user', ['id' => $dossier->returnedby]);
        $a = (object) [
            'by' => $returner ? fullname($returner) : get_string('system', 'mod_these'),
            'date' => userdate($dossier->returntime, get_string('strftimedate', 'langconfig')),
        ];
        return [
            'title' => get_string('returnedby', 'mod_these', $a),
            'comment' => format_text($dossier->returncomment, FORMAT_PLAIN),
        ];
    }

    /**
     * Données du gabarit mod_these/dossier.
     *
     * @param \renderer_base $output
     * @return array
     */
    public function export_for_template(\renderer_base $output): array {
        global $USER;

        $dossier = $this->dossier;
        $rights = $this->rights;
        $status = (int) $dossier->status;
        $knows = $rights->knowssubject;
        $involved = $rights->viewall || $rights->director || $rights->owner;

        $data = [
            'progress' => (new progress($dossier))->export_for_template($output),
            'status' => (new status_badge($status))->export_for_template($output),
            'waiting' => $this->waiting_notice(),
            'returnnotice' => $this->return_notice(),
            'adjourned' => $this->adjourned_notice(),
            'datenotice' => $this->date_notice(),
            // Dossier réduit à son procès-verbal (données de l'étudiant effacées) : lecture seule.
            'erased' => \mod_these\local\dossiers::is_erased($dossier) ? get_string(
                'dossiererasednotice',
                'mod_these',
                userdate($dossier->erasedtime, get_string('strftimedate', 'langconfig'))
            ) : false,
            'actionbar' => $this->action_bar($output),
            'subject' => $this->subject_section($output)->export_for_template($output),
            'embargo' => (new embargo($dossier, $rights))->export_for_template($output),
            'subjecthistory' => $knows && $involved
                ? (new subject_history($this->context, $dossier))->export_for_template($output) : false,
            'registration' => $this->registration_section()->export_for_template($output),
            'defense' => false,
            'corrections' => false,
            'answers' => false,
            'jury' => false,
            'juryresend' => false,
            'roomconflicts' => '',
        ];

        if (rendering::rank_reached($dossier, THESE_STATUS_ACTIVE) || $dossier->proposeddate) {
            $data = array_merge($data, $this->defense_data($output, $knows && $involved, $involved));
        }

        $data['signeddocuments'] = (new signed_documents($this->cm, $this->context, $dossier, $rights))
            ->export_for_template($output);
        // Ancien titre cité par un changement de sujet : masqué aussi quand un ancien sujet confidentiel
        // n'est pas connu de l'utilisateur, même si le sujet en cours ne l'est plus.
        $knowsall = $knows && rights::user_knows_archived_subjects($dossier, $this->context, $USER->id);
        $data['history'] = (new history($dossier->id, $rights->viewall || $rights->director, $knowsall))
            ->export_for_template($output);
        return $data;
    }

    /**
     * Acteur attendu pour l'étape en cours, et depuis quand.
     *
     * @return string|false
     */
    protected function waiting_notice() {
        $actor = workflow::step_actor((int) $this->dossier->status);
        if ($actor === null) {
            return false;
        }
        return get_string('waitingfor', 'mod_these', workflow::actor_label($actor)) . ' — '
            . get_string('since', 'mod_these', userdate($this->dossier->statustime, get_string('strftimedate', 'langconfig')));
    }

    /**
     * Avertissement d'un dossier en attente d'une nouvelle soutenance après un ajournement.
     *
     * @return string|false
     */
    protected function adjourned_notice() {
        if (!minutes::is_adjourned($this->dossier)) {
            return false;
        }
        return get_string(
            $this->rights->student ? 'adjournednoticestudent' : 'adjournednotice',
            'mod_these',
            userdate($this->dossier->statustime, get_string('strftimedate', 'langconfig'))
        );
    }

    /**
     * Rappel affiché tant que la date est arrêtée mais le dossier de soutenance pas encore déposé : la
     * confirmation ne vaut que pour la salle, le dossier complet reste à déposer avant la date limite.
     *
     * @return string|false
     */
    protected function date_notice() {
        $dossier = $this->dossier;
        if ((int) $dossier->status !== THESE_STATUS_DATE_CONFIRMED) {
            return false;
        }
        $deadline = \mod_these\local\defenses::deposit_deadline($dossier, $this->context);
        $a = (object) [
            'date' => userdate($dossier->defensedate, get_string('strftimedaydatetime', 'langconfig')),
            'location' => (string) $dossier->defenselocation,
            'weeks' => max(0, (int) \mod_these\local\scopesettings::for_context($this->context)['mindelayweeks']),
            'deadline' => $deadline ? userdate($deadline, get_string('strftimedate', 'langconfig')) : '',
        ];
        return get_string($deadline ? 'dateconfirmednotice' : 'dateconfirmednoticenodelay', 'mod_these', $a);
    }

    /**
     * Barre d'actions du dossier, si elle est demandée et non vide.
     *
     * @param \renderer_base $output
     * @return array|false
     */
    protected function action_bar(\renderer_base $output) {
        if (!$this->withactions) {
            return false;
        }
        $links = rendering::get_dossier_actions($this->cm, $this->dossier, $this->rights);
        $actions = new actions($links, 'btn btn-primary mr-1 mb-1');
        return $actions->is_empty() ? false : $actions->export_for_template($output);
    }

    /**
     * Section « Enregistrement » : numéros DEVE et bibliothèque, validations DEFV et A6.
     *
     * @return detail_section
     */
    protected function registration_section(): detail_section {
        $dossier = $this->dossier;
        return new detail_section(get_string('registration', 'mod_these'), [
            get_string('devenumber', 'mod_these') => self::text($dossier->devenumber),
            get_string('libraryref', 'mod_these') => self::text($dossier->libraryref),
            get_string('defvvalidation', 'mod_these') => [parts::text(\mod_these\local\a6::defv_label($dossier))],
            get_string('a6validation', 'mod_these') => array_merge(
                [parts::text(\mod_these\local\a6::label($dossier))],
                // La DEVE la saisit sur sa page à part.
                $this->rights->deve ? [parts::text(' '), parts::link(
                    \mod_these\local\a6::url($this->cm, $dossier->userid),
                    get_string('a6edit', 'mod_these'),
                    'btn btn-sm btn-secondary ml-2'
                )] : []
            ),
        ]);
    }

    /**
     * Données de la phase de soutenance : soutenance, conflits de salle, corrections, réponses au
     * questionnaire, jury et renvoi de ses accès.
     *
     * @param \renderer_base $output
     * @param bool $showanswers Réponses au questionnaire visibles.
     * @param bool $involved Personne concernée par le dossier (personnel, directeur, étudiant).
     * @return array Clés defense, roomconflicts, corrections, answers, jury, juryresend.
     */
    protected function defense_data(\renderer_base $output, bool $showanswers, bool $involved): array {
        $dossier = $this->dossier;
        $rights = $this->rights;
        $status = (int) $dossier->status;
        $data = [];
        $data['defense'] = $this->defense_section($output)->export_for_template($output);
        // Salle déjà occupée sur le créneau, pour le personnel : au-dessus de la soutenance.
        $data['roomconflicts'] = $rights->viewall ? \mod_these\local\defenseconflicts::render_room_conflicts($dossier) : '';
        if (!empty($dossier->correctionsrequested)) {
            $data['corrections'] = $this->corrections_section($output)->export_for_template($output);
        }
        if ($showanswers) {
            $data['answers'] = \mod_these\local\questionnaire::answers_section((object) ['id' => $dossier->theseid], $dossier)
                ->export_for_template($output);
        }
        $members = \mod_these\local\jury::get_jury($dossier->id);
        $data['jury'] = (new jury($members, $involved, $rights->deve))->export_for_template($output);
        // Conflits de jury, pour le personnel : au-dessus du tableau du jury.
        $data['jury']['conflicts'] = $rights->viewall ? \mod_these\local\defenseconflicts::render_jury_conflicts($dossier) : '';
        $juryvalidated = $status >= THESE_STATUS_DEFENSE_VALIDATED && $status < THESE_STATUS_CLOSED;
        if ($rights->deve && $juryvalidated) {
            $url = new moodle_url('/mod/these/jurynotify.php', [
                'id' => $this->cm->id,
                'dossierid' => $dossier->id,
                'sesskey' => sesskey(),
            ]);
            $data['juryresend'] = ['url' => $url->out(false), 'label' => get_string('juryresendaccess', 'mod_these')];
        }
        return $data;
    }
}
