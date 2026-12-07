<?php
declare(strict_types=1);

namespace Mbi\Ged;

use Mbi\Acces\Identite;
use Mbi\Acces\Lecture;
use Mbi\Ui\GedDepot;

/**
 * ═══════════════════════════════════════════════════════════════════════════
 *  LES PIÈCES DE GESTION D'UN PROPRIÉTAIRE ET DE SON PATRIMOINE — la page « Compléter les dossiers » (24/11/2026)
 * ═══════════════════════════════════════════════════════════════════════════
 *
 * Emmanuel : « remplir les dossiers propriétaires, immeubles, biens, baux et locataires en gestion : à gauche les entités et les pièces obligatoires,
 * des boutons de type de document ; le bouton devient vert quand le document est enregistré ; plusieurs documents possibles pour un même type ».
 *
 * ⚠️ UNE SEULE LISTE, UNE SEULE RÈGLE : `Remplissage::PIECES` (comptées) et `Remplissage::SUIVIES` (montrées, jamais comptées). Cette classe ne juge
 *    rien : elle range les OBJETS du patrimoine d'un compte (propriétaire, immeubles, lots, locataires en place) et laisse `Remplissage::pieces` rendre
 *    l'état de chaque pièce — le même que le tableau de bord de la GED.
 * ⚠️ UN PROPRIÉTAIRE = UN COMPTE MANDANT (`mandants.id`) en gestion : ses mandats de gestion en cours, ses lots non vendus, leurs immeubles, les
 *    baux en cours de ces lots et les occupants en cours de ces baux. Un locataire sans bail en cours n'est pas montré.
 * ⚠️ RIEN N'EST STOCKÉ, RIEN N'EST ÉCRIT : un constat du jour, par la façade (le périmètre de la personne s'applique). L'étape 1 est en LECTURE SEULE.
 */
final class PiecesGestion
{
    /**
     * OÙ ET COMMENT SE DÉPOSE CHAQUE PIÈCE (24/11/2026, étape 3) : `[ancrage, [type du glossaire => libellé du bouton]]`.
     * ⚠️ L'ANCRAGE ET LES TYPES SE LISENT ICI, JAMAIS DANS LA REQUÊTE : le navigateur ne donne que l'identifiant de l'objet ; le type de document doit
     *    être l'un de ceux de la pièce. Les liens (bail, lot, immeuble, mandat, agence) et le NOM sont calculés par `GedDepot::deposer`, comme partout.
     * ⚠️ Les pièces d'une PERSONNE (identité, domicile, revenus, impôts) s'ancrent sur le TIERS ; celles du ménage et du bail sur l'OCCUPATION
     *    (un lien au seul bail ne prouve rien d'un ménage — `Remplissage`) ; le bail lui-même reçoit son lien de la cascade.
     */
    public const DEPOT = [
        'proprietaire' => [
            'mandat'    => ['MANDANT', ['mandat_gestion' => 'Mandat de gestion']],
            'identite'  => ['MANDANT', ['cni' => 'Pièce d’identité', 'kbis' => 'Kbis']],
            'rib'       => ['MANDANT', ['rib' => 'RIB']],
            'crg'       => ['MANDANT', ['crg' => 'Compte rendu de gestion']],
            'avenant'   => ['MANDANT', ['avenant_mandat' => 'Avenant au mandat']],
            'statuts'   => ['MANDANT', ['statuts_societe' => 'Statuts de la société']],
        ],
        'immeuble' => [
            'titre'     => ['IMMEUBLE', ['acte_propriete' => 'Titre de propriété']],
            'pno'       => ['IMMEUBLE', ['pno' => 'Assurance PNO']],
        ],
        'lot' => [
            'dpe'       => ['BIEN', ['diagnostic_dpe' => 'DPE']],
            'erp'       => ['BIEN', ['diagnostic_erp' => 'État des risques']],
            'plomb'     => ['BIEN', ['diagnostic_plomb' => 'Diagnostic plomb']],
            'amiante'   => ['BIEN', ['diagnostic_amiante' => 'Diagnostic amiante']],
            'surface'   => ['BIEN', ['diagnostic_carrez' => 'Mesurage Carrez', 'diagnostic_boutin' => 'Mesurage Boutin']],
            'photos'    => ['BIEN', ['photo' => 'Photo']],
            'tf'        => ['BIEN', ['taxe_fonciere' => 'Avis de taxe foncière']],
            'gaz'       => ['BIEN', ['diagnostic_gaz' => 'Diagnostic gaz']],
            'elec'      => ['BIEN', ['diagnostic_electricite' => 'Diagnostic électricité']],
            'factures'  => ['BIEN', ['facture' => 'Facture']],
        ],
        'locataire' => [
            'bail'      => ['OCCUPATION', ['bail' => 'Bail']],
            'edl'       => ['OCCUPATION', ['etat_lieux_entree' => 'État des lieux d’entrée']],
            'assurance' => ['OCCUPATION', ['attestation_assurance' => 'Attestation d’assurance']],
            'identite'  => ['TIERS', ['cni' => 'Pièce d’identité']],
            'domicile'  => ['TIERS', ['justif_domicile' => 'Justificatif de domicile']],
            'revenus'   => ['TIERS', ['bulletin_paie' => 'Bulletin de paie']],
            'impots'    => ['TIERS', ['avis_imposition' => 'Avis d’imposition']],
            'releve'    => ['OCCUPATION', ['releve_compte_locataire' => 'Relevé de compte locataire']],
            'avenant'   => ['OCCUPATION', ['avenant_bail' => 'Avenant au bail']],
            'caution'   => ['OCCUPATION', ['cautionnement' => 'Acte de cautionnement']],
            'gli'       => ['OCCUPATION', ['gli' => 'GLI']],
            'visale'    => ['OCCUPATION', ['visale' => 'Visale']],
            'preavis'   => ['OCCUPATION', ['conge' => 'Préavis de départ']],
            'dossier'   => ['OCCUPATION', ['dossier_locataire' => 'Dossier de candidature']],
            'regul'     => ['OCCUPATION', ['regul_charges_locatives' => 'Régularisation de charges']],
            'revision'  => ['OCCUPATION', ['revision_loyer' => 'Révision de loyer']],
            'garantie_depot' => ['OCCUPATION', ['justif_depot_garantie' => 'Justificatif du dépôt de garantie']],
        ],
    ];

