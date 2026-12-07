<?php
declare(strict_types=1);

namespace Mbi\Depot;

/**
 * LES LOCATAIRES RETIRÉS OU AJOUTÉS SUR LA PAGE (retour de l'équipe, 07/12/2026 — exemple : PRO LAMOTHE, le garage reste au nom de Mme BUSSIERE, partie ; la nouvelle locataire n'apparaissait
 * pas et l'ancienne ne pouvait pas être retirée : le dépôt ne pouvait pas se faire correctement).
 *
 *  · « Supprimer ce locataire » : la personne n'est plus locataire de CE lot. Elle quitte la page (ni demandée, ni comptée) ; la ligne du lot la rappelle, avec « Annuler ».
 *  · « Ajouter un locataire » / « Ajouter un colocataire au bail » : une nouvelle personne sur CE lot, avec UNE tâche, le « Dossier de candidature » (tout le dossier en un seul document).
 *
 * ⚠️ DES NOTES DE LA PAGE, PAS DES ACTES (comme `Etats`, `Absences`) : aucun bail n'est clos, aucune fiche de personne n'est créée, aucune date de fin n'est inventée dans MBI.
 *    Le dossier déposé pour un locataire ajouté est un VRAI document de la GED (type « dossier de candidature »), rangé sur le LOT, au nom de la personne (libellé).
 * ⚠️ Rien ne s'efface : une note retirée reste au fichier, marquée `annule_le`.
 */
final class Locataires
{
    /** La famille des blocs « locataire ajouté » : ni un locataire de MBI, ni un tiers. */
    public const FAMILLE = 'locataire_ajoute';

    public const TYPES = ['nouveau' => 'Nouveau locataire', 'colocataire' => 'Colocataire au bail'];

    private static function fichier(): string
    {
        return Registre::dossierDeTravail() . '/locataires.json';
    }

    /** @return array{retraits:array<string,array<string,mixed>>,ajouts:array<string,array<string,mixed>>,suite:int} */
    public static function lire(): array
    {
        $f = self::fichier();
        if (!is_file($f)) {
            return ['retraits' => [], 'ajouts' => [], 'suite' => 0];
        }
        $d = json_decode((string) file_get_contents($f), true);
        if (!is_array($d)) {
            throw new \RuntimeException('Les locataires de la page sont illisibles : rien n’est modifié.');
        }

        return $d + ['retraits' => [], 'ajouts' => [], 'suite' => 0];
    }

    private static function modifier(callable $geste): mixed
    {
        $f = self::fichier();
        $verrou = fopen($f . '.verrou', 'c');
        if ($verrou === false || !flock($verrou, LOCK_EX)) {
            throw new \RuntimeException('Les locataires de la page sont occupés : réessayez.');
        }
        try {
            $d = self::lire();
            $retour = $geste($d);
            $tmp = $f . '.' . bin2hex(random_bytes(4)) . '.tmp';
            if (file_put_contents($tmp, (string) json_encode($d, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)) === false || !rename($tmp, $f)) {
                @unlink($tmp);
                throw new \RuntimeException('Le locataire n’a pas pu être enregistré.');
            }

            return $retour;
        } finally {
            flock($verrou, LOCK_UN);
            fclose($verrou);
        }
    }

    public static function cleRetrait(int $occupation, int $tiers): string
    {
        return $occupation . ':' . $tiers;
    }

    /** Un nom de personne : 2 à 80 signes, espaces réduits. */
    public static function nomValide(string $nom): ?string
    {
        $nom = trim((string) preg_replace('/\s+/u', ' ', $nom));

        return mb_strlen($nom) >= 2 && mb_strlen($nom) <= 80 && preg_match('/[\p{L}]/u', $nom) === 1 ? $nom : null;
    }

    public static function retirer(int $occupation, int $tiers, int $bien, int $compte, string $nom, string $par): void
    {
        self::modifier(static function (array &$d) use ($occupation, $tiers, $bien, $compte, $nom, $par): void {
            $d['retraits'][self::cleRetrait($occupation, $tiers)] = ['occupation' => $occupation, 'tiers' => $tiers, 'bien' => $bien, 'compte' => $compte, 'nom' => $nom, 'par' => $par, 'le' => date('c')];
        });
    }

    public static function annulerRetrait(string $cle): void
    {
        self::modifier(static function (array &$d) use ($cle): void {
            unset($d['retraits'][$cle]);
        });
    }

    /** @return int l'identifiant de la note */
    public static function ajouter(int $bien, int $compte, string $nom, string $type, int $occupation, string $par): int
    {
        return (int) self::modifier(static function (array &$d) use ($bien, $compte, $nom, $type, $occupation, $par): int {
            $id = (int) $d['suite'] + 1;
            $d['suite'] = $id;
            $d['ajouts'][(string) $id] = ['id' => $id, 'bien' => $bien, 'compte' => $compte, 'nom' => $nom, 'type' => $type, 'occupation' => $occupation, 'documents' => [], 'par' => $par, 'le' => date('c')];

            return $id;
        });
    }

    /** @return array<string,mixed>|null une note d'ajout encore en place */
    public static function ajout(int $id): ?array
    {
        $a = self::lire()['ajouts'][(string) $id] ?? null;

        return $a !== null && empty($a['annule_le']) ? $a : null;
    }

