<?php
declare(strict_types=1);

namespace Mbi\Depot;

use Mbi\Ged\PiecesAuto;
use Mbi\Ged\PiecesGestion;

/**
 * QUELS FICHIERS VAUT-IL DE LIRE ? Ceux dont le NOM désigne une pièce INDISPENSABLE (comptée) qui MANQUE ou est à revoir chez ce propriétaire.
 * ⚠️ Les destinations possibles sont TOUTES rendues : c'est la lecture qui départage, jamais « la première trouvée ».
 */
final class Candidats
{
    /** Toutes les entités de la fiche. @param array<string,mixed> $d @return list<array<string,mixed>> */
    private static function blocs(array $d): array
    {
        $blocs = array_merge([$d['proprietaire']], $d['immeubles']);
        foreach ($d['biens'] as $lot) {
            $blocs[] = $lot;
            foreach ($lot['locataires'] as $l) {
                $blocs[] = $l;
            }
        }

        return $blocs;
    }

    /** Un dossier d'ANCIENS locataires : rien de ce qu'il contient n'est proposé à un locataire en place. */
    public static function dossierAncien(string $chemin): bool
    {
        return preg_match('/(?<![a-z])(archives?|anciens?|anciennes?)(?![a-z])/', PiecesAuto::normaliser($chemin)) === 1;
    }

    /**
     * LES PHOTOS : une image posée DIRECTEMENT dans le dossier « PHOTOS » du propriétaire, quand il n'a qu'UN logement. Les copies sont laissées de côté.
     *
     * @param array<string,mixed> $d @return array{type:string,sans_lecture:bool,cibles:list<array<string,mixed>>}|null
     */
    private static function photo(array $d, string $nomFichier, string $chemin): ?array
    {
        if (preg_match('/^(?:\d+ )?photos?$/', PiecesAuto::normaliser($chemin)) !== 1 || preg_match('/\.(jpe?g|png)$/i', $nomFichier) !== 1
            || preg_match('/\b(copier|copie)\b/', PiecesAuto::normaliser($nomFichier)) === 1) {
            return null;
        }
        $locaux = array_values(array_filter($d['biens'], static fn (array $b): bool => !empty($b['local'])));
        if (count($locaux) !== 1) {
            return null;
        }
        $lot = $locaux[0];
        $id = (int) ($lot['ancres']['BIEN'] ?? 0);
        foreach ($lot['pieces'] as $p) {
            if ($p['cle'] === 'photos' && !empty($p['compte']) && $p['etat'] !== 'valides' && $id > 0) {
                return ['type' => 'photo', 'sans_lecture' => true, 'cibles' => [['cle' => 'lot:' . $id, 'libelle' => trim($lot['nom'] . ' ' . $lot['sous_titre']), 'lieu' => true,
                    'famille' => 'lot', 'piece_cle' => 'photos', 'id' => $id, 'nom' => (string) $lot['nom'], 'piece' => (string) $p['libelle']]]];
            }
        }

        return null;
    }

    /**
     * @param array<string,mixed> $d la fiche
     * @return array{type:string,cibles:list<array{cle:string,libelle:string,lieu:bool,famille:string,piece_cle:string,id:int,nom:string,piece:string}>}|null
     */
    public static function pour(array $d, string $nomFichier, string $chemin = ''): ?array
    {
        $photo = self::photo($d, $nomFichier, $chemin);
        if ($photo !== null) {
            return $photo;
        }
        $x = PiecesAuto::deviner($nomFichier);
        if ($x === null || $x[1] === 'photos' || preg_match('/^(mbi_|~\$|\.)/i', $nomFichier) === 1) {
            return null;
        }
        [$famille, $cle, $type] = $x;
        // une pièce d'identité est celle du propriétaire OU d'un locataire : la lecture départage sur le nom
        $familles = $cle === 'identite' && $type === 'cni' ? ['proprietaire', 'locataire'] : [$famille];
        if (self::dossierAncien($chemin)) {
            $familles = array_values(array_diff($familles, ['locataire']));
        }
        $ou = PiecesAuto::normaliser($chemin . ' ' . pathinfo($nomFichier, PATHINFO_FILENAME));
        $cibles = [];
        foreach (self::blocs($d) as $b) {
            if (!in_array($b['famille'], $familles, true)) {
                continue;
            }
            $famille = (string) $b['famille'];
            $spec = PiecesGestion::depot($famille, $cle);
            $id = $spec === null ? 0 : (int) ($b['ancres'][$spec[0]] ?? 0);
            if ($id <= 0 || !isset($spec[1][$type])) {
                continue;
            }
            foreach ($b['pieces'] as $p) {
                if ($p['cle'] === $cle && !empty($p['compte']) && $p['etat'] !== 'valides') {
                    $lieu = $famille === 'lot' || $famille === 'immeuble';
                    $cibles[] = ['cle' => $famille . ':' . $id, 'libelle' => $famille === 'lot' ? trim($b['nom'] . ' ' . $b['sous_titre']) : (string) $b['nom'],
                        'lieu' => $lieu, 'famille' => $famille, 'piece_cle' => $cle, 'id' => $id, 'nom' => (string) $b['nom'], 'piece' => (string) $p['libelle']]
                        // le locataire est-il nommé par le dossier ou le nom du fichier ? (un scan penché ou manuscrit ne rend pas toujours son nom)
                        + ($famille === 'locataire' ? ['au_chemin' => Confirmation::citee(['libelle' => (string) $b['nom'], 'lieu' => false], $ou)] : []);
                }
            }
        }

        return $cibles === [] ? null : ['type' => $type, 'cibles' => $cibles];
    }

    /** La proposition en attente est-elle encore utile : la pièce visée manque-t-elle toujours ? @param array<string,mixed> $d @param array<string,mixed> $l */
    public static function encoreAttendue(array $d, array $l): bool
    {
        foreach (self::blocs($d) as $b) {
            $spec = PiecesGestion::depot((string) $b['famille'], (string) $l['piece_cle']);
            if ($b['famille'] !== $l['famille'] || $spec === null || (int) ($b['ancres'][$spec[0]] ?? 0) !== (int) $l['id']) {
                continue;
            }
            foreach ($b['pieces'] as $p) {
                if ($p['cle'] === $l['piece_cle']) {
                    return $p['etat'] !== 'valides';
                }
            }
        }

        return false;
    }
}
