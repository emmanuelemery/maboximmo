<?php
declare(strict_types=1);

namespace Mbi\Depot;

use Mbi\Ged\DriveGestion;
use Mbi\Ged\PiecesAuto;
use Mbi\Ged\PiecesGestion;
use Mbi\Ia\Claude;

/**
 * L'ANALYSE DU DOSSIER ONEDRIVE D'UN PROPRIÉTAIRE PAR CLAUDE (bouton « Lancer l'analyse du dossier »), en deux temps :
 *   1. LE REPÉRAGE : Claude reçoit les pièces qui manquent et la liste des fichiers (dossier, nom, taille) — sans rien lire — et désigne, pour chaque
 *      pièce, les fichiers les plus probables. Un OneDrive bien rangé s'exploite par ses dossiers : le nom ne suffit pas, le dossier du locataire compte.
 *   2. LA LECTURE : chaque fichier retenu est lu (le document lui-même), Claude dit de quelle pièce il s'agit, à qui il appartient, et LA DATE qu'il porte.
 * ⚠️ ELLE PROPOSE : rien n'entre en GED, rien n'est écrit dans OneDrive. Les fichiers sont lus sur le SERVEUR (Microsoft → serveur → Claude) : rien ne passe par un PC.
 * ⚠️ Les documents retenus partent chez Anthropic (client unique `Mbi\Ia\Claude`, journalisé). Jamais Fable ; plafond 1 $ par propriétaire (`plafond()`).
 * ⚠️ Rien n'est deviné : une date illisible reste vide, un nom absent du document ne donne jamais « confirmé ».
 */
final class AnalyseClaude
{
    public const MODELE = 'claude-sonnet-5-5';
    public const LECTURES_MAX = 30;
    public const FICHIERS_PAR_PIECE = 3;
    private const PDF_MAX = 12582912;
    private const IMAGE_MAX = 4718592;
    private const PAGES_ENTIERES = 14;
    private const PAGES_DEBUT = 3;
    private const PAGES_FIN = 7;

    public static function plafond(): float
    {
        $v = getenv('MBI_DEPOT_ANALYSE_PLAFOND');
        $f = is_string($v) && is_numeric(trim($v)) ? (float) trim($v) : 1.0;

        return $f >= 0.1 && $f <= 20.0 ? $f : 1.0;
    }

    /**
     * Les pièces COMPTÉES qui manquent (ou à revoir) et qu'une personne n'a pas déclarées absentes du OneDrive. Les photos suivent leur règle (dossier PHOTOS).
     *
     * @param array<string,mixed> $d la fiche @param array<string,mixed> $absentes
     * @return array<string,array<string,mixed>> code « P1 »… => la pièce
     */
    public static function pieces(array $d, array $absentes): array
    {
        $blocs = [[$d['proprietaire'], '']];
        foreach ($d['immeubles'] as $i) {
            $blocs[] = [$i, ''];
        }
        foreach ($d['biens'] as $lot) {
            $blocs[] = [$lot, ''];
            foreach ($lot['locataires'] as $l) {
                $blocs[] = [$l, trim($lot['nom'] . ' ' . $lot['sous_titre'])];
            }
        }
        $out = [];
        foreach ($blocs as [$b, $lot]) {
            foreach ($b['pieces'] as $p) {
                if (empty($p['compte']) || $p['etat'] === 'valides' || $p['cle'] === 'photos') {
                    continue;
                }
                $spec = PiecesGestion::depot((string) $b['famille'], (string) $p['cle']);
                $id = $spec === null ? 0 : (int) ($b['ancres'][$spec[0]] ?? 0);
                if ($id <= 0 || isset($absentes[Absences::cle((string) $b['famille'], $id, (string) $p['cle'])])) {
                    continue;
                }
                // « Pas dans le OneDrive » posé sur le bouton regroupé des diagnostics : il vaut pour chacun d'eux
                if ($b['famille'] === 'lot' && in_array($p['cle'], PiecesGestion::DIAG_CLES, true) && isset($absentes[Absences::cle('lot', $id, 'diagnostics')])) {
                    continue;
                }
                $lieu = in_array($b['famille'], ['lot', 'immeuble'], true);
                $out['P' . (count($out) + 1)] = ['famille' => (string) $b['famille'], 'id' => $id, 'cle' => (string) $p['cle'], 'libelle' => (string) $p['libelle'],
                    'entite' => (string) $b['nom'], 'adresse' => (string) ($b['sous_titre'] ?? ''), 'lot' => $lot, 'types' => $spec[1], 'lieu' => $lieu,
                    'cible' => trim($b['nom'] . ($lieu ? ' ' . ($b['sous_titre'] ?? '') : ''))];
            }
        }

        return $out;
    }

