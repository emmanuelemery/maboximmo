<?php
declare(strict_types=1);

namespace Mbi\Depot;

use Mbi\Ged\PiecesAuto;

/**
 * LE TEXTE LU CONFIRME-T-IL CE QUE LE NOM ANNONCE ? Règles écrites, sans IA : on peut dire POURQUOI.
 *
 * Trois réponses seulement :
 *   confirme    le type est écrit dans le document ET la personne ou l'adresse attendue y figure (une seule destination)
 *   a_verifier  le type est écrit, mais personne ni adresse retrouvée, ou plusieurs destinations possibles
 *   non         le type n'est pas retrouvé : rien n'est proposé
 * ⚠️ MÊME « confirme » N'EST QU'UNE PROPOSITION : une personne la valide. ⚠️ UNE SIGNATURE NE SE LIT PAS : elle est toujours à vérifier à l'œil.
 */
final class Confirmation
{
    /** Les types dont la pièce doit être SIGNÉE. */
    public const SIGNES = ['mandat_gestion', 'avenant_mandat', 'bail', 'avenant_bail', 'cautionnement', 'etat_lieux_entree'];

    /**
     * LES PIÈCES D'UNE PERSONNE : le nom du fichier ne dit pas de QUI elles sont (un « RIB » du dossier est souvent celui d'un locataire).
     * Sans le nom du propriétaire retrouvé DANS le document, elles ne sont pas proposées du tout — « à vérifier » inviterait à les lui attribuer.
     */
    public const PERSONNELLES = ['rib', 'cni', 'kbis', 'statuts_societe'];

    /** La durée au-delà de laquelle un document daté ne peut plus remplir sa pièce. */
    private const VALIDITE = ['diagnostic_erp' => '-6 months', 'diagnostic_dpe' => '-10 years'];

    /** PÉRIMÉ : trop ancien pour la pièce (DPE de plus de 10 ans, état des risques de plus de 6 mois). Il se charge quand même : la pièce reste « à revoir » et la page l'écrit. */
    public static function perime(string $type, ?string $date): bool
    {
        return isset(self::VALIDITE[$type]) && $date !== null && $date !== '' && $date < date('Y-m-d', (int) strtotime(self::VALIDITE[$type]));
    }

    /** Pourquoi cette lecture ne doit PAS être proposée, ou null. Sert à l'analyse ET à l'affichage de ce qui est déjà enregistré. */
    public static function refus(string $type, string $verdict, ?string $date): ?string
    {
        if (in_array($type, self::PERSONNELLES, true) && $verdict !== 'confirme') {
            return 'le nom attendu n’est pas retrouvé : ce document peut être celui d’une autre personne';
        }
        return null;
    }

    /**
     * La même question pour une ligne ENREGISTRÉE : en plus, une pièce de locataire seulement « à vérifier » doit porter son nom sur son dossier.
     * @param array<string,mixed> $l
     */
    public static function refusLigne(array $l): ?string
    {
        if (($l['famille'] ?? '') === 'locataire' && ($l['verdict'] ?? '') !== 'confirme' && empty($l['au_chemin'])) {
            return 'le nom du locataire en place n’est ni dans le document ni sur son dossier';
        }

        return self::refus((string) ($l['type'] ?? ''), (string) ($l['verdict'] ?? ''), $l['date'] ?? null);
    }

