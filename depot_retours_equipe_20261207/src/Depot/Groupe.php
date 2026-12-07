<?php
declare(strict_types=1);

namespace Mbi\Depot;

use Mbi\Ged\PiecesAuto;
use Mbi\Ged\PiecesGestion;

/**
 * UN SEUL PROPRIÉTAIRE, même s'il a plusieurs COMPTES de gestion (un par immeuble dans les comptes rendus importés).
 * Emmanuel, 25/11/2026 : « il faut un seul propriétaire et dans sa liste des cards qui distinguent les biens différents gérés ».
 *
 * ⚠️ MÊME PROPRIÉTAIRE = MÊME FICHE DE PERSONNE (id_tiers) ET MÊME NOM DE COMPTE. Jamais le nom seul (deux homonymes restent deux),
 *    et jamais la fiche seule (une même fiche portant deux noms de compte différents, indivision par exemple, reste en deux lignes).
 * ⚠️ LE COMPTE PRINCIPAL est le plus ancien (plus petit numéro) du groupe : c'est lui que la page porte. Ce qui a été enregistré sur un autre compte
 *    du groupe (dossier confirmé, commentaire, propositions) est retrouvé, jamais perdu.
 */
final class Groupe
{
    /** La pièce qui existe PAR COMPTE : en place seulement si chacun des comptes l'a. Les autres pièces du propriétaire se demandent UNE fois. */
    private const PAR_COMPTE_CLE = 'crg';
    private const PAR_COMPTE_LIBELLE = 'Dernier compte rendu de gestion';
    private const RANG = ['manquantes' => 0, 'a_revoir' => 1, 'valides' => 2];
    /** Les pièces de la PERSONNE du locataire : demandées une fois. TOUTES LES AUTRES pièces d'un locataire sont celles d'une LOCATION (un lot). */
    public const PERSONNELLES = ['identite', 'domicile', 'revenus', 'impots', 'dossier'];
    /** Les pièces de location dont UN document peut couvrir deux lots (un bail qui comprend le garage) : proposées, jamais recopiées d'office. */
    public const VAUT_AUSSI = ['bail', 'edl', 'assurance', 'releve'];

    /** La clé qui réunit des comptes. @param array<string,mixed> $m une ligne `mandants` */
    public static function cle(array $m): string
    {
        $tiers = (int) ($m['id_tiers'] ?? 0);

        return $tiers > 0 ? 't' . $tiers . '|' . PiecesAuto::normaliser(trim((string) ($m['libelle'] ?? ''))) : 'c' . (int) $m['id'];
    }

    /**
     * Les comptes réunis avec celui-ci, parmi les comptes NON CLOS des agences données. Vide : ce compte n'en fait pas partie.
     *
     * @param list<array<string,mixed>> $mandants @return list<int> du plus ancien au plus récent
     */
    public static function membresParmi(array $mandants, int $compte): array
    {
        $parId = [];
        foreach ($mandants as $m) {
            if (($m['date_fin'] ?? null) === null) {
                $parId[(int) $m['id']] = self::cle($m);
            }
        }
        if (!isset($parId[$compte])) {
            return [];
        }
        $ids = array_keys($parId, $parId[$compte], true);
        sort($ids);

        return $ids;
    }

    /**
     * La liste : une ligne par propriétaire, son taux recalculé sans compter plusieurs fois les pièces de la personne.
     *
     * @param list<array<string,mixed>> $lignes une par compte (`Remplissage::liste`)
     * @param array<int,string> $cles compte => clé de regroupement
     * @return list<array<string,mixed>> chaque ligne porte `comptes`
     */
    public static function liste(array $lignes, array $cles): array
    {
        $groupes = [];
        foreach ($lignes as $l) {
            if (preg_match('/compte=(\d+)/', (string) $l['url'], $m) !== 1) {
                continue;
            }
            $compte = (int) $m[1];
            $groupes[$cles[$compte] ?? 'c' . $compte][$compte] = $l;
        }
        $out = [];
        foreach ($groupes as $g) {
            ksort($g);
            $ligne = reset($g);
            $ligne['comptes'] = array_keys($g);
            if (count($g) > 1) {
                $pieces = [];
                foreach ($g as $l) {
                    foreach ($l['pieces'] as $p) {
                        $lib = (string) $p['libelle'];
                        $pieces[$lib] = isset($pieces[$lib]) ? self::etat($lib === self::PAR_COMPTE_LIBELLE, $pieces[$lib], (string) $p['etat']) : (string) $p['etat'];
                    }
                }
                $ligne['pieces'] = array_map(static fn (string $lib, string $etat): array => ['libelle' => $lib, 'etat' => $etat], array_keys($pieces), array_values($pieces));
                $ligne['attendues'] = count($pieces);
                foreach (['valides', 'a_revoir', 'manquantes'] as $e) {
                    $ligne[$e] = count(array_keys($pieces, $e, true));
                }
                $ligne['pct'] = $ligne['attendues'] > 0 ? round(100 * $ligne['valides'] / $ligne['attendues'], 1) : 0.0;
            }
            $out[] = $ligne;
        }

        return $out;
    }

