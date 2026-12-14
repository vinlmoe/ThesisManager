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

use context;
use core_text;
use stdClass;

/**
 * Directeurs de thèse et composition du jury de soutenance : membres enregistrés d'un dossier,
 * identité d'un membre d'une saisie à l'autre, éligibilité aux rôles, règles de composition.
 *
 * Voir aussi jurors (annuaire des enseignants), juryform (saisie du jury dans les formulaires),
 * juryaccess (désignation et accès des membres aux documents) et defenseconflicts (chevauchements
 * de soutenances).
 *
 * Les fonctions these_*() correspondantes de locallib/jury.php sont des façades de ces méthodes.
 *
 * @package   mod_these
 * @copyright 2026 Sébastien Lefebvre
 * @license   http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class jury {
    /**
     * Utilisateurs inscrits pouvant être choisis comme directeur de thèse.
     *
     * @param context $context
     * @return array Utilisateurs indexés par id, triés par nom.
     */
    public static function get_potential_directors(context $context) {
        $users = get_enrolled_users($context, 'mod/these:direct', 0, 'u.*', 'u.lastname ASC, u.firstname ASC', 0, 0, true);
        // Les agents de la bibliothèque ne dirigent pas de thèse.
        return array_diff_key($users, scopesettings::library_agents($context));
    }

    /**
     * Options du sélecteur de directeur, en conservant le directeur actuel même s'il n'est plus
     * inscrit (pour ne pas le perdre silencieusement à l'enregistrement).
     *
     * @param context $context
     * @param int $currentid
     * @return array id => nom
     */
    public static function director_options(context $context, $currentid = 0) {
        global $DB;

        $options = [0 => get_string('choosedots')];
        foreach (self::get_potential_directors($context) as $user) {
            $options[$user->id] = fullname($user);
        }
        if ($currentid && !isset($options[$currentid])) {
            $user = $DB->get_record('user', ['id' => $currentid]);
            if ($user) {
                $options[$currentid] = fullname($user);
            }
        }
        return $options;
    }

    /** Statuts admis pour un membre du jury (liste fermée), dans l'ordre de la liste déroulante. */
    public const MEMBER_STATUSES = ['mcf', 'pr', 'ph', 'ir', 'cr', 'dr'];

    /** Statuts de l'annuaire, ou saisis avant la liste fermée, ramenés à un statut de la liste. */
    protected const LEGACY_STATUSES = [
        'mcfhdr' => 'mcf', 'mcfstag' => 'mcf', 'mcfemerite' => 'mcf',
        'prstag' => 'pr', 'premerite' => 'pr',
    ];

    /**
     * Statuts proposés pour un membre du jury : liste fermée, sans saisie libre.
     *
     * @return array clé => libellé
     */
    public static function member_statuses() {
        $statuses = [];
        foreach (self::MEMBER_STATUSES as $key) {
            $statuses[$key] = get_string('jurymemberstatus' . $key, 'mod_these');
        }
        return $statuses;
    }

    /**
     * Statut de la liste fermée correspondant à un statut enregistré : lui-même, ou celui auquel se
     * ramène un statut de l'annuaire (maître de conférences HDR, professeur émérite...). Chaîne vide
     * pour un statut hors liste (« autre »).
     *
     * @param string|null $status
     * @return string
     */
    public static function normalise_status($status) {
        $status = (string) $status;
        $status = self::LEGACY_STATUSES[$status] ?? $status;
        return in_array($status, self::MEMBER_STATUSES, true) ? $status : '';
    }

    /**
     * Libellé du statut d'un membre du jury ; un statut enregistré avant la liste fermée garde son
     * libellé d'origine.
     *
     * @param string|null $status
     * @return string
     */
    public static function status_label($status) {
        $status = (string) $status;
        if (in_array($status, self::MEMBER_STATUSES, true)) {
            return self::member_statuses()[$status];
        }
        return jurors::status_label($status);
    }

    /**
     * Titre de civilité imprimé devant le nom d'un membre du jury sur les documents, déduit de son
     * statut puisqu'il n'est plus saisi : « Pr » pour un professeur, « Dr » pour les autres statuts de
     * la liste, sauf l'ingénieur de recherche ; aucun sans statut (invité).
     *
     * @param string|null $status
     * @return string
     */
    public static function title_for_status($status) {
        $status = self::normalise_status($status);
        if ($status === 'pr') {
            return 'Pr';
        }
        return in_array($status, ['mcf', 'ph', 'cr', 'dr'], true) ? 'Dr' : '';
    }

    /**
     * Statut de la liste fermée d'un directeur de thèse, pour préremplir sa ligne du jury : le grade
     * du directeur extérieur, sinon le statut de l'enseignant dans l'annuaire.
     *
     * @param stdClass $dossier
     * @param string $email Adresse du directeur interne.
     * @return string Chaîne vide si le statut n'est pas connu.
     */
    public static function director_status(stdClass $dossier, $email = '') {
        if (!empty($dossier->externaldirector)) {
            $key = array_search(trim((string) $dossier->extdirectorgrade), subjects::EXTERNAL_GRADES, true);
            return $key === false ? '' : self::normalise_status($key === 'mc' ? 'mcf' : $key);
        }
        $juror = jurors::find_by_email($email);
        return $juror ? self::normalise_status($juror->status) : '';
    }

    /**
     * Membres du jury d'un dossier, dans leur ordre.
     *
     * @param int $dossierid
     * @return array
     */
    public static function get_jury($dossierid) {
        global $DB;

        return array_values($DB->get_records('these_jury', ['dossierid' => $dossierid], 'sortorder ASC, id ASC'));
    }

    /**
     * Jurys de plusieurs dossiers, lus en une requête, chacun dans son ordre.
     *
     * @param int[] $dossierids
     * @return array dossierid => membres (liste vide au besoin), un tableau par dossier demandé.
     */
    public static function get_juries(array $dossierids) {
        global $DB;

        $juries = array_fill_keys(array_map('intval', $dossierids), []);
        if (!$juries) {
            return [];
        }
        [$insql, $params] = $DB->get_in_or_equal(array_keys($juries), SQL_PARAMS_NAMED);
        $members = $DB->get_records_select('these_jury', "dossierid $insql", $params, 'dossierid ASC, sortorder ASC, id ASC');
        foreach ($members as $member) {
            $juries[(int) $member->dossierid][] = $member;
        }
        return $juries;
    }

    /**
     * Clé d'identité d'un membre du jury, pour reconnaître le même membre d'une saisie à l'autre.
     *
     * @param stdClass $member
     * @return string
     */
    public static function jury_member_key(stdClass $member) {
        if (!empty($member->jurorid)) {
            return 'j' . (int) $member->jurorid;
        }
        return 'e' . core_text::strtolower(trim((string) $member->email)) . '|'
            . core_text::strtolower(trim((string) $member->fullname));
    }

    /**
     * Deux membres de jury sont-ils la même personne ? Même enseignant de l'annuaire, même adresse
     * ou, à défaut d'adresse, même nom.
     *
     * @param stdClass $a
     * @param stdClass $b
     * @return bool
     */
    public static function same_member(stdClass $a, stdClass $b) {
        if (!empty($a->jurorid) && (int) $a->jurorid === (int) ($b->jurorid ?? 0)) {
            return true;
        }
        $email = function ($member) {
            return core_text::strtolower(trim((string) ($member->email ?? '')));
        };
        if ($email($a) !== '' && $email($b) !== '') {
            return $email($a) === $email($b);
        }
        $name = function ($member) {
            return core_text::strtolower(preg_replace('/\s+/', ' ', trim((string) $member->fullname)));
        };
        return $name($a) !== '' && $name($a) === $name($b);
    }

    /**
     * Remplace le jury d'un dossier. Un membre déjà présent (même enseignant de l'annuaire, ou mêmes
     * nom et adresse) garde son accès aux documents et la trace de sa notification ; son éligibilité
     * validée est conservée s'il garde le même rôle et le même statut, sauf si $member->eligible est
     * fourni (saisie de la DEVE). Le compte Moodle rattaché au membre est fixé au choix dans l'annuaire
     * et à la validation d'éligibilité (voir member_userid()).
     *
     * @param int $dossierid
     * @param array $members Liste d'objets {juryrole, fullname, jurytitle, institution, email, jurorid?,
     *                       jurystatus?, eligible?}.
     * @param int $userid Auteur de la validation d'éligibilité, s'il y en a une.
     * @return void
     */
    public static function save_jury($dossierid, array $members, $userid = 0) {
        global $DB;

        // Compte de l'étudiant : jamais rattaché à un membre de son jury.
        $studentid = (int) $DB->get_field('these_dossier', 'userid', ['id' => $dossierid]);
        $previous = [];
        $oldpresident = null;
        foreach ($DB->get_records('these_jury', ['dossierid' => $dossierid], 'sortorder ASC, id ASC') as $record) {
            $previous[self::jury_member_key($record)] = $record;
            if ($record->juryrole === 'president' && $oldpresident === null) {
                $oldpresident = $record;
            }
        }
        $newpresident = null;
        foreach ($members as $member) {
            if ($member->juryrole === 'president') {
                $newpresident = $member;
                break;
            }
        }
        $DB->delete_records('these_jury', ['dossierid' => $dossierid]);
        $sortorder = 0;
        foreach ($members as $member) {
            $old = $previous[self::jury_member_key($member)] ?? null;
            if (!$old) {
                // Membre repris de l'annuaire avant la saisie manuelle : reconnu à son adresse ou à son nom.
                foreach ($previous as $candidate) {
                    if (self::same_member($candidate, $member)) {
                        $old = $candidate;
                        break;
                    }
                }
            }
            // Membre inchangé (même nom, même statut) : son titre, son statut d'origine et sa fiche de
            // l'annuaire, que la saisie manuelle ne porte plus, sont conservés.
            if (
                $old && empty($member->jurorid) && (string) $old->fullname === (string) $member->fullname
                    && self::normalise_status($old->jurystatus) === self::normalise_status($member->jurystatus ?? '')
            ) {
                $member = clone $member;
                $member->jurorid = (int) $old->jurorid;
                $member->jurytitle = $old->jurytitle;
                $member->jurystatus = $old->jurystatus;
            }
            $record = (object) [
                'dossierid' => $dossierid,
                'juryrole' => $member->juryrole,
                'fullname' => $member->fullname,
                'jurytitle' => $member->jurytitle,
                'institution' => $member->institution,
                'email' => $member->email,
                'sortorder' => $sortorder++,
                'timecreated' => $old->timecreated ?? time(),
                'jurorid' => (int) ($member->jurorid ?? 0),
                'jurystatus' => (string) ($member->jurystatus ?? ''),
                'eligible' => 0,
                'eligibleby' => 0,
                'eligibletime' => 0,
                'accesstoken' => $old->accesstoken ?? null,
                'notifiedtime' => (int) ($old->notifiedtime ?? 0),
            ];
            if (isset($member->eligible)) {
                $record->eligible = $member->eligible ? 1 : 0;
                $record->eligibleby = $member->eligible ? ($old && $old->eligible ? $old->eligibleby : (int) $userid) : 0;
                $record->eligibletime = $member->eligible ? ($old && $old->eligible ? $old->eligibletime : time()) : 0;
            } else if ($old && $old->eligible && $old->juryrole === $record->juryrole && $old->jurystatus === $record->jurystatus) {
                $record->eligible = 1;
                $record->eligibleby = $old->eligibleby;
                $record->eligibletime = $old->eligibletime;
            }
            $record->userid = self::member_userid($record, $old, isset($member->eligible) && $member->eligible, $studentid);
            $DB->insert_record('these_jury', $record);
        }
        if ($oldpresident && (!$newpresident || !self::same_member($oldpresident, $newpresident))) {
            self::president_replaced($dossierid);
        }
    }

    /**
     * Président du jury remplacé : ses signatures non scellées (et l'invitation en attente envoyée à
     * son adresse) sont supprimées, l'empreinte des conclusions ne contenant pas son nom ; le nouveau
     * président est invité à signer les documents qui étaient déjà demandés à l'ancien.
     *
     * @param int $dossierid
     * @return void
     */
    protected static function president_replaced($dossierid) {
        global $DB;

        $dossier = $DB->get_record('these_dossier', ['id' => $dossierid]);
        $these = $dossier ? $DB->get_record('these', ['id' => $dossier->theseid]) : null;
        $cm = $these ? get_coursemodule_from_instance('these', $these->id, 0, false, IGNORE_MISSING) : null;
        if (!$cm) {
            return;
        }
        $context = \context_module::instance($cm->id);
        $removed = signatures::invalidate_slots(
            $context,
            $dossier,
            ['president'],
            get_string('signaturesinvalidatedpresident', 'mod_these')
        );
        if ($removed) {
            $doctypes = array_unique(array_map(function ($key) {
                return explode(':', $key)[0];
            }, $removed));
            signaturetokens::request_signature($these, $cm, $dossier, 'president', $doctypes);
        }
    }

    /**
     * Compte Moodle rattaché à un membre du jury enregistré, qui seul le fait reconnaître comme
     * membre du jury (sujet d'une thèse confidentielle, jurys du suivi). Le rattachement est décidé
     * quand le membre est choisi dans l'annuaire et quand la DEVE valide son éligibilité ; il est
     * conservé tant que l'adresse du membre ne change pas, et recalculé sinon.
     *
     * @param stdClass $record Membre tel qu'il va être enregistré.
     * @param stdClass|null $old Même membre dans le jury précédent.
     * @param bool $validated La DEVE valide (ou confirme) l'éligibilité du membre.
     * @param int $studentid Étudiant du dossier : son compte n'est jamais rattaché à un membre.
     * @return int Identifiant du compte, 0 sans compte rattaché.
     */
    protected static function member_userid(stdClass $record, ?stdClass $old, $validated, $studentid = 0) {
        $email = function ($member) {
            return core_text::strtolower(trim((string) ($member->email ?? '')));
        };
        $userid = 0;
        if ($old && $email($old) === $email($record)) {
            $userid = (int) ($old->userid ?? 0);
        } else if ($old && !empty($old->userid)) {
            // Adresse changée : le rattachement est recalculé.
            return self::resolve_userid($record, $studentid);
        }
        if ($studentid && $userid === (int) $studentid) {
            $userid = 0;
        }
        if (!empty($record->jurorid) || ($validated && !$userid)) {
            $userid = self::resolve_userid($record, $studentid) ?: $userid;
        }
        return $userid;
    }

    /**
     * Compte Moodle d'un membre du jury : celui de sa fiche dans l'annuaire, reconnu à l'adresse de
     * la fiche, sinon l'unique compte confirmé, non suspendu et non supprimé portant l'adresse du
     * membre. Aucun si l'adresse est inconnue ou partagée par plusieurs comptes.
     *
     * Le compte de l'étudiant du dossier n'est jamais retenu : un membre du jury qui porterait son
     * adresse lui donnerait accès au rapport du directeur et à la grille.
     *
     * @param stdClass $member {email, jurorid?}
     * @param int $studentid Étudiant du dossier, exclu (0 : aucun).
     * @return int Identifiant du compte, 0 si aucun.
     */
    public static function resolve_userid(stdClass $member, $studentid = 0) {
        $juror = !empty($member->jurorid) ? jurors::get((int) $member->jurorid) : null;
        $userid = 0;
        if ($juror) {
            $userid = self::active_account((string) $juror->email);
        }
        if (!$userid) {
            $userid = self::active_account((string) ($member->email ?? ''));
        }
        return $studentid && $userid === (int) $studentid ? 0 : $userid;
    }

    /**
     * Indique si un membre du jury désigne l'étudiant du dossier : même adresse que son compte (celle
     * du membre ou de sa fiche d'annuaire), ou rattachement à son compte.
     *
     * @param stdClass $member {email, jurorid?}
     * @param stdClass $student Compte de l'étudiant {id, email}.
     * @return bool
     */
    public static function is_student(stdClass $member, stdClass $student) {
        $normalise = function ($email) {
            return core_text::strtolower(trim((string) $email));
        };
        $studentemail = $normalise($student->email ?? '');
        $emails = [$normalise($member->email ?? '')];
        $juror = !empty($member->jurorid) ? jurors::get((int) $member->jurorid) : null;
        if ($juror) {
            $emails[] = $normalise($juror->email);
        }
        if ($studentemail !== '' && in_array($studentemail, $emails, true)) {
            return true;
        }
        return self::resolve_userid($member) === (int) $student->id;
    }

    /**
     * Unique compte confirmé, non suspendu et non supprimé portant une adresse.
     *
     * @param string $email
     * @return int Identifiant du compte, 0 si aucun ou si plusieurs comptes portent cette adresse.
     */
    protected static function active_account($email) {
        global $DB;

        $email = core_text::strtolower(trim($email));
        if ($email === '') {
            return 0;
        }
        $users = $DB->get_records_select(
            'user',
            'LOWER(email) = :email AND confirmed = 1 AND suspended = 0 AND deleted = 0',
            ['email' => $email],
            '',
            'id',
            0,
            2
        );
        return count($users) === 1 ? (int) key($users) : 0;
    }

    /**
     * Éligibilité d'un membre du jury à son rôle : un invité ou le directeur ne votent pas ; l'éligibilité
     * de tout membre votant est validée par la DEVE, la liste fermée des statuts ne distinguant plus
     * ceux qui peuvent présider. Seul un membre repris de l'annuaire avant la saisie manuelle garde le
     * contrôle d'origine : éligible d'office, sauf à la présidence si son statut ne l'y autorise pas.
     *
     * @param stdClass $member
     * @return string 'ok', 'tocheck' (à valider par la DEVE) ou 'ko'
     */
    public static function jury_eligibility(stdClass $member) {
        if (!self::is_voting($member)) {
            return 'ok';
        }
        if (empty($member->jurorid)) {
            return 'tocheck';
        }
        $status = (string) ($member->jurystatus ?? '');
        if ($member->juryrole === 'president' && !jurors::can_preside($status)) {
            return 'ko';
        }
        return 'ok';
    }

    /**
     * Membre votant du jury : ni le directeur de thèse, qui siège sans voter, ni un invité.
     *
     * @param stdClass $member
     * @return bool
     */
    public static function is_voting(stdClass $member) {
        return !in_array($member->juryrole, ['director', 'guest'], true);
    }

    /**
     * Vérifie la composition d'un jury : un et un seul président, un et un seul directeur de thèse, au
     * moins $minjury membres votants (le directeur de thèse et les invités ne votent pas), un statut
     * déclaré pour chaque membre, de l'établissement ou non (seul un invité peut ne pas en avoir), pas
     * deux fois la même personne, et des adresses de courriel valides lorsqu'elles sont données.
     *
     * L'étudiant du dossier, s'il est donné, ne peut pas être membre de son jury, ni sous sa propre
     * adresse ni sous une adresse rattachée à son compte (voir is_student()).
     *
     * @param array $members Voir these_extract_submitted_jury().
     * @param int $minjury
     * @param int $studentid Étudiant du dossier (0 : non contrôlé).
     * @return string|null Message d'erreur, ou null si le jury est valide.
     */
    public static function validate_jury(array $members, $minjury, $studentid = 0) {
        global $DB;

        $student = $studentid ? $DB->get_record('user', ['id' => $studentid], 'id, email') : null;
        $presidents = 0;
        $directors = 0;
        $voting = 0;
        $seen = [];
        foreach ($members as $member) {
            if ($member->juryrole === 'president') {
                $presidents++;
            }
            if ($member->juryrole === 'director') {
                $directors++;
            }
            if (self::is_voting($member)) {
                $voting++;
            }
            if ($member->juryrole !== 'guest' && (string) ($member->jurystatus ?? '') === '') {
                return get_string('jurystatusrequired', 'mod_these', s($member->fullname));
            }
            foreach ($seen as $other) {
                if (self::same_member($member, $other)) {
                    return get_string('juryduplicate', 'mod_these', s($member->fullname));
                }
            }
            $seen[] = $member;
            if ($member->juryrole === 'president' && self::jury_eligibility($member) === 'ko') {
                return get_string('jurypresidentnoteligible', 'mod_these', s($member->fullname));
            }
            if ($member->email !== '' && !validate_email($member->email)) {
                return get_string('juryinvalidemail', 'mod_these', s($member->fullname));
            }
            if ($student && self::is_student($member, $student)) {
                return get_string('jurystudentemail', 'mod_these', s($member->fullname));
            }
        }
        if ($presidents !== 1) {
            return get_string('juryonepresident', 'mod_these');
        }
        if ($directors !== 1) {
            return get_string('juryonedirector', 'mod_these');
        }
        if ($voting < (int) $minjury) {
            return get_string('juryminmembers', 'mod_these', (int) $minjury);
        }
        return null;
    }

    /**
     * Validation de l'éligibilité par la DEVE : chaque membre votant doit être coché, et aucun ne peut
     * être inéligible à son rôle.
     *
     * @param array $members Voir these_extract_submitted_jury() (avec éligibilité).
     * @return string|null Message d'erreur, ou null.
     */
    public static function validate_jury_eligibility(array $members) {
        foreach ($members as $member) {
            if (!self::is_voting($member)) {
                continue;
            }
            if (self::jury_eligibility($member) === 'ko') {
                return get_string('jurypresidentnoteligible', 'mod_these', s($member->fullname));
            }
            if (empty($member->eligible)) {
                return get_string('juryeligiblerequired', 'mod_these', s($member->fullname));
            }
        }
        return null;
    }

    /**
     * Zones de fichiers et documents signés auxquels le jury a accès.
     *
     * @return array {areas => string[], documents => string[]}
     */
    public static function jury_documents() {
        return [
            'areas' => ['manuscript', 'defensedocs', 'directorreport'],
            'documents' => ['grid', 'conclusions', 'signaletique'],
        ];
    }

    /**
     * Voir defenseconflicts::room_conflicts(). Conservé pour les appels existants.
     *
     * @param stdClass $dossier
     * @param string|null $location
     * @return stdClass[]
     */
    public static function room_conflicts(stdClass $dossier, $location = null) {
        return defenseconflicts::room_conflicts($dossier, $location);
    }

    /**
     * Voir defenseconflicts::jury_conflicts(). Conservé pour les appels existants.
     *
     * @param stdClass $dossier
     * @param array|null $members
     * @return stdClass[]
     */
    public static function jury_conflicts(stdClass $dossier, ?array $members = null) {
        return defenseconflicts::jury_conflicts($dossier, $members);
    }
}
