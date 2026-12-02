<?php
declare(strict_types=1);

namespace Mbi\Ged;

use Mbi\Acces\Identite;

/**
 * ═══════════════════════════════════════════════════════════════════════════
 *  LA RECHERCHE AUTOMATIQUE — des FICHIERS DU DRIVE que l'on PROPOSE pour les pièces manquantes (24/11/2026, étape 5)
 * ═══════════════════════════════════════════════════════════════════════════
 *
 * Emmanuel : « un bouton qui commence à faire la recherche pour un propriétaire et son patrimoine et remplir automatiquement ».
 *
 * ⚠️ ELLE PROPOSE, ELLE N'ENREGISTRE JAMAIS. Le résultat est une liste de propositions (un fichier, une pièce, un type, une date lue au nom si elle y est) ;
 *    chacune est validée à la main dans le panneau de la pièce (« Déposer »). Une erreur de classement en GED se corrige mal : la décision reste à la personne.
 * ⚠️ ELLE NE LIT QUE LES NOMS (de fichiers et de dossiers), jamais le contenu : un nom qui ne dit rien n'est pas deviné — le fichier est rendu parmi
 *    ceux « à classer à la main », sans type proposé.
 * ⚠️ OÙ CHERCHER : le DOSSIER DU PROPRIÉTAIRE s'il existe à la racine de gestion de son agence (Chaponost : un dossier par propriétaire) ; sinon une
 *    recherche de son nom sous cette racine (Lyon : un dossier par rubrique). Jamais en dehors de la racine de l'agence du compte.
 * ⚠️ OÙ PROPOSER : une pièce du propriétaire sur lui ; une pièce d'un LOCATAIRE seulement si son nom figure dans le nom du fichier ou s'il n'y en a qu'un ;
 *    une pièce d'un BIEN ou d'un IMMEUBLE seulement s'il n'y en a qu'un. Sinon : « à classer à la main » — jamais « le premier trouvé ».
 * ⚠️ SEULES LES PIÈCES QUI MANQUENT (ou à revoir) REÇOIVENT UNE PROPOSITION, sauf les pièces à plusieurs documents.
 * ⚠️ LECTURE SEULE : rien n'est écrit, ni dans OneDrive ni en GED.
 */
final class PiecesAuto
{
    /** Les fichiers parcourus au plus, et les propositions rendues au plus. */
    public const FICHIERS_MAX = 300;
    public const PROFONDEUR_MAX = 3;

    /** Les mots qui ne désignent pas une personne dans un nom de dossier ou de propriétaire. */
    private const MOTS_VIDES = ['m', 'mr', 'mme', 'mlle', 'melle', 'monsieur', 'madame', 'mademoiselle', 'et', 'ou', 'de', 'du', 'des', 'la', 'le', 'les',
                                'sci', 'sarl', 'eurl', 'sas', 'sasu', 'snc', 'scpi', 'association', 'asso', 'epoux', 'epouse', 'consorts', 'indivision',
                                'famille', 'succession', 'hoirs', 'copropriete', 'syndicat'];