    /**
     * LES DIAGNOSTICS D'UN LOGEMENT EN UN SEUL BOUTON (Emmanuel, 24/11/2026 : « je les dépose tous dans un seul diag et tu les répartis dans les bons types »).
     * `DIAG_CLES` : les pièces de diagnostic du lot (comptées ou suivies) que la page REGROUPE ; `DIAGNOSTICS` : type du glossaire → [libellé, mots du nom de fichier qui le désignent].
     * ⚠️ LE TYPE SE LIT AU NOM DU FICHIER, jamais deviné : un nom qui ne désigne AUCUN type (ou en désigne plusieurs) ouvre le choix du type — liste déroulante — avant tout dépôt.
     */
    public const DIAG_CLES = ['dpe', 'erp', 'plomb', 'amiante', 'surface', 'gaz', 'elec', 'autres_diag'];

    public const DIAGNOSTICS = [
        'diagnostic_dpe'           => ['DPE', ['dpe', 'performance energetique', 'diagnostic de performance']],
        'diagnostic_erp'           => ['État des risques (ERP)', ['erp', 'etat des risques', 'risques et pollutions']],
        'diagnostic_amiante'       => ['Amiante', ['amiante', 'dta', 'dapp']],
        'diagnostic_plomb'         => ['Plomb', ['plomb', 'crep']],
        'diagnostic_gaz'           => ['Gaz', ['gaz']],
        'diagnostic_electricite'   => ['Électricité', ['electricite', 'electrique', 'installation electrique']],
        'diagnostic_carrez'        => ['Mesurage Carrez', ['carrez', 'mesurage', 'attestation de surface']],
        'diagnostic_boutin'        => ['Mesurage Boutin', ['boutin']],
        'diagnostic_termites'      => ['Termites', ['termite', 'termites', 'parasitaire']],
        'diagnostic_merule'        => ['Mérule', ['merule', 'merulle', 'champignon lignivore']],
        'diagnostic_assainissement' => ['Assainissement', ['assainissement', 'spanc']],
        'diagnostic_bruit'         => ['Nuisances sonores', ['bruit', 'nuisances sonores', 'sonore']],
    ];