    private static function etat(bool $parCompte, string $a, string $b): string
    {
        $premier = (self::RANG[$a] ?? 0) <= (self::RANG[$b] ?? 0);

        // par compte : le moins bon l'emporte ; sinon le meilleur
        return $premier === $parCompte ? $a : $b;
    }

    /**
     * Les fiches des comptes en UNE : le propriétaire une fois, chaque immeuble, logement et locataire une fois.
     *
     * @param array<int,array{agence:int,donnees:array<string,mixed>}> $fiches par compte, au moins une
     * @return array{agence:int,donnees:array<string,mixed>} `donnees` porte en plus `comptes` et `agences_objets`
     */
    public static function fusionner(array $fiches): array
    {
        ksort($fiches);
        $principal = (int) array_key_first($fiches);
        $d = $fiches[$principal]['donnees'];
        $agences = [];
        $immeubles = $biens = [];
        $proprio = null;
        foreach ($fiches as $f) {
            $x = $f['donnees'];
            $locataires = [];
            foreach ($x['biens'] as $lot) {
                foreach ($lot['locataires'] as $l) {
                    $locataires[] = $l;
                }
            }
            // ⚠️ l'agence de chaque élément est celle de SON compte : un même propriétaire peut être géré par les deux agences
            foreach (array_merge([$x['proprietaire']], $x['immeubles'], $x['biens'], $locataires) as $b) {
                foreach ($b['ancres'] as $type => $id) {
                    $agences[$b['famille'] . '/' . $type . ':' . (int) $id] ??= (int) $f['agence'];
                }
            }
            $proprio = $proprio === null ? $x['proprietaire'] : self::reunir($proprio, $x['proprietaire']);
            foreach ($x['immeubles'] as $i) {
                $immeubles[(int) $i['ancres']['IMMEUBLE']] ??= $i;
            }
            foreach ($x['biens'] as $lot) {
                $id = (int) $lot['ancres']['BIEN'];
                $biens[$id] ??= $lot;
            }
        }
        // les pièces de la personne se déposent sur le compte principal
        $proprio['ancres'] = $fiches[$principal]['donnees']['proprietaire']['ancres'];
        $d['proprietaire'] = $proprio;
        $d['immeubles'] = array_values($immeubles);
        $d['biens'] = array_values($biens);
        $d = self::composer($d);
        $d['comptes'] = array_keys($fiches);
        $d['agences_objets'] = $agences;

        return ['agence' => (int) $fiches[$principal]['agence'], 'donnees' => $d];
    }

    /**
     * TROIS NIVEAUX (Emmanuel, 25/11/2026) : le propriétaire, les LOCATAIRES (une ligne par personne, ses pièces personnelles une fois),
     * les LOTS (chaque lot porte sa ou ses locations). Ajoute `personnes`, `locations` sur chaque lot, et recompte le taux.
     * ⚠️ `biens[].locataires` reste tel quel : c'est lui qui dit ce qui APPARTIENT à ce propriétaire (dépôt, consultation).
     *
     * @param array<string,mixed> $d @return array<string,mixed>
     */
    public static function composer(array $d): array
    {
        $personnes = $lotsDe = [];
        foreach ($d['biens'] as &$lot) {
            $locations = [];
            foreach ($lot['locataires'] as $l) {
                $tiers = (int) $l['ancres']['TIERS'];
                $occupation = (int) $l['ancres']['OCCUPATION'];
                $personne = self::filtrer($l, true);
                $personnes[$tiers] = isset($personnes[$tiers]) ? self::reunir($personnes[$tiers], $personne) : $personne;
                $lotsDe[$tiers][(string) $lot['nom']] = true;
                if (!empty($l['ajout'])) {
                    continue;   // un locataire ajouté sur la page : une personne et son dossier, pas de location (ni bail, ni état des lieux)
                }
                $location = self::filtrer($l, false);
                if (isset($locations[$occupation])) {
                    // plusieurs occupants, ou deux baux de la même occupation : une seule location
                    $noms = $locations[$occupation]['tiers'];
                    $locations[$occupation] = self::reunir($locations[$occupation], $location);
                    $locations[$occupation]['tiers'] = $noms + [$tiers => (string) $l['nom']];
                } else {
                    $location['tiers'] = [$tiers => (string) $l['nom']];
                    $locations[$occupation] = $location;
                }
            }
            foreach ($locations as &$x) {
                ksort($x['tiers']);
                $x['nom'] = 'Location · ' . implode(', ', $x['tiers']);
                $x['sous_titre'] = '';
                $x['lot'] = (string) $lot['nom'];
            }
            unset($x);
            $lot['locations'] = array_values($locations);
        }
        unset($lot);
        foreach ($personnes as $tiers => &$p) {
            if (empty($p['ajout'])) {
                $p['sous_titre'] = 'Locataire · ' . implode(' + ', array_keys($lotsDe[$tiers]));
            } else {
                $p['sous_titre'] = ((string) ($p['sous_titre'] ?? '')) . ' · ' . implode(' + ', array_keys($lotsDe[$tiers]));
            }
            $p = self::dossierUnique($p);
        }
        unset($p);
        uasort($personnes, static fn (array $a, array $b): int => strcasecmp((string) $a['nom'], (string) $b['nom']));
        $d['personnes'] = array_values($personnes);

        return self::totaux($d);
    }