    /**
     * LES RÈGLES : [expression sur le nom normalisé, famille, clé de la pièce, type du glossaire], de la plus précise à la moins précise.
     * Le nom est normalisé : minuscules, sans accent, ponctuation en espaces.
     */
    public const REGLES = [
        ['/\bavenant\b.*\bmandat\b|\bmandat\b.*\bavenant\b/', 'proprietaire', 'avenant', 'avenant_mandat'],
        ['/\bavenant\b/', 'locataire', 'avenant', 'avenant_bail'],
        ['/\bmandat\b/', 'proprietaire', 'mandat', 'mandat_gestion'],
        ['/\b(rib|iban)\b|releve d identite bancaire/', 'proprietaire', 'rib', 'rib'],
        ['/\bkbis\b/', 'proprietaire', 'identite', 'kbis'],
        ['/\bstatuts?\b/', 'proprietaire', 'statuts', 'statuts_societe'],
        ['/\b(cni|passeport)\b|carte d identite|piece d identite|carte nationale/', 'proprietaire', 'identite', 'cni'],
        ['/titre de propriete|acte d achat|acte de vente|acte notarie|attestation de propriete|attestation propriete|matrice cadastrale/', 'immeuble', 'titre', 'acte_propriete'],
        ['/taxe fonciere|\btf\b|numeros? fiscaux?/', 'lot', 'tf', 'taxe_fonciere'],
        ['/\bcrg\b|compte rendu de gestion/', 'proprietaire', 'crg', 'crg'],
        ['/\bpno\b|proprietaire non occupant/', 'immeuble', 'pno', 'pno'],
        ['/\bdpe\b|diagnostic de performance/', 'lot', 'dpe', 'diagnostic_dpe'],
        ['/\berp\b|etat des risques/', 'lot', 'erp', 'diagnostic_erp'],
        ['/\b(plomb|crep)\b/', 'lot', 'plomb', 'diagnostic_plomb'],
        ['/\bamiante\b/', 'lot', 'amiante', 'diagnostic_amiante'],
        ['/\bcarrez\b/', 'lot', 'surface', 'diagnostic_carrez'],
        ['/\bboutin\b/', 'lot', 'surface', 'diagnostic_boutin'],
        ['/mesurage|attestation de surface|loi carrez/', 'lot', 'surface', 'diagnostic_carrez'],
        ['/\bgaz\b/', 'lot', 'gaz', 'diagnostic_gaz'],
        ['/\b(merule|merulle)\b/', 'lot', 'diagnostics', 'diagnostic_merule'],
        ['/\b(electricite|electrique|elec)\b/', 'lot', 'elec', 'diagnostic_electricite'],
        ['/etat des lieux|\bedl\b|\bedle\b/', 'locataire', 'edl', 'etat_lieux_entree'],
        ['/\bcaution(nement)?\b/', 'locataire', 'caution', 'cautionnement'],
        ['/\bgli\b|garantie loyers? impayes?/', 'locataire', 'gli', 'gli'],
        ['/\bvisale\b/', 'locataire', 'visale', 'visale'],
        ['/regularisation|regul charges|decompte de charges/', 'locataire', 'regul', 'regul_charges_locatives'],
        ['/revision (de )?loyer|\birl\b|indexation/', 'locataire', 'revision', 'revision_loyer'],
        ['/releve de compte/', 'locataire', 'releve', 'releve_compte_locataire'],
        ['/attestation (d )?assurance|assurance habitation|\bmrh\b/', 'locataire', 'assurance', 'attestation_assurance'],
        ['/\bbail\b|contrat de location/', 'locataire', 'bail', 'bail'],
        ['/\bphotos?\b/', 'lot', 'photos', 'photo'],
    ];

    /** Un nom sans accent, en minuscules, la ponctuation en espaces. */
    public static function normaliser(string $s): string
    {
        $s = mb_strtolower($s, 'UTF-8');
        $s = strtr($s, ['à' => 'a', 'â' => 'a', 'ä' => 'a', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e', 'î' => 'i', 'ï' => 'i', 'ô' => 'o', 'ö' => 'o',
                        'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ç' => 'c', 'œ' => 'oe', 'æ' => 'ae', '’' => ' ', '\'' => ' ']);

        return trim((string) preg_replace('/[^a-z0-9]+/', ' ', $s));
    }

    /** @return list<string> les mots qui désignent une personne */
    public static function mots(string $s): array
    {
        $out = [];
        foreach (explode(' ', self::normaliser($s)) as $m) {
            if (strlen($m) >= 2 && !in_array($m, self::MOTS_VIDES, true) && !ctype_digit($m)) {
                $out[$m] = $m;
            }
        }

        return array_values($out);
    }