    /** Les types déposables dans le bouton « Diagnostics » : ceux de `DIAGNOSTICS`, le dossier qui en regroupe plusieurs, et « autre diagnostic ». @return array<string,string> */
    public static function typesDiagnostics(): array
    {
        $t = [];
        foreach (self::DIAGNOSTICS as $code => [$lib]) {
            $t[$code] = $lib;
        }
        $t['dossier_diagnostics'] = 'Dossier de diagnostics (plusieurs en un)';
        $t['diagnostic'] = 'Autre diagnostic';

        return $t;
    }

    /** @return array{0:string,1:array<string,string>}|null l'ancrage et les types déposables de cette pièce ; null : pièce inconnue */
    public static function depot(string $famille, string $cle): ?array
    {
        if ($famille === 'lot' && $cle === 'diagnostics') {
            return ['BIEN', self::typesDiagnostics()];   // la pièce regroupée : tous les types de diagnostic, sur le lot
        }
        if ($famille === 'locataire_ajoute' && $cle === 'dossier') {
            return ['AJOUT', ['dossier_locataire' => 'Dossier de candidature']];   // un locataire ajouté sur la page (`Depot\Locataires`) : le dossier se range sur le LOT, au nom de la personne
        }

        return self::DEPOT[$famille][$cle] ?? null;
    }

    /**
     * DÉPOSER UNE PIÈCE (étape 3) : le fichier va en GED par `GedDepot::deposer` — le même chemin que la page « Déposer un document » : nom GED calculé,
     * liens en cascade, doublon refusé (même empreinte, même ancrage), un refus nomme sa cause et n'écrit rien.
     *
     * @param array<string,mixed> $fichier l'entrée de `$_FILES`
     * @return array{id:int,nom_fichier:string,liens:int}
     * @throws \InvalidArgumentException pièce inconnue, type refusé, date manquante ou refus du dépôt
     */
    public static function deposer(Identite $moi, string $famille, string $cle, int $idObjet, string $typeDoc, ?string $dateDoc, array $fichier, int $idAgence = 0, ?array $ajout = null): array
    {
        $spec = self::depot($famille, $cle);
        if ($spec === null || $idObjet <= 0 || !isset($spec[1][$typeDoc])) {
            throw new \InvalidArgumentException('Pièce ou type de document inconnu. Rien n’a été déposé.');
        }
        // ⚠️ UN LOCATAIRE AJOUTÉ n'a ni bail ni fiche dans MBI : son dossier est rangé sur le LOT (`$ajout['bien']`), le libellé porte son nom (deux candidats d'un même lot restent distincts)
        $ancrage = $ajout !== null ? 'BIEN' : $spec[0];
        $cible = $ajout !== null ? (int) $ajout['bien'] : $idObjet;
        $libelleAjout = $ajout !== null ? NomGed::libelleNorme(mb_substr((string) $ajout['nom'], 0, 40)) : null;
        // ⚠️ LA DATE EST FACULTATIVE (Emmanuel, 24/11/2026 : un fichier glissé part tout seul) : sans date, la pièce qui se périme est déposée « sans date » et reste « à revoir »
        //    (`Remplissage::jugement`) jusqu'à ce qu'elle soit datée dans sa fiche — une date inventée ferait passer pour à jour ce que personne n'a lu.
        // ⚠️ UN MÊME DOCUMENT NE SE CHARGE QU'UNE FOIS (Emmanuel, 24/11/2026 : « interdit de charger 2 fois le même »). La règle de `GedDepot` ne refuse que le même fichier sur le même élément ;
        //    ici, le MÊME CONTENU (empreinte sha256) déjà classé — sur n'importe quel élément que la personne peut lire — refuse le dépôt, en nommant le document qui existe.
        $sha = (string) @hash_file('sha256', (string) ($fichier['tmp_name'] ?? ''));
        if ($sha !== '') {
            foreach (Liste::parmi($moi, 'documents', 'sha256', [$sha]) as $existant) {
                $libelleExistant = trim((string) ($existant['libelle'] ?? '')) !== '' ? trim((string) $existant['libelle']) : NomGed::visible((string) $existant['nom_fichier']);
                throw new \InvalidArgumentException('Ce fichier est déjà classé : « ' . $libelleExistant . ' » (type ' . (string) ($existant['type_code'] ?? '?') . ', déposé le '
                    . substr((string) ($existant['created_at'] ?? ''), 8, 2) . '/' . substr((string) ($existant['created_at'] ?? ''), 5, 2) . '/' . substr((string) ($existant['created_at'] ?? ''), 0, 4)
                    . '). Un même document ne se charge qu’une fois. Rien n’a été déposé.');
            }
        }
        // « signé » : un bail, un avenant, un mandat, un cautionnement déposés ici sont les pièces signées ; l'axe n'existe que pour les types qui le portent
        $type = Lecture::ligne($moi, 'document_glossaire', ['code' => $typeDoc]);
        $axes = trim((string) ($type['axes_requis'] ?? ''));
        $engagement = str_contains($axes, 'engagement') ? 'FERME' : null;
        $date = $dateDoc !== null && trim($dateDoc) !== '' ? trim($dateDoc) : null;

        try {
            return GedDepot::deposer($moi, $ancrage, $cible, $typeDoc, $libelleAjout, $fichier, $idAgence, $date, null, $engagement);
        } catch (\DomainException $e) {
            // ⚠️ DEUX DOCUMENTS DIFFÉRENTS DE MÊME TYPE SUR LE MÊME ÉLÉMENT donnent le MÊME nom GED tant qu'aucun libellé ne les distingue (deux cautions, deux avenants, deux diagnostics) : `GedDepot` refuse
            //    alors « un document porte déjà ce nom » — un refus par le NOM, pas par le contenu (le contenu identique est refusé plus haut, par l'empreinte). On redépose UNE fois, le libellé tiré du
            //    nom d'origine du fichier ; si le nom collisionne encore, le refus est rendu tel quel.
            // Le libellé = le début du nom d'origine (lisible) + six signes de l'EMPREINTE du contenu (distinctif : le nom du libellé est tronqué dans le nom GED, deux fichiers aux noms voisins
            // — « … personne_physique » et « … personne_physique (1) » — ne se distingueraient plus ; deux contenus différents ont deux empreintes différentes).
            $debut = NomGed::libelleNorme(mb_substr(pathinfo((string) ($fichier['name'] ?? ''), PATHINFO_FILENAME), 0, 24));
            if ($debut === null || $sha === '' || !str_contains($e->getMessage(), 'porte déjà ce nom')) {
                throw $e;
            }
            $libelle = rtrim($libelleAjout !== null ? $libelleAjout . '-' . $debut : $debut, '-_ ') . '-' . strtoupper(substr($sha, 0, 6));

            return GedDepot::deposer($moi, $ancrage, $cible, $typeDoc, $libelle, $fichier, $idAgence, $date, null, $engagement);
        }
    }

