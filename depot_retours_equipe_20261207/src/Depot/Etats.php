<?php
declare(strict_types=1);

namespace Mbi\Depot;

/**
 * LOT VACANT, PRÉAVIS ET DERNIER LOYER (retour de Mélissa, 26/11 ; précisions d'Emmanuel, 29/11/2026).
 *
 * ⚠️ DES NOTES DE LA PAGE (`Registre`), PAS DES ACTES : aucun bail n'est clos et aucun lot ne change dans MBI.
 * ⚠️ UN LOT VACANT SE CONFIRME : MBI sans locataire, ou un préavis arrivé à son terme, ne suffit pas ; la page demande « vacant ? » et la personne répond.
 * ⚠️ VACANT CONFIRMÉ : l'ancien locataire disparaît de la page (ni demandé, ni compté, ni ouvert au dépôt) ; seul reste son DERNIER LOYER et ses charges.
 *    La confirmation vaut pour les occupations connues CE JOUR-LÀ : un nouveau locataire enregistré ensuite dans MBI réapparaît de lui-même.
 */
final class Etats
{
    /** Les deux réponses qui SORTENT le lot (Emmanuel, 29/11/2026) : il reste visible, grisé, hors des comptes. ⚠️ Une NOTE : la gestion n'est pas close dans MBI. */
    public const SORTIES = ['vendu' => 'Bien vendu', 'perte' => 'Perte de gestion'];

    /** Les causes d'une fin de gestion déclarée sur le PROPRIÉTAIRE (30/11/2026). « autre » demande une précision. */
    public const CAUSES_DE_FIN = [
        'vente' => 'Bien(s) vendu(s)',
        'gestion_directe' => 'Le propriétaire reprend en gestion directe',
        'confrere' => 'Parti chez un autre gestionnaire',
        'succession' => 'Décès ou succession',
        'agence' => 'Résiliation par l’agence',
        'autre' => 'Autre cause',
    ];

    /** @param array<string,mixed> $fin */
    public static function phraseDeFin(array $fin): string
    {
        $precision = trim((string) ($fin['precision'] ?? ''));
        $quand = self::quand((string) ($fin['date_fin'] ?? ''), (string) ($fin['trimestre'] ?? ''));

        return ($quand !== '' ? 'Fin ' . $quand . ' · ' : '') . (self::CAUSES_DE_FIN[$fin['cause'] ?? ''] ?? 'Cause non reconnue') . ($precision !== '' ? ' : ' . $precision : '');
    }

    /** « le 31/03/2026 » ou « au 1er trimestre 2026 » ; vide : rien n'est connu, rien n'est inventé. */
    public static function quand(string $date, string $trimestre): string
    {
        if ($date !== '' && self::dateValide($date)) {
            return 'le ' . implode('/', array_reverse(explode('-', $date)));
        }

        return self::trimestreValide($trimestre) ? 'au ' . self::nomDuTrimestre($trimestre) : '';
    }

    public static function trimestreValide(string $t): bool
    {
        return preg_match('/^20(2\d)-T[1-4]$/', $t) === 1;
    }

    public static function nomDuTrimestre(string $t): string
    {
        return ($t[6] === '1' ? '1er' : $t[6] . 'e') . ' trimestre ' . substr($t, 0, 4);
    }

    /** Les trimestres proposés : de l'an prochain à quatre ans en arrière, le plus récent d'abord. @return array<string,string> */
    public static function trimestres(): array
    {
        $out = [];
        for ($a = (int) date('Y') + 1; $a >= (int) date('Y') - 4; $a--) {
            for ($n = 4; $n >= 1; $n--) {
                $out[$a . '-T' . $n] = self::nomDuTrimestre($a . '-T' . $n);
            }
        }

        return $out;
    }

    /** Les natures qui ne se louent pas : jamais « à confirmer ». */
    public const SANS_VACANCE = ['parties_communes'];