    /** Les deux totaux de la fiche (et le taux) : le propriétaire, les personnes, les immeubles, les lots et leurs locations. @param array<string,mixed> $d @return array<string,mixed> */
    public static function totaux(array $d): array
    {
        $blocs = array_merge([$d['proprietaire']], $d['personnes'], $d['immeubles'], $d['biens']);
        foreach ($d['biens'] as $lot) {
            $blocs = array_merge($blocs, $lot['locations']);
        }
        $d['attendues'] = array_sum(array_column($blocs, 'attendues'));
        $d['valides'] = array_sum(array_column($blocs, 'valides'));
        $d['pct'] = $d['attendues'] > 0 ? round(100 * $d['valides'] / $d['attendues'], 1) : 0.0;

        return $d;
    }

    /** Les pièces d'identité, de domicile, de revenus et d'impôts que le dossier de candidature regroupe : plus demandées une à une (équipe, 07/12/2026). */
    public const DU_DOSSIER = ['identite', 'domicile', 'revenus', 'impots'];

    /**
     * UNE SEULE TÂCHE PAR LOCATAIRE : « Dossier de candidature » (l'équipe dépose parfois tout le dossier en un seul PDF : pièce d'identité, avis d'impôt, bulletins…).
     * Elle est COMPTÉE ; les quatre pièces qu'elle regroupait ne sont plus demandées séparément.
     *  · en place : un dossier de candidature est classé, OU les quatre pièces d'avant sont toutes en place ;
     *  · à revoir : une partie seulement (des pièces déjà déposées une à une) ;
     *  · manquante : rien.
     * ⚠️ AUCUN DOCUMENT DÉJÀ CLASSÉ N'EST PERDU : ceux des quatre anciennes pièces restent listés dans le dossier, avec les mêmes gestes (voir, dater, déplacer).
     *
     * @param array<string,mixed> $personne un bloc de personne (pièces personnelles) @return array<string,mixed>
     */
    public static function dossierUnique(array $personne): array
    {
        $dossier = null;
        $anciennes = [];
        foreach ($personne['pieces'] as $p) {
            if ($p['cle'] === 'dossier') {
                $dossier = $p;
            } elseif (in_array($p['cle'], self::DU_DOSSIER, true)) {
                $anciennes[$p['cle']] = $p;
            }
        }
        if ($dossier === null) {
            return $personne;
        }
        $docs = [];
        foreach (array_merge([$dossier], array_values($anciennes)) as $p) {
            foreach ($p['documents'] as $doc) {
                $docs[(int) $doc['id']] ??= $doc;
            }
        }
        $docs = array_values($docs);
        usort($docs, static fn (array $x, array $y): int => [(string) ($y['date'] ?? ''), $y['id']] <=> [(string) ($x['date'] ?? ''), $x['id']]);
        $completes = count($anciennes) === count(self::DU_DOSSIER) && array_filter($anciennes, static fn (array $p): bool => $p['etat'] !== 'valides') === [];
        $etat = $dossier['documents'] !== [] || $completes ? 'valides' : ($docs !== [] ? 'a_revoir' : 'manquantes');
        $personne['pieces'] = [array_merge($dossier, ['compte' => true, 'etat' => $etat, 'documents' => $docs, 'multiple' => true, 'datee' => false,
            'cause' => 'tout le dossier peut tenir en un seul document : pièce d’identité, justificatif de domicile, bulletins de paie, avis d’imposition'])];

        return self::recompter($personne);
    }