    /** @param array<string,mixed> $p */
    private static function decrire(string $code, array $p): string
    {
        $qui = ['proprietaire' => 'propriétaire', 'locataire' => 'locataire en place', 'lot' => 'logement', 'immeuble' => 'immeuble'][$p['famille']] ?? $p['famille'];

        return $code . ' · ' . $p['libelle'] . ' · ' . $qui . ' ' . $p['entite']
            . ($p['adresse'] !== '' && $p['famille'] !== 'locataire' ? ' (' . $p['adresse'] . ')' : '')
            . ($p['lot'] !== '' ? ' — logement : ' . $p['lot'] : '')
            . ' · types : ' . implode(', ', array_keys($p['types']));
    }

    /**
     * @param array<string,mixed> $fiche
     * @param callable():bool $continuer faux : on s'arrête proprement
     * @param (callable(array<string,mixed>):void)|null $etat appelée à chaque avancée (la page l'affiche)
     * @return array<string,mixed> le bilan
     */
    public static function proprietaire(int $compte, array $fiche, string $racine, string $modele, float $plafond, callable $continuer, ?callable $etat = null, array $absentes = [], ?string $par = null): array
    {
        Claude::autoriser($modele);
        $debut = microtime(true);
        $bilan = ['modele' => $modele, 'plafond' => $plafond, 'fichiers' => 0, 'pieces' => 0, 'retenus' => 0, 'lus' => 0, 'deja' => 0, 'confirmes' => 0, 'a_verifier' => 0, 'non' => 0,
            'dates' => 0, 'photos' => 0, 'echecs' => 0, 'non_lus' => 0, 'tronque' => false, 'plafond_atteint' => false, 'cout' => 0.0, 'duree' => 0];
        $dire = static function (string $phase) use ($etat, &$bilan): void {
            if ($etat !== null) {
                $etat(['phase' => $phase] + $bilan);
            }
        };
        $dire('Le dossier est parcouru…');
        $t = Analyseur::fichiers($racine);
        $bilan['fichiers'] = count($t['liste']);
        $bilan['tronque'] = $t['tronque'];
        $connus = Analyses::lire($compte);

        // les photos du dossier PHOTOS : la règle, sans lecture ni envoi
        $liste = [];
        $photos = 0;
        foreach ($t['liste'] as $f) {
            if (!in_array($f['genre'], ['pdf', 'image'], true) || $f['taille'] < 2000 || $f['taille'] > DriveGestion::TAILLE_MAX) {
                $bilan['non_lus'] += in_array($f['genre'], ['pdf', 'image'], true) ? 0 : 1;
                continue;
            }
            $c = $f['genre'] === 'image' ? Candidats::pour($fiche, (string) $f['name'], (string) ($f['chemin'] ?? '')) : null;
            if ($c !== null && !empty($c['sans_lecture'])) {
                if (++$photos <= Analyseur::PHOTOS_MAX && !Analyses::dejaLu($connus, $f)) {
                    $x = $c['cibles'][0];
                    Analyses::noter($compte, (string) $f['id'], ['nom' => (string) $f['name'], 'taille' => (int) $f['taille'], 'modifie' => (string) $f['modifie'], 'genre' => 'image',
                        'type' => $c['type'], 'verdict' => 'a_verifier', 'raisons' => ['rangée dans le dossier PHOTOS du propriétaire, qui n’a qu’un logement', 'image non regardée : à vérifier à l’écran'],
                        'date' => null, 'lecture' => 'aucune', 'relu' => true, 'statut' => 'a_valider', 'famille' => $x['famille'], 'piece_cle' => $x['piece_cle'], 'id' => $x['id'], 'cible' => $x['nom'], 'piece' => $x['piece']]);
                    $bilan['photos']++;
                }
                continue;
            }
            $liste[] = $f;
        }

        $pieces = self::pieces($fiche, $absentes);
        $bilan['pieces'] = count($pieces);
        if ($pieces === [] || $liste === []) {
            $bilan['duree'] = (int) round(microtime(true) - $debut);

            return $bilan;
        }

        // ── 1. LE REPÉRAGE ──────────────────────────────────────────────────
        $cle = static fn (array $x): string => $x['famille'] . ':' . $x['id'] . ':' . $x['cle'];
        $codeDe = [];
        foreach ($pieces as $code => $x) {
            $codeDe[$cle($x)] = $code;
        }
        $signature = md5(implode("\n", array_map(static fn (array $x): string => $x['id'] . '|' . $x['taille'] . '|' . $x['modifie'], $liste)));
        $memo = self::memo($compte);
        $retenus = [];
        if ($memo !== null && $memo['fichiers'] === $signature && array_diff(array_keys($codeDe), $memo['pieces']) === []) {
            // ⚠️ GRATUIT : mêmes fichiers, mêmes pièces déjà examinées — le repérage payé la première fois est réutilisé, aucun appel
            $dire('Repérage déjà fait : réutilisé, rien à repayer…');
            $place = [];
            foreach ($liste as $i => $f) {
                $place[(string) $f['id']] = $i;
            }
            foreach ($memo['retenus'] as $id => $cles) {
                $codes = array_values(array_filter(array_map(static fn (string $k): ?string => $codeDe[$k] ?? null, (array) $cles)));
                if (isset($place[(string) $id]) && $codes !== []) {
                    $retenus[$place[(string) $id]] = $codes;
                }
            }
            $bilan['reperage_memorise'] = true;
        } else {
            $dire('Claude repère les documents probables…');
            $retenus = self::reperer($pieces, $liste, $modele, $bilan);   // index du fichier => [codes de pièces]
            $aGarder = [];
            foreach ($retenus as $i => $codes) {
                $aGarder[(string) $liste[$i]['id']] = array_values(array_map(static fn (string $c): string => $cle($pieces[$c]), $codes));
            }
            self::memoriser($compte, ['fichiers' => $signature, 'pieces' => array_keys($codeDe), 'retenus' => $aGarder]);
        }
        // ceux qu'on a déjà lus (par Claude) ou qu'une personne a tranchés : pas relus, pas repayés
        foreach (array_keys($retenus) as $i) {
            $f = $liste[$i];
            $c = $connus[$f['id']] ?? null;
            if ($c !== null && Analyses::dejaLu($connus, $f) && (!empty($c['ia']) || in_array($c['statut'] ?? '', ['valide', 'ecarte'], true))) {
                $bilan['deja']++;
                unset($retenus[$i]);
            }
        }
        $retenus = array_slice($retenus, 0, self::LECTURES_MAX, true);
        $bilan['retenus'] = count($retenus);

        // ── 2. LA LECTURE ───────────────────────────────────────────────────
        $suite = 0;
        foreach ($retenus as $i => $codes) {
            if (!$continuer()) {
                break;
            }
            if ($bilan['cout'] >= $plafond) {
                $bilan['plafond_atteint'] = true;
                break;
            }
            $f = $liste[$i];
            $dire('Lecture de ' . ($bilan['lus'] + $bilan['echecs'] + 1) . ' / ' . count($retenus) . ' : ' . $f['name']);
            $copie = null;
            try {
                $copie = DriveGestion::telecharger((string) $f['id']);
                $ligne = self::lire($copie['tmp_name'], $f, $codes, $pieces, $modele, $bilan);
                Analyses::noter($compte, (string) $f['id'], $ligne);
                $bilan['lus']++;
                $bilan[$ligne['statut'] !== 'a_valider' ? 'non' : ($ligne['verdict'] === 'confirme' ? 'confirmes' : 'a_verifier')]++;
                $bilan['dates'] += !empty($ligne['date']) && $ligne['statut'] === 'a_valider' ? 1 : 0;
                $suite = 0;
            } catch (\Throwable $e) {
                // un fichier en échec n'est pas noté « lu » : il sera repris à la prochaine analyse
                $bilan['echecs']++;
                error_log('[depot/analyse-claude] ' . $e::class . ' ' . mb_substr($e->getMessage(), 0, 200));
                if (++$suite >= 3) {
                    break;   // le service est en panne : on ne s'acharne pas
                }
            } finally {
                if ($copie !== null) {
                    @unlink($copie['tmp_name']);
                }
            }
        }
        $bilan['duree'] = (int) round(microtime(true) - $debut);
        $dire('Terminée.');

        return $bilan;
    }

