<?php
declare(strict_types=1);

namespace Mbi\Depot;

use Mbi\Ged\DriveGestion;
use Mbi\Ged\DriveSyndic;

/**
 * ANALYSER LE DOSSIER D'UN PROPRIÉTAIRE : les noms, puis la lecture des seuls candidats. ⚠️ ELLE PROPOSE : rien n'entre en GED, rien n'est écrit dans OneDrive.
 * ⚠️ SEULEMENT DANS LE DOSSIER DU PROPRIÉTAIRE (confirmé, ou reconnu sans ambiguïté) : jamais une recherche dans le drive de l'agence.
 */
final class Analyseur
{
    public const FICHIERS_MAX = 800;
    public const PROFONDEUR_MAX = 5;
    public const PHOTOS_MAX = 12;

    /** @return array{liste:list<array<string,mixed>>,tronque:bool} */
    public static function fichiers(string $racine): array
    {
        $liste = [];
        $tronque = false;
        $file = [[$racine, 0, '']];
        while ($file !== []) {
            [$dossier, $profondeur, $chemin] = array_shift($file);
            foreach (DriveSyndic::enfants($dossier) as $e) {
                if ($e['dossier']) {
                    if ($profondeur < self::PROFONDEUR_MAX) {
                        $file[] = [$e['id'], $profondeur + 1, ltrim($chemin . '/' . $e['name'], '/')];
                    } else {
                        $tronque = true;
                    }
                } elseif (count($liste) < self::FICHIERS_MAX) {
                    $liste[] = $e + ['chemin' => $chemin];
                } else {
                    $tronque = true;
                }
            }
        }

        return ['liste' => $liste, 'tronque' => $tronque];
    }

    /**
     * @param array<string,mixed> $fiche @param list<string> $ecartes les mots de l'agence
     * @param bool $simulation compte les candidats sans rien lire
     * @param callable():bool $continuer faux : on s'arrête proprement (temps écoulé, arrêt demandé)
     * @return array{fichiers:int,candidats:int,lus:int,deja:int,confirmes:int,a_verifier:int,non:int,echecs:int,tronque:bool}
     */
    public static function proprietaire(int $compte, array $fiche, string $racine, array $ecartes, bool $simulation, callable $continuer): array
    {
        $bilan = ['fichiers' => 0, 'candidats' => 0, 'lus' => 0, 'deja' => 0, 'confirmes' => 0, 'a_verifier' => 0, 'non' => 0, 'echecs' => 0, 'tronque' => false];
        $t = self::fichiers($racine);
        $bilan['fichiers'] = count($t['liste']);
        $bilan['tronque'] = $t['tronque'];
        $connus = Analyses::lire($compte);
        $photos = 0;
        foreach ($t['liste'] as $f) {
            if (!in_array($f['genre'], ['pdf', 'image'], true) || $f['taille'] <= 0 || $f['taille'] > DriveGestion::TAILLE_MAX) {
                continue;
            }
            $c = Candidats::pour($fiche, (string) $f['name'], (string) ($f['chemin'] ?? ''));
            if ($c === null || (!empty($c['sans_lecture']) && ++$photos > self::PHOTOS_MAX)) {
                continue;
            }
            $bilan['candidats']++;
            if (Analyses::dejaLu($connus, $f)) {
                $bilan['deja']++;
                continue;
            }
            if ($simulation) {
                continue;
            }
            if (!$continuer()) {
                break;
            }
            if (!empty($c['sans_lecture'])) {
                $x = $c['cibles'][0];
                Analyses::noter($compte, (string) $f['id'], ['nom' => (string) $f['name'], 'taille' => (int) $f['taille'], 'modifie' => (string) $f['modifie'], 'genre' => (string) $f['genre'],
                    'type' => $c['type'], 'verdict' => 'a_verifier', 'raisons' => ['rangée dans le dossier PHOTOS du propriétaire, qui n’a qu’un logement', 'image non regardée : à vérifier à l’écran'], 'date' => null,
                    'lecture' => 'aucune', 'relu' => true, 'statut' => 'a_valider', 'famille' => $x['famille'], 'piece_cle' => $x['piece_cle'], 'id' => $x['id'], 'cible' => $x['nom'], 'piece' => $x['piece']]);
                $bilan['a_verifier']++;
                continue;
            }
            $copie = null;
            try {
                $copie = DriveGestion::telecharger($f['id']);
                $lu = Ocr::lire($copie['tmp_name'], (string) $f['name']);
                $j = Confirmation::juger($c['type'], $lu['texte'], $c['cibles'], $ecartes);
                if ($j['verdict'] === 'non' && $lu['methode'] === 'OCR') {
                    // un scan couché ou à l'envers : on le relit en le redressant
                    $droit = Ocr::lire($copie['tmp_name'], (string) $f['name'], Ocr::PAGES_MAX, true);
                    $j2 = Confirmation::juger($c['type'], $droit['texte'], $c['cibles'], $ecartes);
                    if ($j2['verdict'] !== 'non') {
                        [$lu, $j] = [$droit, $j2];
                    }
                }
                $cible = null;
                foreach ($c['cibles'] as $x) {
                    $cible = $x['cle'] === $j['cible'] ? $x : $cible;
                }
                $propose = $cible !== null && $j['verdict'] !== 'non';
                Analyses::noter($compte, (string) $f['id'], ['nom' => (string) $f['name'], 'taille' => (int) $f['taille'], 'modifie' => (string) $f['modifie'], 'genre' => (string) $f['genre'],
                    'type' => $c['type'], 'verdict' => $j['verdict'], 'raisons' => $j['raisons'], 'date' => $j['date'] ?? \Mbi\Ged\PiecesAuto::date((string) $f['name']),
                    'lecture' => $lu['methode'] . ', ' . $lu['pages'] . ' page(s)', 'statut' => $propose ? 'a_valider' : 'non_confirme',
                    'au_chemin' => $cible['au_chemin'] ?? false, 'famille' => $cible['famille'] ?? null, 'piece_cle' => $cible['piece_cle'] ?? null, 'id' => $cible['id'] ?? null, 'cible' => $cible['nom'] ?? null, 'piece' => $cible['piece'] ?? null]);
                $bilan['lus']++;
                $bilan[!$propose ? 'non' : ($j['verdict'] === 'confirme' ? 'confirmes' : 'a_verifier')]++;
            } catch (\Throwable $e) {
                // un fichier en échec n'est pas noté « lu » : il sera repris à la prochaine analyse
                $bilan['echecs']++;
                error_log('[depot/analyse] ' . $e::class);
            } finally {
                if ($copie !== null) {
                    @unlink($copie['tmp_name']);
                }
            }
        }

        return $bilan;
    }
}