    /**
     * @return array{compte:array<string,mixed>,proprietaire:array<string,mixed>,immeubles:list<array<string,mixed>>,
     *               biens:list<array<string,mixed>>,attendues:int,valides:int,pct:float}|null null : compte inconnu, hors périmètre ou sans gestion
     */
    public static function pour(Identite $moi, int $idMandant, ?Identite $existence = null): ?array
    {
        $m = Liste::parmi($moi, 'mandants', 'id', [$idMandant])[0] ?? null;
        if ($m === null || $m['date_fin'] !== null) {
            return null;
        }
        $mandats = [];
        foreach (Liste::parmi($moi, 'mandats', 'id_mandant', [$idMandant]) as $x) {
            if ((string) ($x['type_code'] ?? '') === 'gestion' && self::enCours($x)) {
                $mandats[] = 'MANDAT:' . (int) $x['id'];
            }
        }
        if ($mandats === []) {
            return null;
        }
        $idTiers = (int) ($m['id_tiers'] ?? 0);

        $biens = [];
        foreach (Liste::parmi($moi, 'biens', 'id_mandant', [$idMandant]) as $b) {
            if ($b['date_fin'] === null && empty($b['vendu'])) {
                $biens[(int) $b['id']] = $b;
            }
        }
        $idsImm = array_values(array_unique(array_filter(array_map(static fn (array $b): int => (int) ($b['id_immeuble'] ?? 0), $biens))));
        $immeubles = [];
        foreach (Liste::parmi($moi, 'immeubles', 'id', $idsImm) as $i) {
            if ($i['date_fin'] === null) {
                $immeubles[(int) $i['id']] = $i;
            }
        }

        // ── baux en cours, occupants en cours, noms ────────────────────────────
        $bauxDuLot = $bauxDeOcc = [];
        foreach (Liste::parmi($moi, 'baux', 'id_bien', array_keys($biens)) as $b) {
            if (self::enCours($b)) {
                $bauxDuLot[(int) $b['id_bien']][] = (int) $b['id'];
                if ($b['id_occupation'] !== null) {
                    $bauxDeOcc[(int) $b['id_occupation']][] = (int) $b['id'];
                }
            }
        }
        $occupants = [];
        foreach (Liste::parmi($moi, 'occupation_occupants', 'id_occupation', array_keys($bauxDeOcc)) as $o) {
            if (self::enCours($o) && $o['id_tiers'] !== null) {
                $occupants[(int) $o['id_occupation']][] = (int) $o['id_tiers'];
            }
        }
        $idsTiers = $idTiers > 0 ? [$idTiers] : [];
        foreach ($occupants as $ts) {
            $idsTiers = array_merge($idsTiers, $ts);
        }
        $noms = [];
        foreach (Liste::parmi($moi, 'tiers', 'id', array_values(array_unique($idsTiers))) as $t) {
            $noms[(int) $t['id']] = trim((string) $t['nom_affichage']);
        }

        // ── les documents, lus UNE fois pour toute la page ─────────────────────
        $tous = ['MANDANT:' . $idMandant];
        foreach ($mandats as $k) {
            $tous[] = $k;
        }
        if ($idTiers > 0) {
            $tous[] = 'TIERS:' . $idTiers;
        }
        foreach (array_keys($immeubles) as $idI) {
            $tous[] = 'IMMEUBLE:' . $idI;
        }
        foreach (array_keys($biens) as $idB) {
            $tous[] = 'BIEN:' . $idB;
            foreach ($bauxDuLot[$idB] ?? [] as $idBail) {
                $tous[] = 'BAIL:' . $idBail;
            }
        }
        foreach (array_keys($bauxDeOcc) as $idOcc) {
            $tous[] = 'OCCUPATION:' . $idOcc;
            foreach ($occupants[$idOcc] ?? [] as $idT) {
                $tous[] = 'TIERS:' . $idT;
            }
        }
        $docs = Remplissage::lecture($moi, $tous);
        // ⚠️ LES PIÈCES QUE LES DROITS DE LA PERSONNE CACHENT (mandat classé en métier « transaction », RIB et taxes foncières : espaces réservés) restaient « manquantes » alors que le document
        //    est classé et validé (retour de l'équipe, 07/12/2026). `$existence` ne sert qu'à savoir QU'IL EXISTE : les pièces concernées prennent l'état réel, leurs documents ne sont jamais nommés
        //    ni ouverts (`cache`).
        $masques = [];
        if ($existence !== null) {
            [$docs, $masques] = self::avecLesReserves($docs, Remplissage::lecture($existence, $tous), $biens, $immeubles, (int) ($m['id_tiers'] ?? 0), $idMandant, $existence);
        }
        // ── de quoi nommer chaque document du panneau : son libellé, sa date, son dépôt (UNE lecture pour toute la page) ──
        $ids = [];
        foreach ($docs['parType'] as $liste) {
            foreach ($liste as $d) {
                $ids[(int) $d['id']] = true;
            }
        }
        $meta = [];
        foreach (array_keys($masques) as $idCache) {
            $meta[$idCache] = ['nom' => 'Document classé (accès réservé)', 'depot' => '', 'cache' => true];
        }
        foreach ($ids === [] ? [] : Liste::documents($moi, array_values(array_diff(array_keys($ids), array_keys($masques)))) as $d) {
            $nom = trim((string) ($d['libelle'] ?? ''));
            $meta[(int) $d['id']] = [
                'nom'   => $nom !== '' ? $nom : NomGed::visible((string) $d['nom_fichier']),
                'depot' => substr((string) ($d['created_at'] ?? ''), 0, 10),
            ];
        }
        $bloc = static function (string $famille, array $objets, ?int $annee, array $tete) use ($moi, &$docs, $meta): array {
            $r = Remplissage::pieces($moi, $famille, $objets, $annee, $docs);
            $docs = $r['docs'];
            foreach ($r['pieces'] as &$piece) {
                // du plus récent au plus ancien : la pièce en place est la première
                usort($piece['documents'], static fn (array $a, array $b): int => [(string) $b['date'], $b['id']] <=> [(string) $a['date'], $a['id']]);
                foreach ($piece['documents'] as &$doc) {
                    $doc += ($meta[$doc['id']] ?? ['nom' => 'Document ' . $doc['id'], 'depot' => '']);
                }
                unset($doc);
            }
            unset($piece);
            $att = $val = 0;
            foreach ($r['pieces'] as $p) {
                if ($p['compte']) {
                    $att++;
                    $val += $p['etat'] === 'valides' ? 1 : 0;
                }
            }
            return $tete + ['famille' => $famille, 'pieces' => $r['pieces'], 'attendues' => $att, 'valides' => $val];
        };
        $annee = static function (?array $i): ?int {
            $a = $i === null ? 0 : (int) ($i['annee_construction'] ?? 0);
            return $a > 1000 ? $a : null;
        };

        $prop = $bloc('proprietaire', ['compte' => ['MANDANT:' . $idMandant], 'mandats' => $mandats, 'personne' => $idTiers > 0 ? ['TIERS:' . $idTiers] : []],
            null, ['nom' => trim((string) $m['libelle']) ?: ($noms[$idTiers] ?? 'Compte #' . $idMandant), 'sous_titre' => 'Propriétaire',
                   'url' => '/bailleurs/360?compte=' . $idMandant, 'ancres' => ['MANDANT' => $idMandant]]);

        $imms = [];
        foreach ($immeubles as $idI => $i) {
            $imms[] = $bloc('immeuble', ['immeuble' => ['IMMEUBLE:' . $idI]], $annee($i),
                ['nom' => trim((string) $i['nom']) ?: 'Immeuble #' . $idI, 'sous_titre' => 'Immeuble', 'url' => '/immeubles/360?id=' . $idI, 'ancres' => ['IMMEUBLE' => $idI]]);
        }

        $lots = [];
        foreach ($biens as $idB => $b) {
            $imm = $immeubles[(int) ($b['id_immeuble'] ?? 0)] ?? null;
            $local = in_array((string) ($b['nature_code'] ?? ''), Remplissage::LOCAUX, true);
            $baux = array_map(static fn (int $id): string => 'BAIL:' . $id, $bauxDuLot[$idB] ?? []);
            $lot = $bloc('lot', ['lot' => ['BIEN:' . $idB], 'baux' => $baux], $annee($imm),
                ['nom' => trim((string) $b['designation']) ?: 'Lot #' . $idB,
                 'sous_titre' => ($imm === null ? '' : trim((string) $imm['nom'])) . ($local ? '' : ' · annexe'),
                 'url' => '/immeubles/bien?id=' . $idB, 'ancres' => ['BIEN' => $idB]]);
            if (!$local) {
                // une annexe (cave, garage…) n'attend pas de diagnostics, comme dans la GED
                $lot['pieces'] = array_values(array_filter($lot['pieces'], static fn (array $p): bool => in_array($p['cle'], ['photos', 'tf'], true)));
                $lot['attendues'] = $lot['valides'] = 0;
                foreach ($lot['pieces'] as $p) {
                    $lot['attendues']++;
                    $lot['valides'] += $p['etat'] === 'valides' ? 1 : 0;
                }
            }
            $lot['local'] = $local;   // les diagnostics ne se rangent que sur un local, jamais sur une annexe (cave, garage, parking…)
            // les locataires en place de ce lot, un par occupant
            $lot['locataires'] = [];
            foreach ($bauxDuLot[$idB] ?? [] as $idBail) {
                foreach ($bauxDeOcc as $idOcc => $bs) {
                    if (!in_array($idBail, $bs, true)) {
                        continue;
                    }
                    foreach (array_unique($occupants[$idOcc] ?? []) as $idT) {
                        $seul = count($occupants[$idOcc]) === 1;
                        $lot['locataires'][] = $bloc('locataire',
                            ['personne' => ['TIERS:' . $idT], 'menage' => ['OCCUPATION:' . $idOcc], 'menage_seul' => $seul ? ['OCCUPATION:' . $idOcc] : [],
                             'baux' => ['BAIL:' . $idBail]], null,
                            ['nom' => $noms[$idT] ?? 'Tiers #' . $idT, 'sous_titre' => 'Locataire · bail ' . $idBail, 'url' => '/tiers/360?id=' . $idT, 'ancres' => ['TIERS' => $idT, 'OCCUPATION' => $idOcc]]);
                    }
                }
            }
            $lots[] = $lot;
        }

        $att = $prop['attendues'];
        $val = $prop['valides'];
        foreach (array_merge($imms, $lots) as $x) {
            $att += $x['attendues'];
            $val += $x['valides'];
        }
        foreach ($lots as $l) {
            foreach ($l['locataires'] as $x) {
                $att += $x['attendues'];
                $val += $x['valides'];
            }
        }
        return ['compte' => ['id' => $idMandant], 'proprietaire' => $prop, 'immeubles' => $imms, 'biens' => $lots,
                'attendues' => $att, 'valides' => $val, 'pct' => $att > 0 ? round(100 * $val / $att, 1) : 0.0];
    }