    /**
     * La pièce que ce nom de fichier désigne, ou null (rien n'est deviné).
     *
     * @return array{0:string,1:string,2:string}|null [famille, clé, type]
     */
    public static function deviner(string $nomFichier): ?array
    {
        $n = self::normaliser(pathinfo($nomFichier, PATHINFO_FILENAME));
        // un DEVIS ou une FACTURE n'est jamais la pièce qu'il évoque (« devis élec » n'est pas un diagnostic électricité) : rien n'est deviné, le fichier reste « à classer »
        if (preg_match('/(?<![a-z0-9])(devis|facture|factures)(?![a-z0-9])/', $n) === 1) {
            return null;
        }
        // un état des lieux de SORTIE n'est pas l'état des lieux d'ENTRÉE (« EDLS », « EDL-S ») ; s'il annonce aussi une entrée, la lecture départage
        if (preg_match('/\bedls\b|\bedl s\b|(?:\bedl|etat des lieux)(?: de)? sortie\b/', $n) === 1 && preg_match('/entree|\bedle\b|\bedl e\b/', $n) !== 1) {
            return null;
        }
        foreach (self::REGLES as [$re, $famille, $cle, $type]) {
            if (preg_match($re, $n) === 1) {
                return [$famille, $cle, $type];
            }
        }

        return null;
    }

    /** La date lue au NOM du fichier (AAAA-MM-JJ, JJ-MM-AAAA, AAAAMMJJ), ou null — jamais devinée. */
    public static function date(string $nomFichier): ?string
    {
        $n = pathinfo($nomFichier, PATHINFO_FILENAME);
        $ok = static fn (int $a, int $m, int $j): ?string => checkdate($m, $j, $a) && $a >= 1990 && $a <= (int) date('Y') + 1 ? sprintf('%04d-%02d-%02d', $a, $m, $j) : null;
        if (preg_match('/(?<!\d)(20\d{2})[-_. ]?(\d{2})[-_. ]?(\d{2})(?!\d)/', $n, $x) === 1 && ($d = $ok((int) $x[1], (int) $x[2], (int) $x[3])) !== null) {
            return $d;
        }
        if (preg_match('/(?<!\d)(\d{2})[-_. ](\d{2})[-_. ](20\d{2})(?!\d)/', $n, $x) === 1 && ($d = $ok((int) $x[3], (int) $x[2], (int) $x[1])) !== null) {
            return $d;
        }

        return null;
    }

    /**
     * Le dossier du propriétaire parmi les dossiers de la racine : ses mots sont ceux du dossier (ou l'inverse), au moins un mot de 4 lettres en commun.
     *
     * @param list<array{id:string,name:string,dossier:bool}> $enfants
     * @return list<array{id:string,name:string}> les meilleurs (même score), vide si aucun
     */
    public static function dossiersDuProprietaire(string $nomProprietaire, array $enfants): array
    {
        $moi = self::mots($nomProprietaire);
        $meilleur = 0;
        $trouves = [];
        foreach ($enfants as $e) {
            if (!$e['dossier']) {
                continue;
            }
            $lui = self::mots($e['name']);
            $commun = array_values(array_intersect($moi, $lui));
            $long = array_filter($commun, static fn (string $m): bool => strlen($m) >= 4);
            // les mots du dossier sont tous ceux du propriétaire, ou l'inverse (comparés SANS leurs clés : `array_intersect` garde celles du premier tableau)
            $inclus = $lui !== [] && count($commun) === count($lui) || $moi !== [] && count($commun) === count($moi);
            if ($long === [] || !$inclus) {
                continue;
            }
            $score = count($commun);
            if ($score > $meilleur) {
                $meilleur = $score;
                $trouves = [];
            }
            if ($score === $meilleur) {
                $trouves[] = ['id' => $e['id'], 'name' => $e['name']];
            }
        }

        // à score égal : le dossier sans numéro devant (« BASIE » avant « 01 - BASIE »), puis le nom le plus court
        usort($trouves, static fn (array $x, array $y): int => [ctype_digit(substr($x['name'], 0, 1)) ? 1 : 0, strlen($x['name'])]
            <=> [ctype_digit(substr($y['name'], 0, 1)) ? 1 : 0, strlen($y['name'])]);

        return $trouves;
    }

