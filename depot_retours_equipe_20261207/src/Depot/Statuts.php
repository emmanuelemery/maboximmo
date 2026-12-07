<?php
declare(strict_types=1);

namespace Mbi\Depot;

/**
 * LES STATUTS D'UNE PIÈCE (retour de l'équipe, 07/12/2026) : « pas en notre possession », « pas à jour », « pas nécessaire ».
 *
 *  · `possession` (« Pas en notre possession ») et `a_jour` (« Pas à jour », ex. un diagnostic périmé) : la tâche COMPTE COMME EFFECTUÉE (verte, dans le pourcentage), et une TRACE reste
 *    des pièces à peaufiner (`peaufiner()`) : la pièce n'est pas dans le dossier, la personne l'a dit.
 *  · `inutile` (« Pas nécessaire » : Kbis, statuts de société…) : la tâche NE PÈSE PLUS dans le pourcentage (elle sort des pièces comptées).
 *
 * ⚠️ UNE NOTE DE LA PAGE, JAMAIS UN ACTE : rien n'est écrit dans MBI, aucun document n'est créé. Un VRAI document classé prime toujours : une pièce déjà verte ignore son statut.
 * ⚠️ Annulable, par tous les comptes de la fiche (la marque peut venir d'un autre compte du même propriétaire). Un fichier JSON par compte, sous verrou, remplacé d'un bloc ;
 *    chaque pose et chaque annulation s'ajoutent au journal `statuts-journal.jsonl` (rien ne s'y efface).
 */
final class Statuts
{
    public const LIBELLES = [
        'possession' => 'Pas en notre possession',
        'a_jour' => 'Pas à jour',
        'inutile' => 'Pas nécessaire',
    ];

    /** Les deux statuts qui comptent la tâche comme effectuée. */
    public const EFFECTUES = ['possession', 'a_jour'];

    private static function fichier(int $compte): string
    {
        $d = Registre::dossierDeTravail() . '/statuts';
        if (!is_dir($d) && !@mkdir($d, 0750, true) && !is_dir($d)) {
            throw new \RuntimeException('Le dossier des statuts n’est pas accessible.');
        }

        return $d . '/' . $compte . '.json';
    }

    public static function cle(string $famille, int $id, string $piece): string
    {
        return Absences::cle($famille, $id, $piece);
    }

    /** @return array<string,array{statut:string,par:string,le:string}> */
    public static function lire(int $compte): array
    {
        $f = self::fichier($compte);
        if (!is_file($f)) {
            return [];
        }
        $d = json_decode((string) file_get_contents($f), true);
        if (!is_array($d)) {
            throw new \RuntimeException('Un statut enregistré est illisible : rien n’est modifié.');
        }

        return $d;
    }

    /** @param list<int> $comptes @return array<string,array{statut:string,par:string,le:string}> */
    public static function deLaFiche(array $comptes): array
    {
        $out = [];
        foreach ($comptes as $c) {
            $out += self::lire((int) $c);
        }

        return $out;
    }

    /** @param callable(array<string,array<string,mixed>>):array<string,array<string,mixed>> $geste */
    private static function modifier(int $compte, callable $geste): void
    {
        $f = self::fichier($compte);
        $verrou = fopen($f . '.verrou', 'c');
        if ($verrou === false || !flock($verrou, LOCK_EX)) {
            throw new \RuntimeException('Les statuts sont occupés : réessayez.');
        }
        try {
            $d = $geste(self::lire($compte));
            $tmp = $f . '.' . bin2hex(random_bytes(4)) . '.tmp';
            if (file_put_contents($tmp, (string) json_encode($d, JSON_UNESCAPED_UNICODE)) === false || !rename($tmp, $f)) {
                @unlink($tmp);
                throw new \RuntimeException('Le statut n’a pas pu être enregistré.');
            }
        } finally {
            flock($verrou, LOCK_UN);
            fclose($verrou);
        }
    }

    private static function journal(array $ligne): void
    {
        try {
            @file_put_contents(Registre::dossierDeTravail() . '/statuts-journal.jsonl', json_encode($ligne, JSON_UNESCAPED_UNICODE) . "\n", FILE_APPEND | LOCK_EX);
        } catch (\Throwable $e) {
            error_log('[depot/statuts] journal : ' . $e::class);
        }
    }