    public static function joindre(int $id, int $document): void
    {
        self::modifier(static function (array &$d) use ($id, $document): void {
            if (isset($d['ajouts'][(string) $id])) {
                $d['ajouts'][(string) $id]['documents'][] = $document;
                $d['ajouts'][(string) $id]['documents'] = array_values(array_unique(array_map('intval', $d['ajouts'][(string) $id]['documents'])));
            }
        });
    }

    /** Le locataire ajouté n'est plus sur la page ; ses documents restent en GED. */
    public static function retirerAjout(int $id, string $par): void
    {
        self::modifier(static function (array &$d) use ($id, $par): void {
            if (isset($d['ajouts'][(string) $id]) && empty($d['ajouts'][(string) $id]['annule_le'])) {
                $d['ajouts'][(string) $id]['annule_le'] = date('c');
                $d['ajouts'][(string) $id]['annule_par'] = $par;
            }
        });
    }

    /** Les documents des locataires ajoutés sur ces lots, à nommer. @param list<int> $biens @return list<int> */
    public static function documentsDes(array $biens): array
    {
        $ids = [];
        foreach (self::lire()['ajouts'] as $a) {
            if (empty($a['annule_le']) && in_array((int) $a['bien'], $biens, true)) {
                foreach ($a['documents'] as $doc) {
                    $ids[] = (int) $doc;
                }
            }
        }

        return $ids;
    }

    /**
     * LA FICHE AVEC SES LOCATAIRES RETIRÉS ET AJOUTÉS — AVANT `Etats::appliquer` (qui compose les personnes et les locations à partir de `biens[].locataires`).
     *
     * @param array<string,mixed> $d la fiche réunie @param array<int,array{nom:string,depot:string,date:?string}> $meta les documents des locataires ajoutés, par identifiant
     * @return array<string,mixed> chaque lot porte `retires` (ceux que la page ne demande plus) et `ajoutes` (le nombre de locataires ajoutés)
     */
    public static function appliquer(array $d, array $meta = []): array
    {
        $n = self::lire();
        foreach ($d['biens'] as &$lot) {
            $bien = (int) $lot['ancres']['BIEN'];
            $gardes = $retires = [];
            foreach ($lot['locataires'] as $l) {
                $cle = self::cleRetrait((int) $l['ancres']['OCCUPATION'], (int) $l['ancres']['TIERS']);
                if (isset($n['retraits'][$cle])) {
                    $retires[$cle] = $n['retraits'][$cle];
                } else {
                    $gardes[] = $l;
                }
            }
            $ajoutes = 0;
            foreach ($n['ajouts'] as $a) {
                if ((int) $a['bien'] !== $bien || !empty($a['annule_le'])) {
                    continue;
                }
                $docs = [];
                foreach ($a['documents'] as $id) {
                    if (isset($meta[(int) $id])) {
                        $docs[] = ['id' => (int) $id, 'date' => $meta[(int) $id]['date'] ?? null] + $meta[(int) $id];
                    }
                }
                $piece = ['cle' => 'dossier', 'libelle' => 'Dossier de candidature', 'compte' => true, 'etat' => $docs === [] ? 'manquantes' : 'valides',
                    'cause' => null, 'datee' => false, 'multiple' => true, 'documents' => $docs];
                $gardes[] = ['nom' => (string) $a['nom'], 'sous_titre' => self::TYPES[$a['type']] ?? 'Locataire ajouté', 'url' => '', 'famille' => self::FAMILLE,
                    'ancres' => ['TIERS' => -(int) $a['id'], 'OCCUPATION' => -(int) $a['id'], 'AJOUT' => (int) $a['id']],
                    'pieces' => [$piece], 'attendues' => 1, 'valides' => $docs === [] ? 0 : 1, 'ajout' => true, 'type_ajout' => (string) $a['type'],
                    'note' => ['par' => (string) $a['par'], 'le' => (string) $a['le']]];
                $ajoutes++;
            }
            $lot['locataires'] = $gardes;
            $lot['retires'] = array_values($retires);
            $lot['ajoutes'] = $ajoutes;
        }
        unset($lot);

        return $d;
    }

    /** Ce locataire (occupation, tiers) est-il dans la fiche composée ? @param array<string,mixed> $d @return array{bien:int,nom:string,lot:string}|null */
    public static function dansLaFiche(array $d, int $occupation, int $tiers): ?array
    {
        foreach ($d['biens'] as $lot) {
            foreach ($lot['locataires'] as $l) {
                if ((int) $l['ancres']['OCCUPATION'] === $occupation && (int) $l['ancres']['TIERS'] === $tiers) {
                    return ['bien' => (int) $lot['ancres']['BIEN'], 'nom' => (string) $l['nom'], 'lot' => (string) $lot['nom']];
                }
            }
        }

        return null;
    }

    /** Ce retrait est-il noté pour un lot de cette fiche ? @param array<string,mixed> $d @return array<string,mixed>|null */
    public static function retraitDeLaFiche(array $d, string $cle): ?array
    {
        foreach ($d['biens'] as $lot) {
            foreach ($lot['retires'] ?? [] as $r) {
                if (self::cleRetrait((int) $r['occupation'], (int) $r['tiers']) === $cle) {
                    return $r;
                }
            }
        }

        return null;
    }
}