    /**
     * Les propositions pour un propriétaire.
     *
     * @return array{source:string,mode:string,dossiers:list<string>,fichiers:int,propositions:list<array<string,mixed>>,a_classer:list<array<string,mixed>>,tronque:bool}
     */
    public static function proposer(Identite $moi, int $idCompte): array
    {
        $source = DriveGestion::sourceDuCompte($moi, $idCompte);
        if ($source === null) {
            throw new \InvalidArgumentException('Aucun drive de gestion n’est relié à l’agence de ce propriétaire.');
        }
        $dossier = PiecesGestion::pour($moi, $idCompte);
        if ($dossier === null) {
            throw new \InvalidArgumentException('Propriétaire introuvable ou sans gestion en cours.');
        }
        $racine = DriveGestion::racineId($source['chemin']);
        $nom = (string) $dossier['proprietaire']['nom'];

        // ── où chercher ───────────────────────────────────────────────────
        $fichiers = [];
        $tronque = false;
        $dossierTrouve = DriveGestion::dossierDuProprietaire($nom, $racine);
        $dossiersVus = $dossierTrouve === null ? [] : [['id' => $dossierTrouve['id'], 'name' => $dossierTrouve['nom']]];
        $mode = $dossiersVus === [] ? 'recherche' : 'dossier';
        if ($mode === 'dossier') {
            foreach ($dossiersVus as $d) {
                self::parcourir($d['id'], 1, $fichiers, $tronque);
            }
        } else {
            // les mots du NOM du propriétaire, hors ceux de l'agence (« EMERY » désigne ici la régie autant que la personne), le plus long d'abord
            $utiles = array_values(array_diff(self::mots($nom), self::mots($source['agence'])));
            $utiles = $utiles === [] ? self::mots($nom) : $utiles;
            usort($utiles, static fn (string $a, string $b): int => strlen($b) <=> strlen($a));
            foreach (array_slice($utiles, 0, 1) as $mot) {
                if (strlen($mot) < 4) {
                    continue;
                }
                [$c, $r] = DriveSyndic::graphJson(DriveSyndic::graphBase() . '/items/' . rawurlencode($racine) . '/search(q=\'' . rawurlencode($mot) . '\')'
                    . '?$top=100&$select=id,name,folder,size');
                foreach ($c === 200 ? (array) ($r['value'] ?? []) : [] as $e) {
                    if (!isset($e['folder']) && count($fichiers) < self::FICHIERS_MAX) {
                        $fichiers[(string) $e['id']] = ['id' => (string) $e['id'], 'name' => (string) $e['name']];
                    }
                }
                break;   // le premier mot assez long (le nom de famille, d'ordinaire) : une recherche, pas trois
            }
        }

        // ── les cibles possibles ──────────────────────────────────────────
        $immeubles = $dossier['immeubles'];
        $biens = $dossier['biens'];
        $locataires = [];
        foreach ($biens as $b) {
            foreach ($b['locataires'] as $l) {
                $locataires[] = $l;
            }
        }

        $propositions = [];
        $aClasser = [];
        foreach ($fichiers as $f) {
            if (preg_match('/^(~\$|\.)|thumbs\.db$|\.tmp$/i', $f['name']) === 1) {
                continue;
            }
            $devine = self::deviner($f['name']);
            if ($devine === null) {
                $aClasser[] = ['item' => $f['id'], 'nom' => $f['name'], 'type' => null];
                continue;
            }
            [$famille, $cle, $type] = $devine;
            $bloc = self::cible($famille, $f['name'], $dossier['proprietaire'], $immeubles, $biens, $locataires);
            $spec = $bloc === null ? null : PiecesGestion::depot((string) $bloc['famille'], $cle);
            if ($bloc === null || $spec === null || !isset($spec[1][$type])) {
                $aClasser[] = ['item' => $f['id'], 'nom' => $f['name'], 'type' => $type, 'pourquoi' => 'destination à choisir'];
                continue;
            }
            // seule une pièce qui manque (ou à revoir), ou à plusieurs documents, reçoit une proposition
            $piece = null;
            foreach ($bloc['pieces'] as $p) {
                if ($p['cle'] === $cle) {
                    $piece = $p;
                }
            }
            if ($piece !== null && $piece['etat'] === 'valides' && !$piece['multiple']) {
                continue;
            }
            $id = (int) ($bloc['ancres'][$spec[0]] ?? 0);
            if ($id <= 0) {
                continue;
            }
            $propositions[] = ['item' => $f['id'], 'nom' => $f['name'], 'famille' => (string) $bloc['famille'], 'cle' => $cle, 'id' => $id, 'type' => $type,
                               'date' => self::date($f['name']), 'cible' => (string) $bloc['nom'], 'piece' => $piece['libelle'] ?? $cle];
        }

        return ['source' => $source['libelle'], 'mode' => $mode, 'dossiers' => array_map(static fn (array $d): string => $d['name'], $dossiersVus),
                'fichiers' => count($fichiers), 'propositions' => $propositions, 'a_classer' => array_slice($aClasser, 0, 80), 'tronque' => $tronque];
    }

