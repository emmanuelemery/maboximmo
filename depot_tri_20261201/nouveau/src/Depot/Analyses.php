<?php
declare(strict_types=1);

namespace Mbi\Depot;

/**
 * CE QUE L'ANALYSE A TROUVÉ, un fichier JSON par propriétaire. ⚠️ AUCUN TEXTE LU N'EST GARDÉ : le verdict, ses raisons, la date.
 * Statuts : a_valider · non_confirme · valide · ecarte. Une décision d'une personne n'est jamais écrasée par une nouvelle analyse du même fichier.
 */
final class Analyses
{
    private static function fichier(int $compte): string
    {
        $d = Registre::dossierDeTravail() . '/analyses';
        if (!is_dir($d) && !@mkdir($d, 0750, true) && !is_dir($d)) {
            throw new \RuntimeException('Le dossier des analyses n’est pas accessible.');
        }

        return $d . '/' . $compte . '.json';
    }

    /** @return array<string,array<string,mixed>> par identifiant de fichier du drive */
    public static function lire(int $compte): array
    {
        $f = self::fichier($compte);
        if (!is_file($f)) {
            return [];
        }
        $d = json_decode((string) file_get_contents($f), true);
        if (!is_array($d)) {
            throw new \RuntimeException('Une analyse enregistrée est illisible : rien n’est modifié.');
        }

        return $d;
    }

    /** @param callable(array<string,array<string,mixed>>):array<string,array<string,mixed>> $geste */
    private static function modifier(int $compte, callable $geste): void
    {
        $f = self::fichier($compte);
        $verrou = fopen($f . '.verrou', 'c');
        if ($verrou === false || !flock($verrou, LOCK_EX)) {
            throw new \RuntimeException('L’analyse est occupée : réessayez.');
        }
        try {
            $d = $geste(self::lire($compte));
            $tmp = $f . '.tmp';
            if (file_put_contents($tmp, (string) json_encode($d, JSON_UNESCAPED_UNICODE)) === false || !rename($tmp, $f)) {
                throw new \RuntimeException('L’analyse n’a pas pu être enregistrée.');
            }
        } finally {
            flock($verrou, LOCK_UN);
            fclose($verrou);
        }
    }

    /** Déjà lu et inchangé (même nom, même taille, même date de modification) : on ne relit pas. */
    public static function dejaLu(array $connus, array $f): bool
    {
        $c = $connus[$f['id']] ?? null;

        if ($c !== null && !array_key_exists('au_chemin', $c) && !array_key_exists('relu', $c) && in_array($c['statut'] ?? '', ['a_valider', 'non_confirme'], true)) {
            return false;   // lu avec les anciennes règles, et personne n’a tranché
        }

        return $c !== null && $c['nom'] === $f['name'] && (int) $c['taille'] === (int) $f['taille'] && $c['modifie'] === $f['modifie'];
    }

    /** @param array<string,mixed> $ligne */
    public static function noter(int $compte, string $item, array $ligne): void
    {
        self::modifier($compte, static function (array $d) use ($item, $ligne): array {
            $avant = $d[$item] ?? null;
            // le même contenu qu'une personne a déjà tranché garde sa décision
            if ($avant !== null && in_array($avant['statut'], ['valide', 'ecarte'], true) && (int) $avant['taille'] === (int) $ligne['taille'] && $avant['modifie'] === $ligne['modifie']) {
                return $d;
            }
            $d[$item] = $ligne + ['le' => date('c')];

            return $d;
        });
    }

    public static function trancher(int $compte, string $item, string $statut, string $par): void
    {
        self::modifier($compte, static function (array $d) use ($item, $statut, $par): array {
            if (isset($d[$item])) {
                $d[$item] = ['statut' => $statut, 'par' => $par, 'tranche_le' => date('c')] + $d[$item];
            }

            return $d;
        });
    }

    /**
     * Cette ligne est-elle une proposition à valider ? Oui si l'analyse la propose. Un document PÉRIMÉ se charge aussi (02/12/2026, Emmanuel : « même quand c'est
     * périmé je veux les charger ») : les lectures faites avant, classées « non confirmées » pour ce seul motif, redeviennent des propositions — sans rien relire.
     * @param array<string,mixed> $l
     */
    public static function proposable(array $l): bool
    {
        $s = $l['statut'] ?? '';

        return $s === 'a_valider' || ($s === 'non_confirme' && !empty($l['ia']) && ($l['verdict'] ?? 'non') !== 'non' && !empty($l['famille'])
            && Confirmation::perime((string) ($l['type'] ?? ''), $l['date'] ?? null));
    }

    /** Les comptes qui ont au moins une proposition en attente. @return array<int,int> compte => nombre */
    public static function compteurs(): array
    {
        $out = [];
        foreach (glob(Registre::dossierDeTravail() . '/analyses/*.json') ?: [] as $f) {
            if (preg_match('/^\d+\.json$/', basename($f)) !== 1) {
                continue;   // « 6380.etat.json » (l'état de l'analyse), « .verrou » : pas des analyses
            }
            $compte = (int) basename($f, '.json');
            $n = count(array_filter((array) json_decode((string) file_get_contents($f), true), static fn ($l): bool => is_array($l) && self::proposable($l)
                && Confirmation::refusLigne($l) === null));
            if ($compte > 0 && $n > 0) {
                $out[$compte] = $n;
            }
        }

        return $out;
    }
}