    /** @param array<string,mixed> $bloc @return array<string,mixed> le bloc avec ses seules pièces personnelles, ou de location */
    private static function filtrer(array $bloc, bool $personnelles): array
    {
        $bloc['pieces'] = array_values(array_filter($bloc['pieces'], static fn (array $p): bool => in_array($p['cle'], self::PERSONNELLES, true) === $personnelles));

        return self::recompter($bloc);
    }

    /** @param array<string,mixed> $bloc @return array<string,mixed> */
    public static function recompter(array $bloc): array
    {
        $comptees = array_filter($bloc['pieces'], static fn (array $p): bool => (bool) $p['compte']);
        $bloc['attendues'] = count($comptees);
        $bloc['valides'] = count(array_filter($comptees, static fn (array $p): bool => $p['etat'] === 'valides'));

        return $bloc;
    }

    /**
     * Où un document de location déjà classé PEUT encore servir : un autre lot du MÊME ménage, où la même pièce n'est pas en place.
     *
     * @param array<string,mixed> $d @return list<array{document:int,nom:string,piece:string,de:int,occupation:int,lot:string}>
     */
    public static function offres(array $d): array
    {
        $locations = [];
        foreach ($d['biens'] ?? [] as $lot) {
            foreach ($lot['locations'] ?? [] as $x) {
                $locations[] = $x;
            }
        }
        $offres = [];
        foreach ($locations as $source) {
            foreach ($source['pieces'] as $piece) {
                if (!in_array($piece['cle'], self::VAUT_AUSSI, true)) {
                    continue;
                }
                foreach ($locations as $cible) {
                    $occupation = (int) $cible['ancres']['OCCUPATION'];
                    if ($occupation === (int) $source['ancres']['OCCUPATION'] || array_keys($cible['tiers']) !== array_keys($source['tiers'])) {
                        continue;
                    }
                    $la = array_values(array_filter($cible['pieces'], static fn (array $p): bool => $p['cle'] === $piece['cle']))[0] ?? null;
                    if ($la === null || $la['etat'] === 'valides') {
                        continue;
                    }
                    $deja = array_flip(array_map('intval', array_column($la['documents'], 'id')));
                    foreach ($piece['documents'] as $doc) {
                        if (!isset($deja[(int) $doc['id']])) {
                            $offres[(int) $doc['id'] . ':' . $occupation] = ['document' => (int) $doc['id'], 'nom' => (string) ($doc['nom'] ?? ''), 'piece' => (string) $piece['libelle'],
                                'de' => (int) $source['ancres']['OCCUPATION'], 'occupation' => $occupation, 'lot' => (string) $cible['lot']];
                        }
                    }
                }
            }
        }

        return array_values($offres);
    }

    /** La même pièce vue deux fois (deux comptes, deux lots) : une seule, avec tous ses documents. @param array<string,mixed> $a @param array<string,mixed> $b */
    private static function reunir(array $a, array $b): array
    {
        $pieces = [];
        foreach ($a['pieces'] as $p) {
            $pieces[$p['cle']] = $p;
        }
        foreach ($b['pieces'] as $p) {
            $cle = $p['cle'];
            if (!isset($pieces[$cle])) {
                $pieces[$cle] = $p;
                continue;
            }
            $docs = [];
            foreach (array_merge($pieces[$cle]['documents'], $p['documents']) as $doc) {
                $docs[(int) $doc['id']] ??= $doc;
            }
            $docs = array_values($docs);
            usort($docs, static fn (array $x, array $y): int => [(string) ($y['date'] ?? ''), $y['id']] <=> [(string) ($x['date'] ?? ''), $x['id']]);
            $etat = self::etat($cle === self::PAR_COMPTE_CLE, (string) $pieces[$cle]['etat'], (string) $p['etat']);
            if ($etat !== $pieces[$cle]['etat']) {
                $pieces[$cle] = $p;   // la cause affichée est celle de l'état retenu
            }
            $pieces[$cle]['documents'] = $docs;
        }
        $a['pieces'] = array_values($pieces);

        return self::recompter($a);
    }

    /** L'agence où ranger un dépôt : celle du compte qui porte l'élément visé. @param array<string,mixed> $d */
    public static function agenceDe(array $d, string $famille, string $cle, int $idObjet, int $defaut): int
    {
        $spec = PiecesGestion::depot($famille, $cle);

        return $spec === null ? $defaut : (int) ($d['agences_objets'][$famille . '/' . $spec[0] . ':' . $idObjet] ?? $defaut);
    }
}