    /** Les types dont l'ÉTAT se lit avec des droits élargis (voir `pour`) : le mandat, le RIB, le titre de propriété, les avis de taxe foncière. */
    public const RESERVES = ['mandat_gestion', 'mandat', 'rib', 'acte_propriete', 'taxe_fonciere', 'taxe_fonciere_avis_detail', 'taxe_fonciere_avis_sans_detail', 'taxe_fonciere_feuillet'];

    private const TAXES = ['taxe_fonciere', 'taxe_fonciere_avis_detail', 'taxe_fonciere_avis_sans_detail', 'taxe_fonciere_feuillet'];

    /**
     * Les documents de la page, et pour les types `RESERVES` ceux que lit `$existence` (marqués `cache` quand la personne ne les lit pas). Rattache aussi :
     *  · l'AVIS DE TAXE FONCIÈRE, classé sur l'IMMEUBLE (ou le compte) par le traitement des taxes, aux lots de ce propriétaire dans cet immeuble — et le date par son millésime quand le document n'a pas de date ;
     *  · le TITRE DE PROPRIÉTAIRE classé sur le lot, le compte ou l'occupation, à l'immeuble du lot.
     *
     * @param array{parType:array<string,list<array<string,mixed>>>} $docs @param array{parType:array<string,list<array<string,mixed>>>} $tout
     * @param array<int,array<string,mixed>> $biens @param array<int,array<string,mixed>> $immeubles
     * @return array{0:array{parType:array<string,list<array<string,mixed>>>},1:array<int,true>} les documents et les identifiants que la personne ne lit pas
     */
    private static function avecLesReserves(array $docs, array $tout, array $biens, array $immeubles, int $idTiers, int $idMandant, Identite $existence): array
    {
        $lus = [];
        foreach (self::RESERVES as $code) {
            foreach ($docs['parType'][$code] ?? [] as $d) {
                $lus[(int) $d['id']] = true;
            }
        }
        $masques = [];
        foreach (self::RESERVES as $code) {
            $docs['parType'][$code] = [];
            foreach ($tout['parType'][$code] ?? [] as $d) {
                if (!isset($lus[(int) $d['id']])) {
                    $masques[(int) $d['id']] = true;
                }
                $docs['parType'][$code][] = $d;
            }
        }
        // les lots de ce propriétaire, par immeuble
        $lotsDe = [];
        foreach ($biens as $idB => $b) {
            if ((int) ($b['id_immeuble'] ?? 0) > 0) {
                $lotsDe[(int) $b['id_immeuble']][] = (int) $idB;
            }
        }
        // les comptes d'un même propriétaire : les documents rangés sur un autre de ses comptes valent pour lui
        $siens = [$idMandant => true];
        if ($idTiers > 0) {
            foreach (Liste::parmi($existence, 'mandants', 'id_tiers', [$idTiers]) as $x) {
                $siens[(int) $x['id']] = true;
            }
        }
        // un immeuble n'est « à lui seul » que si tous ses lots lui appartiennent
        $seul = [];
        foreach (Liste::parmi($existence, 'biens', 'id_immeuble', array_keys($lotsDe)) as $b) {
            if ($b['date_fin'] === null && empty($b['vendu'])) {
                $seul[(int) $b['id_immeuble']] = ($seul[(int) $b['id_immeuble']] ?? true) && isset($siens[(int) ($b['id_mandant'] ?? 0)]);
            }
        }
        $millesimes = [];
        $idsTaxes = [];
        foreach (self::TAXES as $code) {
            foreach ($docs['parType'][$code] as $d) {
                $idsTaxes[] = (int) $d['id'];
            }
        }
        foreach ($idsTaxes === [] ? [] : Liste::parmi($existence, 'tf_document', 'id_document', $idsTaxes) as $t) {
            if ((string) ($t['etat'] ?? '') !== 'NEUTRALISE' && (int) ($t['millesime'] ?? 0) > 2000) {
                $millesimes[(int) $t['id_document']] = max($millesimes[(int) $t['id_document']] ?? 0, (int) $t['millesime']);
            }
        }
        foreach (self::TAXES as $code) {
            foreach ($docs['parType'][$code] as &$d) {
                $imm = 0;
                $mandant = 0;
                $aUnLot = false;
                foreach ($d['liens'] as $k) {
                    [$t, $i] = explode(':', $k) + [1 => '0'];
                    if ($t === 'IMMEUBLE' && isset($lotsDe[(int) $i])) {
                        $imm = (int) $i;
                    } elseif ($t === 'MANDANT') {
                        $mandant = (int) $i;
                    } elseif ($t === 'BIEN') {
                        $aUnLot = true;
                    }
                }
                // ⚠️ SEULEMENT ce qui est à CE propriétaire : le document le dit (son compte), ou l'immeuble n'a que ses lots
                if ($imm > 0 && !$aUnLot && ($mandant > 0 ? isset($siens[$mandant]) : ($seul[$imm] ?? false))) {
                    foreach ($lotsDe[$imm] as $idB) {
                        $d['liens'][] = 'BIEN:' . $idB;
                    }
                }
                if ($d['date'] === null && isset($millesimes[(int) $d['id']])) {
                    $d['date'] = $millesimes[(int) $d['id']] . '-09-30';   // l'avis d'un millésime est émis à l'automne : la fraîcheur se juge sur l'année de l'avis
                }
            }
            unset($d);
        }
        // le titre : classé sur le lot, l'occupation ou le compte → l'immeuble du lot (ou l'unique immeuble du propriétaire)
        $immeublesIds = array_keys($immeubles);
        foreach ($docs['parType']['acte_propriete'] ?? [] as $k => $d) {
            $imm = 0;
            foreach ($d['liens'] as $l) {
                [$t, $i] = explode(':', $l) + [1 => '0'];
                if ($t === 'IMMEUBLE' && isset($immeubles[(int) $i])) {
                    $imm = (int) $i;
                }
            }
            if ($imm === 0 && count($immeublesIds) === 1 && (str_starts_with((string) $d['ancre'], 'MANDANT:') || str_starts_with((string) $d['ancre'], 'MANDAT:'))) {
                $imm = (int) $immeublesIds[0];
            }
            if ($imm > 0) {
                $docs['parType']['acte_propriete'][$k]['ancre'] = 'IMMEUBLE:' . $imm;
            }
        }

        return [$docs, $masques];
    }