    /**
     * Le bloc (entité) qui reçoit une pièce de cette famille, ou null s'il n'est pas UNIQUE : jamais « le premier trouvé ».
     *
     * @param array<string,mixed> $proprietaire
     * @param list<array<string,mixed>> $immeubles
     * @param list<array<string,mixed>> $biens
     * @param list<array<string,mixed>> $locataires
     * @return array<string,mixed>|null
     */
    private static function cible(string $famille, string $nomFichier, array $proprietaire, array $immeubles, array $biens, array $locataires): ?array
    {
        if ($famille === 'proprietaire') {
            return $proprietaire;
        }
        if ($famille === 'immeuble') {
            return count($immeubles) === 1 ? $immeubles[0] : null;
        }
        if ($famille === 'lot') {
            // un diagnostic ne se range que sur un LOCAL : les annexes (cave, garage, parking…) n'en attendent pas
            $locaux = array_values(array_filter($biens, static fn (array $b): bool => !empty($b['local'])));
            if (count($locaux) === 1) {
                return $locaux[0];
            }
            // plusieurs locaux : celui dont le nom ou l'adresse figure dans le nom du fichier, s'il est UN SEUL — sinon rien, jamais « le premier »
            $mots = self::mots(pathinfo($nomFichier, PATHINFO_FILENAME));
            $cites = array_values(array_filter($locaux, static function (array $b) use ($mots): bool {
                $communs = array_filter(array_intersect($mots, self::mots((string) $b['nom'] . ' ' . (string) $b['sous_titre'])), static fn (string $m): bool => strlen($m) >= 4);
                return $communs !== [];
            }));

            return count($cites) === 1 ? $cites[0] : null;
        }
        // locataire : son nom dans le nom du fichier, sinon l'unique locataire
        $mots = self::mots(pathinfo($nomFichier, PATHINFO_FILENAME));
        $cites = [];
        foreach ($locataires as $l) {
            $communs = array_filter(array_intersect($mots, self::mots((string) $l['nom'])), static fn (string $m): bool => strlen($m) >= 4);
            if ($communs !== []) {
                $cites[] = $l;
            }
        }
        if (count($cites) === 1) {
            return $cites[0];
        }

        return count($locataires) === 1 ? $locataires[0] : null;
    }

    /**
     * Les fichiers d'un dossier et de ses sous-dossiers (profondeur et nombre bornés).
     *
     * @param array<string,array{id:string,name:string}> $fichiers
     */
    private static function parcourir(string $dossierId, int $profondeur, array &$fichiers, bool &$tronque): void
    {
        foreach (DriveSyndic::enfants($dossierId) as $e) {
            if (count($fichiers) >= self::FICHIERS_MAX) {
                $tronque = true;
                return;
            }
            if ($e['dossier']) {
                if ($profondeur < self::PROFONDEUR_MAX) {
                    self::parcourir($e['id'], $profondeur + 1, $fichiers, $tronque);
                }
            } else {
                $fichiers[$e['id']] = ['id' => $e['id'], 'name' => $e['name']];
            }
        }
    }
}