    private static function fichierMemo(int $compte): string
    {
        return Registre::dossierDeTravail() . '/analyses/' . $compte . '.reperage.json';
    }

    /** @return array{fichiers:string,pieces:list<string>,retenus:array<string,list<string>>}|null */
    private static function memo(int $compte): ?array
    {
        $f = self::fichierMemo($compte);
        $m = is_file($f) ? json_decode((string) file_get_contents($f), true) : null;

        return is_array($m) && isset($m['fichiers'], $m['pieces'], $m['retenus']) && is_array($m['pieces']) && is_array($m['retenus']) ? $m : null;
    }

    /** @param array<string,mixed> $m */
    private static function memoriser(int $compte, array $m): void
    {
        $f = self::fichierMemo($compte);
        if (@file_put_contents($f . '.tmp', (string) json_encode($m, JSON_UNESCAPED_UNICODE)) !== false) {
            @rename($f . '.tmp', $f);
        }
    }

    /**
     * @param array<string,array<string,mixed>> $pieces @param list<array<string,mixed>> $liste @param array<string,mixed> $bilan
     * @return array<int,list<string>> index du fichier => codes des pièces pour lesquelles il est candidat (les plus probables d'abord)
     */
    private static function reperer(array $pieces, array $liste, string $modele, array &$bilan): array
    {
        $texte = "PIÈCES QUI MANQUENT DANS LE LOGICIEL\n";
        foreach ($pieces as $code => $p) {
            $texte .= self::decrire($code, $p) . "\n";
        }
        $texte .= "\nFICHIERS DU DOSSIER ONEDRIVE DU PROPRIÉTAIRE (numéro | dossier | nom | Ko)\n";
        foreach ($liste as $i => $f) {
            $texte .= $i . ' | ' . ($f['chemin'] !== '' ? $f['chemin'] : '.') . ' | ' . $f['name'] . ' | ' . (int) round($f['taille'] / 1024) . "\n";
        }
        $systeme = "Tu aides une gestionnaire locative (agence EMERY IMMOBILIER, Riom et Chamalières). Le dossier OneDrive d'un propriétaire est en général très bien rangé : "
            . "dossiers par locataire, par logement, diagnostics, photos, archives. On te donne les pièces qui manquent dans le logiciel et la liste des fichiers (sans leur contenu). "
            . "Pour CHAQUE pièce qui peut se trouver dans cette liste, désigne au plus " . self::FICHIERS_PAR_PIECE . " fichiers à lire pour trouver le bon exemplaire, le plus probable d'abord. "
            . "Règles : le dossier du fichier compte autant que son nom (un dossier au nom du locataire, un dossier « diagnostics »…) ; un locataire EN PLACE n'a pas ses pièces dans un dossier d'archives ou d'anciens locataires ; "
            . "préfère l'exemplaire signé, complet et le plus récent ; laisse de côté les modèles vierges, brouillons et copies ; un nom peut être trompeur ou absent (« scan001.pdf ») : si le dossier le suggère, propose-le, la lecture tranchera. "
            . "Une pièce n'est PAS à lister si rien ne convient : n'invente pas. "
            . 'Réponds uniquement par un objet JSON : {"candidats":[{"piece":"P3","fichiers":[12,40],"pourquoi":"…"}]}';
        $r = Claude::demander('depot_analyse_reperage', $systeme, [['type' => 'text', 'text' => $texte]], 8000, $modele);
        $bilan['cout'] += (float) ($r['cout_dollars'] ?? 0);
        $o = Claude::objet($r['texte']);
        if ($o === null || !isset($o['candidats']) || !is_array($o['candidats'])) {
            throw new \RuntimeException('Le repérage de Claude est illisible' . ($r['tronque'] ? ' (réponse coupée)' : '') . ' : rien n’a été lu.');
        }
        $retenus = [];
        foreach ($o['candidats'] as $c) {
            $code = is_array($c) ? (string) ($c['piece'] ?? '') : '';
            if (!isset($pieces[$code]) || !is_array($c['fichiers'] ?? null)) {
                continue;
            }
            foreach (array_slice(array_values($c['fichiers']), 0, self::FICHIERS_PAR_PIECE) as $i) {
                if (is_int($i) || (is_string($i) && ctype_digit($i))) {
                    $i = (int) $i;
                    if (isset($liste[$i]) && !in_array($code, $retenus[$i] ?? [], true)) {
                        $retenus[$i][] = $code;
                    }
                }
            }
        }

        return $retenus;
    }