    /**
     * @param array<string,mixed> $d la fiche réunie
     * @param array{vacants:array<string,array<string,mixed>>,preavis:array<string,array<string,mixed>>,occupes?:array<string,array<string,mixed>>} $etats
     * @param array<int,array{dernier:?array<string,mixed>,evolution:?array<string,mixed>}> $loyers par `biens.id`
     * @param array<int,string> $natures par `biens.id`
     * @return array<string,mixed>
     */
    public static function appliquer(array $d, array $etats, array $loyers = [], array $natures = []): array
    {
        foreach ($d['biens'] as &$lot) {
            $id = (int) $lot['ancres']['BIEN'];
            $occupations = self::occupationsDe($lot);
            $v = $etats['vacants'][(string) $id] ?? null;
            $s = $etats['sorties'][(string) $id] ?? null;
            if ($s !== null && !self::reloue($s, $occupations)) {
                // sorti : rien n'est plus demandé ni compté sur ce lot ; seul son dernier loyer reste
                $lot['sortie'] = $s;
                $lot['locataires'] = [];
                $lot['pieces'] = [];
                $lot['attendues'] = $lot['valides'] = 0;
            } elseif ($v !== null && !self::reloue($v, $occupations)) {
                $lot['vacant'] = $v;
                $lot['locataires'] = [];
            }
            $note = $lot['sortie'] ?? $lot['vacant'] ?? null;
            $lot['dernier'] = $note !== null ? ($note['dernier'] ?? $loyers[$id]['dernier'] ?? null) : ($lot['locataires'] === [] ? ($loyers[$id]['dernier'] ?? null) : null);
            $lot['evolution'] = $lot['locataires'] === [] ? null : ($loyers[$id]['evolution'] ?? null);
        }
        unset($lot);
        $d = Groupe::composer($d);
        foreach ($d['biens'] as &$lot) {
            $id = (int) $lot['ancres']['BIEN'];
            $echu = false;
            foreach ($lot['locations'] as &$x) {
                $p = $etats['preavis'][(string) (int) $x['ancres']['OCCUPATION']] ?? null;
                if ($p !== null) {
                    $x['preavis'] = ['fin' => (string) $p['fin'], 'echu' => self::echu((string) $p['fin'])];
                    $echu = $echu || $x['preavis']['echu'];
                    continue;
                }
                // sans préavis, le bouton n'apparaît que si un document est déjà classé
                $x['pieces'] = array_values(array_filter($x['pieces'], static fn (array $q): bool => $q['cle'] !== 'preavis' || $q['documents'] !== []));
            }
            unset($x);
            if (isset($lot['vacant']) || isset($lot['sortie'])) {
                continue;
            }
            $raison = self::raison($lot['locations'] === [] && empty($lot['ajoutes']), $echu, $natures[$id] ?? '');
            $o = $etats['occupes'][(string) $id] ?? null;
            if ($raison !== null && $o !== null && ($o['raison'] ?? '') === $raison) {
                $lot['occupe'] = $o;   // la personne a répondu « occupé » à CETTE question
            } elseif ($raison !== null) {
                $lot['a_confirmer'] = $raison;
            }
        }
        unset($lot);

        return $d;
    }

    /** Pourquoi demander « vacant ? » ; null : aucune raison. */
    public static function raison(bool $sansLocataire, bool $preavisEchu, string $nature): ?string
    {
        if (in_array($nature, self::SANS_VACANCE, true)) {
            return null;
        }
        if ($preavisEchu) {
            return 'Le préavis est arrivé à son terme';
        }

        return $sansLocataire ? 'Aucun locataire en place dans MBI' : null;
    }

    /** Une occupation que la confirmation ne connaissait pas : le lot est reloué. @param array<string,mixed> $vacant @param list<int> $occupations */
    public static function reloue(array $vacant, array $occupations): bool
    {
        return array_diff($occupations, array_map('intval', $vacant['occupations'] ?? [])) !== [];
    }

    /** @param array<string,mixed> $lot @return list<int> les occupations montrées sur ce lot */
    public static function occupationsDe(array $lot): array
    {
        return array_values(array_unique(array_map(static fn (array $l): int => (int) $l['ancres']['OCCUPATION'], $lot['locataires'] ?? [])));
    }

    /** La location de cette fiche pour cette occupation. @param array<string,mixed> $d @return array{lot:string,locataire:string}|null */
    public static function location(array $d, int $occupation): ?array
    {
        foreach ($d['biens'] as $lot) {
            foreach ($lot['locations'] ?? [] as $x) {
                if ($occupation > 0 && (int) $x['ancres']['OCCUPATION'] === $occupation) {
                    return ['lot' => (string) $lot['nom'], 'locataire' => implode(', ', $x['tiers'])];
                }
            }
        }

        return null;
    }

    public static function dateValide(string $d): bool
    {
        return preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $d, $m) === 1 && checkdate((int) $m[2], (int) $m[3], (int) $m[1]) && (int) $m[1] >= 2020 && (int) $m[1] <= 2100;
    }

    public static function echu(string $fin): bool
    {
        return $fin !== '' && $fin < date('Y-m-d');
    }
}