    /** type => [ expressions du TITRE : l'une suffit ] ; le texte est normalisé (minuscules, sans accent, ponctuation en espaces) */
    private const TITRES = [
        'mandat_gestion' => ['mandat de gestion', 'mandat de gerance', 'mandat d administration de biens', 'mandat de gestion locative', 'mandat d administrer'],
        'avenant_mandat' => ['avenant (?:n \d+ )?au mandat', 'avenant (?:au )?mandat'],
        'bail' => ['contrat de location', 'bail d habitation', 'bail commercial', 'bail professionnel', 'contrat de bail', 'bail de location'],
        'avenant_bail' => ['avenant (?:n \d+ )?(?:au|du) (?:contrat de )?(?:bail|location)', 'avenant au contrat de location'],
        'diagnostic_dpe' => ['diagnostic de performance energetique'],
        'diagnostic_erp' => ['etat des risques'],
        'diagnostic_amiante' => ['amiante'],
        'diagnostic_plomb' => ['constat de risque d exposition au plomb', 'exposition au plomb'],
        'diagnostic_gaz' => ['installation interieure de gaz', 'etat de l installation (?:interieure )?de gaz'],
        'diagnostic_electricite' => ['installation interieure d electricite', 'etat de l installation (?:interieure )?d electricite'],
        'diagnostic_carrez' => ['loi carrez', 'superficie privative', 'mesurage', 'attestation de surface'],
        'diagnostic_boutin' => ['loi boutin', 'surface habitable'],
        'diagnostic_merule' => ['merule'],
        'taxe_fonciere' => ['taxes? foncieres?'],
        'rib' => ['releve d identite bancaire', 'iban'],
        'cni' => ['carte nationale d identite', 'passeport', 'passport'],
        'kbis' => ['extrait k ?bis', 'extrait d immatriculation', 'registre du commerce et des societes'],
        'statuts_societe' => ['statuts'],
        'acte_propriete' => ['acte de vente', 'attestation de propriete', 'attestation immobiliere', 'titre de propriete', 'acte notarie'],
        'pno' => ['proprietaire non occupant'],
        'etat_lieux_entree' => ['etat des lieux'],
        'cautionnement' => ['cautionnement', 'caution solidaire'],
        'gli' => ['garantie (?:des )?loyers impayes'],
        'visale' => ['visale'],
        'attestation_assurance' => ['attestation d assurance', 'assurance habitation', 'multirisque habitation'],
    ];

    /** Les mots d'adresse ou de décor qui ne distinguent rien. */
    private const BANALS = ['rue', 'avenue', 'boulevard', 'chemin', 'route', 'place', 'allee', 'impasse', 'cours', 'residence', 'batiment', 'appartement', 'appart', 'studio', 'maison',
        'local', 'lot', 'etage', 'porte', 'saint', 'sainte', 'france', 'riom', 'chamalieres', 'clermont', 'ferrand', 'immobilier', 'immobiliere', 'regie', 'agence', 'immeuble',
        'locataire', 'proprietaire', 'commercial', 'garage', 'cave', 'parking', 'terrain'];

    public static function typeEcrit(string $type, string $texteNormalise): bool
    {
        foreach (self::TITRES[$type] ?? [] as $re) {
            if (preg_match('/(?<![a-z0-9])' . $re . '(?![a-z0-9])/', $texteNormalise) === 1) {
                return true;
            }
        }

        return false;
    }

    /** Les mots qui distinguent une cible (nom d'une personne, adresse d'un lot). @param list<string> $ecartes @return list<string> */
    public static function motsDistinctifs(string $libelle, array $ecartes = []): array
    {
        return array_values(array_filter(PiecesAuto::mots($libelle), static fn (string $m): bool => strlen($m) >= 4 && !in_array($m, self::BANALS, true) && !in_array($m, $ecartes, true)));
    }

    /**
     * La cible est-elle citée ? Une personne : un de ses mots distinctifs, en mot entier. Un lieu : DEUX mots distinctifs, ou son seul mot avec son numéro.
     *
     * @param array{libelle:string,lieu:bool} $cible @param list<string> $ecartes
     */
    public static function citee(array $cible, string $texteNormalise, array $ecartes = []): bool
    {
        $mots = self::motsDistinctifs($cible['libelle'], $ecartes);
        $trouves = array_values(array_filter($mots, static fn (string $m): bool => preg_match('/(?<![a-z0-9])' . preg_quote($m, '/') . '(?![a-z0-9])/', $texteNormalise) === 1));
        if ($trouves === []) {
            return false;
        }
        if (!$cible['lieu'] || count($trouves) >= 2) {
            return true;
        }
        if (count($mots) === 1 && preg_match('/(?<!\d)(\d{1,4})\s+(?:bis\s+)?(?:rue|avenue|boulevard|chemin|route|place|allee|impasse|cours)\b/', PiecesAuto::normaliser($cible['libelle']), $n) === 1) {
            return preg_match('/(?<!\d)' . $n[1] . '(?!\d).{0,60}?(?<![a-z])' . preg_quote($trouves[0], '/') . '(?![a-z])/', $texteNormalise) === 1;
        }

        return false;
    }