    /**
     * Lit UN fichier et rend la ligne d'analyse. @param array<string,mixed> $f @param list<string> $codes @param array<string,array<string,mixed>> $pieces @param array<string,mixed> $bilan
     * @return array<string,mixed>
     */
    private static function lire(string $chemin, array $f, array $codes, array $pieces, string $modele, array &$bilan): array
    {
        $nom = (string) $f['name'];
        $entete = '';
        $bloc = self::bloc($chemin, $nom, $entete);
        $candidates = '';
        foreach ($codes as $code) {
            $candidates .= self::decrire($code, $pieces[$code]) . "\n";
        }
        $texte = 'Fichier : ' . ($f['chemin'] !== '' ? $f['chemin'] . '/' : '') . $nom . "\nAujourd'hui : " . date('Y-m-d') . ($entete !== '' ? "\n" . $entete : '') . "\n\n"
            . "Pièces recherchées pour lesquelles ce fichier est candidat :\n" . $candidates . "\n"
            . 'Réponds par un objet JSON : {"type_document":"<clé de type parmi celles listées, ou autre>","titre_lu":"<titre du document, 8 mots au plus>","piece":"<code Pn qui correspond, ou null>",'
            . '"certitude":"sure|probable|non","noms_lus":["<noms des personnes ou sociétés parties au document, tels qu\'écrits>"],"adresse_lue":"<adresse du bien ou null>",'
            . '"date":"AAAA-MM-JJ ou null","nature_date":"signature|etablissement|entree|validite|autre|null","ou_date":"<page et endroit où tu as lu la date>","raison":"<une phrase>"}' . "\n\n"
            . "Dates : bail et avenant = date de signature (à défaut la prise d'effet) ; état des lieux = date de l'état des lieux ; diagnostics = date de réalisation ; attestation d'assurance = date d'émission ; "
            . "avis d'imposition = date d'émission (pas l'année de revenus) ; pièce d'identité = date de délivrance si elle est lisible, sinon null. Jamais la date du nom du fichier, jamais celle d'aujourd'hui. "
            . "Date manuscrite illisible, partielle (mois seul) ou absente : null.\n"
            . "Certitude : « sure » seulement si le document est bien de ce type ET que la personne ou le logement attendu y est NOMMÉ ; « probable » si le type est bon mais que le nom manque ou n'est pas lisible ; "
            . "« non » sinon. Le document d'un AUTRE locataire, d'un ancien locataire, un modèle vierge ou un autre type de document (un avenant pour un bail, une sortie pour une entrée) = « non ».";
        $systeme = "Tu lis UN document d'un dossier de gestion locative pour dire de quelle pièce il s'agit et quelle date il porte. Il peut être un scan penché, à l'envers, en photo ou manuscrit. "
            . "Tu ne devines jamais : ce que tu ne lis pas reste null. Réponds uniquement par l'objet JSON demandé, sans autre texte.";
        $r = Claude::demander('depot_analyse_lecture', $systeme, [$bloc, ['type' => 'text', 'text' => $texte]], 2000, $modele);
        $bilan['cout'] += (float) ($r['cout_dollars'] ?? 0);
        $o = Claude::objet($r['texte']);
        if ($o === null) {
            throw new \RuntimeException('Lecture illisible' . ($r['tronque'] ? ' (réponse coupée)' : ''));
        }

        return self::ligne($f, $o, $pieces, $codes, $modele);
    }