    /** @param array<string,string> $trace de quoi retrouver la pièce : propriétaire, entité, pièce */
    public static function poser(int $compte, string $cle, string $statut, string $par, array $trace = []): void
    {
        if (!isset(self::LIBELLES[$statut])) {
            throw new \InvalidArgumentException('Statut inconnu.');
        }
        self::modifier($compte, static function (array $d) use ($cle, $statut, $par): array {
            $d[$cle] = ['statut' => $statut, 'par' => $par, 'le' => date('c')];

            return $d;
        });
        self::journal(['le' => date('c'), 'compte' => $compte, 'cle' => $cle, 'statut' => $statut, 'par' => $par] + $trace);
    }

    /** Annule sur TOUS les comptes de la fiche. @param list<int> $comptes @param array<string,string> $trace */
    public static function annuler(array $comptes, string $cle, string $par, array $trace = []): void
    {
        foreach ($comptes as $c) {
            if (isset(self::lire((int) $c)[$cle])) {
                self::modifier((int) $c, static function (array $d) use ($cle): array {
                    unset($d[$cle]);

                    return $d;
                });
                self::journal(['le' => date('c'), 'compte' => (int) $c, 'cle' => $cle, 'statut' => 'annule', 'par' => $par] + $trace);
            }
        }
    }

    /**
     * LA FICHE AVEC SES STATUTS : une pièce non encore en place passe à `valides` (possession, à jour) ou sort des pièces comptées (inutile) ; les totaux sont recalculés
     * (les mêmes que `Groupe::composer`). Une pièce déjà en place n'est pas touchée.
     *
     * @param array<string,mixed> $d la fiche composée @param array<string,array{statut:string,par:string,le:string}> $statuts
     * @return array<string,mixed>
     */
    public static function appliquer(array $d, array $statuts): array
    {
        if ($statuts === []) {
            return $d;
        }
        $poser = static function (array $bloc) use ($statuts): array {
            foreach ($bloc['pieces'] as &$p) {
                $spec = \Mbi\Ged\PiecesGestion::depot((string) $bloc['famille'], (string) $p['cle']);
                $id = $spec === null ? 0 : (int) ($bloc['ancres'][$spec[0]] ?? 0);
                $s = $id > 0 ? ($statuts[self::cle((string) $bloc['famille'], $id, (string) $p['cle'])] ?? null) : null;
                if ($s === null || ($p['etat'] ?? '') === 'valides') {
                    continue;
                }
                $p['statut'] = $s;
                if ($s['statut'] === 'inutile') {
                    $p['compte'] = false;
                } elseif (in_array($s['statut'], self::EFFECTUES, true) && !empty($p['compte'])) {
                    $p['etat'] = 'valides';
                }
            }
            unset($p);

            return Groupe::recompter($bloc);
        };
        $d['proprietaire'] = $poser($d['proprietaire']);
        foreach (['personnes', 'immeubles'] as $k) {
            $d[$k] = array_map($poser, $d[$k] ?? []);
        }
        $d['biens'] = array_map(static function (array $lot) use ($poser): array {
            $lot = $poser($lot);
            $lot['locations'] = array_map($poser, $lot['locations'] ?? []);

            return $lot;
        }, $d['biens']);

        return Groupe::totaux($d);
    }

    /**
     * LA TRACE DES PIÈCES À PEAUFINER : les statuts « pas en notre possession » et « pas à jour » encore posés, tous propriétaires confondus.
     *
     * @return list<array{compte:int,cle:string,statut:string,par:string,le:string}> du plus récent au plus ancien
     */
    public static function peaufiner(): array
    {
        $out = [];
        foreach (glob(Registre::dossierDeTravail() . '/statuts/*.json') ?: [] as $f) {
            $compte = (int) basename($f, '.json');
            $d = json_decode((string) @file_get_contents($f), true);
            foreach (is_array($d) ? $d : [] as $cle => $s) {
                if (in_array($s['statut'] ?? '', self::EFFECTUES, true)) {
                    $out[] = ['compte' => $compte, 'cle' => (string) $cle] + $s;
                }
            }
        }
        usort($out, static fn (array $a, array $b): int => strcmp((string) $b['le'], (string) $a['le']));

        return $out;
    }
}