    /**
     * @param list<array{cle:string,libelle:string,lieu:bool}> $cibles les destinations possibles
     * @param list<string> $ecartes les mots de l'agence : « EMERY » figure sur tous nos documents
     * @return array{verdict:string,cible:?string,raisons:list<string>,date:?string}
     */
    public static function juger(string $type, string $texte, array $cibles, array $ecartes = []): array
    {
        $n = PiecesAuto::normaliser($texte);
        if (mb_strlen($n) < 40) {
            return ['verdict' => 'non', 'cible' => null, 'raisons' => ['document illisible à la lecture'], 'date' => null];
        }
        if (!self::typeEcrit($type, $n)) {
            return ['verdict' => 'non', 'cible' => null, 'raisons' => ['le type annoncé par le nom n’est pas retrouvé dans les pages lues'], 'date' => null];
        }
        $raisons = ['type retrouvé dans le document'];
        $citees = array_values(array_filter($cibles, static fn (array $c): bool => self::citee($c, $n, $ecartes)));
        $cible = null;
        $verdict = 'a_verifier';
        if (count($citees) === 1) {
            $cible = $citees[0]['cle'];
            $verdict = 'confirme';
            $raisons[] = ($citees[0]['lieu'] ? 'adresse retrouvée : ' : 'nom retrouvé : ') . $citees[0]['libelle'];
        } elseif ($citees === [] && count($cibles) === 1) {
            $cible = $cibles[0]['cle'];
            $raisons[] = 'ni le nom ni l’adresse de « ' . $cibles[0]['libelle'] . ' » n’ont été retrouvés';
        } else {
            $raisons[] = 'plusieurs destinations possibles : à classer à la main';
        }
        // ⚠️ UNE PIÈCE DE LOCATAIRE demande son nom DANS le document, ou à défaut sur son dossier : sinon elle peut être celle d'un ancien locataire
        foreach ($cibles as $c) {
            if ($c['cle'] === $cible && array_key_exists('au_chemin', $c) && !self::citee($c, $n, $ecartes) && !$c['au_chemin']) {
                return ['verdict' => 'non', 'cible' => null, 'raisons' => ['type retrouvé dans le document', 'le nom du locataire en place n’est ni dans le document ni sur son dossier'], 'date' => self::date($texte)];
            }
        }
        if (in_array($type, self::SIGNES, true)) {
            $raisons[] = 'signature à vérifier à l’écran';
        }

        $date = self::date($texte);
        $refus = self::refus($type, $verdict, $date);
        if ($refus !== null) {
            return ['verdict' => 'non', 'cible' => null, 'raisons' => ['type retrouvé dans le document', $refus], 'date' => $date];
        }

        return ['verdict' => $verdict, 'cible' => $cible, 'raisons' => $raisons, 'date' => $date];
    }

    /** La date du document, SEULEMENT quand le texte la désigne (« fait à …, le », « établi le », « date de visite ») ; sinon rien. */
    public static function date(string $texte): ?string
    {
        $t = mb_strtolower($texte, 'UTF-8');
        if (preg_match('/(?:fait\s+à[^\n]{0,40}?\ble|établi\s+le|date\s+d[eu]\s+(?:la\s+)?(?:visite|rapport|repérage|réalisation|établissement)\s*:?)\s*:?\s*(\d{1,2})\s*[\/.-]\s*(\d{1,2})\s*[\/.-]\s*(20\d{2}|19\d{2})/u', $t, $m) !== 1) {
            return null;
        }
        [$j, $mo, $a] = [(int) $m[1], (int) $m[2], (int) $m[3]];

        return checkdate($mo, $j, $a) && $a >= 1980 && sprintf('%04d-%02d-%02d', $a, $mo, $j) <= date('Y-m-d') ? sprintf('%04d-%02d-%02d', $a, $mo, $j) : null;
    }
}