    /**
     * La réponse de Claude → la ligne d'analyse. ⚠️ Claude PROPOSE, le code CONTRÔLE : la destination doit être l'une des pièces candidates, le type doit être celui de la pièce,
     * un nom que le document ne cite pas ne donne jamais « confirmé », une date doit être une vraie date passée.
     *
     * @param array<string,mixed> $f @param array<string,mixed> $o @param array<string,array<string,mixed>> $pieces @param list<string> $codes
     * @return array<string,mixed>
     */
    public static function ligne(array $f, array $o, array $pieces, array $codes, string $modele): array
    {
        // la réponse est une donnée extérieure : chaque champ est un texte, ou rien
        $t = static fn (string $k): string => is_scalar($o[$k] ?? null) ? trim((string) $o[$k]) : '';
        $code = $t('piece');
        $p = in_array($code, $codes, true) ? $pieces[$code] : null;
        $type = $t('type_document');
        $certitude = $t('certitude') !== '' ? $t('certitude') : 'non';
        $raisons = [];
        if ($t('raison') !== '') {
            $raisons[] = rtrim(mb_substr($t('raison'), 0, 240), '. ');
        }
        $date = null;
        $brut = $t('date');
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $brut, $m) === 1 && checkdate((int) $m[2], (int) $m[3], (int) $m[1]) && $brut >= '1980-01-01' && $brut <= date('Y-m-d')) {
            $date = $brut;
            $raisons[] = 'date lue : ' . $m[3] . '/' . $m[2] . '/' . $m[1] . ' (' . ($t('nature_date') !== '' ? $t('nature_date') : 'document') . ($t('ou_date') !== '' ? ', ' . mb_substr($t('ou_date'), 0, 80) : '') . ')';
        }
        $verdict = 'non';
        if ($p === null) {
            $raisons[] = 'ne correspond à aucune des pièces attendues';
        } elseif (!isset($p['types'][$type])) {
            $raisons[] = 'ce n’est pas le type attendu (' . implode(', ', array_keys($p['types'])) . ') : ' . ($type !== '' ? $type : 'type non reconnu');
            $p = null;
        } elseif ($certitude !== 'non') {
            $noms = PiecesAuto::normaliser(implode(' ', array_map('strval', array_filter(is_array($o['noms_lus'] ?? null) ? $o['noms_lus'] : [], 'is_scalar'))) . ' ' . $t('adresse_lue'));
            $cite = Confirmation::citee(['libelle' => $p['cible'], 'lieu' => (bool) $p['lieu']], $noms, ['emery']);
            $verdict = $certitude === 'sure' && $cite ? 'confirme' : 'a_verifier';
            $raisons[] = $cite ? 'nom ou adresse retrouvé dans le document : ' . $p['cible'] : 'le nom ou l’adresse attendu n’est pas retrouvé dans le document';
        }
        $refus = $p === null ? null : Confirmation::refus($type, $verdict, $date);
        if ($refus !== null) {
            $raisons[] = $refus;
        }
        if ($p !== null && $verdict !== 'non' && Confirmation::perime($type, $date)) {
            $raisons[] = 'PÉRIMÉ : à remplacer par un document plus récent';
        }
        $propose = $p !== null && $verdict !== 'non' && $refus === null;

        return ['nom' => (string) $f['name'], 'taille' => (int) $f['taille'], 'modifie' => (string) $f['modifie'], 'genre' => (string) $f['genre'],
            'type' => $p !== null ? $type : ($type !== '' ? $type : 'autre'), 'verdict' => $verdict, 'raisons' => $raisons, 'date' => $date, 'nature_date' => $date !== null ? $t('nature_date') : null,
            'lecture' => 'Claude (' . $modele . ')', 'ia' => true, 'relu' => true, 'statut' => $propose ? 'a_valider' : 'non_confirme',
            'au_chemin' => $p !== null && $p['famille'] === 'locataire' ? Confirmation::citee(['libelle' => $p['entite'], 'lieu' => false], PiecesAuto::normaliser((string) ($f['chemin'] ?? '') . ' ' . $f['name'])) : false,
            'famille' => $p['famille'] ?? null, 'piece_cle' => $p['cle'] ?? null, 'id' => $p['id'] ?? null, 'cible' => $p['entite'] ?? null, 'piece' => $p['libelle'] ?? null];
    }

    /**
     * Le bloc « document » ou « image » du message. Un PDF de plus de 14 pages est ramené à ses 3 premières et 7 dernières (le titre au début, la date et les signatures avant les annexes).
     *
     * @return array<string,mixed>
     */
    private static function bloc(string $chemin, string $nom, string &$entete): array
    {
        $mime = (string) ((new \finfo(FILEINFO_MIME_TYPE))->file($chemin) ?: '');
        if (in_array($mime, ['image/jpeg', 'image/png', 'image/gif', 'image/webp'], true)) {
            if (filesize($chemin) > self::IMAGE_MAX) {
                throw new \RuntimeException('Image trop lourde pour la lecture');
            }

            return ['type' => 'image', 'source' => ['type' => 'base64', 'media_type' => $mime, 'data' => base64_encode((string) file_get_contents($chemin))]];
        }
        if ($mime !== 'application/pdf') {
            throw new \RuntimeException('Format non lu : ' . $mime);
        }
        $temporaire = null;
        $pages = 0;
        if (preg_match('/^Pages:\s+(\d+)/m', self::outil(['pdfinfo', $chemin]), $m) === 1) {
            $pages = (int) $m[1];
        }
        if ($pages > self::PAGES_ENTIERES || filesize($chemin) > self::PDF_MAX) {
            $temporaire = self::extrait($chemin, max($pages, 1));
            if ($temporaire !== null) {
                $entete = 'Extrait : pages 1-' . self::PAGES_DEBUT . ' et ' . ($pages - self::PAGES_FIN + 1) . '-' . $pages . ' sur ' . $pages . ' pages (le reste est omis).';
                $chemin = $temporaire;
            }
        }
        try {
            if (filesize($chemin) > self::PDF_MAX) {
                throw new \RuntimeException('PDF trop lourd pour la lecture');
            }

            return ['type' => 'document', 'source' => ['type' => 'base64', 'media_type' => 'application/pdf', 'data' => base64_encode((string) file_get_contents($chemin))]];
        } finally {
            if ($temporaire !== null) {
                @unlink($temporaire);
            }
        }
    }

    private static function extrait(string $chemin, int $pages): ?string
    {
        if ($pages <= self::PAGES_DEBUT + self::PAGES_FIN) {
            return null;
        }
        $dossier = sys_get_temp_dir() . '/depot_ia_' . bin2hex(random_bytes(6));
        if (!mkdir($dossier, 0700)) {
            return null;
        }
        $sortie = sys_get_temp_dir() . '/depot_ia_' . bin2hex(random_bytes(6)) . '.pdf';
        try {
            $morceaux = [];
            foreach (array_merge(range(1, self::PAGES_DEBUT), range($pages - self::PAGES_FIN + 1, $pages)) as $n) {
                $m = $dossier . '/p' . $n . '.pdf';
                self::outil(['pdfseparate', '-f', (string) $n, '-l', (string) $n, $chemin, $m]);
                if (is_file($m)) {
                    $morceaux[] = $m;
                }
            }
            if (count($morceaux) < 2) {
                return null;
            }
            self::outil(array_merge(['pdfunite'], $morceaux, [$sortie]));

            return is_file($sortie) ? $sortie : null;
        } finally {
            array_map('unlink', glob($dossier . '/*') ?: []);
            @rmdir($dossier);
        }
    }

    /** @param list<string> $commande */
    private static function outil(array $commande): string
    {
        $env = ['PATH' => (string) (getenv('PATH') ?: '/usr/bin:/bin'), 'LANG' => 'C.UTF-8'];
        $p = proc_open(array_merge(['timeout', '60'], $commande), [1 => ['pipe', 'w'], 2 => ['file', '/dev/null', 'w']], $tubes, null, $env);
        if (!is_resource($p)) {
            return '';
        }
        $sortie = (string) stream_get_contents($tubes[1]);
        fclose($tubes[1]);
        proc_close($p);

        return $sortie;
    }
}