    /**
     * DÉPOSER UNE PIÈCE DEPUIS LE DRIVE DE LA GESTION (étape 4) : le fichier est COPIÉ du OneDrive (jamais déplacé, jamais écrit) puis déposé comme un envoi.
     * ⚠️ L'ÉLÉMENT DOIT ÊTRE SOUS LA RACINE DE GESTION DE L'AGENCE DU COMPTE, avant toute copie.
     *
     * @return array{id:int,nom_fichier:string,liens:int}
     */
    public static function deposerDepuisDrive(Identite $moi, int $idCompte, string $itemId, string $famille, string $cle, int $idObjet, string $typeDoc,
                                              ?string $dateDoc, int $idAgence = 0): array
    {
        $source = DriveGestion::sourceDuCompte($moi, $idCompte);
        if ($source === null) {
            throw new \InvalidArgumentException('Aucun drive de gestion n’est relié à ce propriétaire. Rien n’a été déposé.');
        }
        if (!DriveSyndic::idValide($itemId) || !DriveSyndic::appartient($itemId, [DriveGestion::racineId($source['chemin'])])) {
            throw new \InvalidArgumentException('Ce fichier n’appartient pas au drive de cette agence. Rien n’a été déposé.');
        }
        $fichier = DriveGestion::telecharger($itemId);
        try {
            return self::deposer($moi, $famille, $cle, $idObjet, $typeDoc, $dateDoc, $fichier, $idAgence);
        } catch (\Throwable $e) {
            @unlink($fichier['tmp_name']);   // un refus ne laisse pas de tampon dans le coffre
            throw $e;
        }
    }

    /** @param array<string,mixed> $l une ligne portant `date_debut` et `date_fin` */
    private static function enCours(array $l): bool
    {
        $jour = date('Y-m-d');
        $debut = $l['date_debut'] ?? null;
        $fin = $l['date_fin'] ?? null;
        return ($debut === null || substr((string) $debut, 0, 10) <= $jour)
            && ($fin === null || substr((string) $fin, 0, 10) >= $jour);
    }
}
