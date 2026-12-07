<?php
declare(strict_types=1);

namespace Mbi\Depot;

/**
 * LE JOURNAL D'ACTIVITÉ DE L'ÉQUIPE SUR LA PAGE DE DÉPÔT (Emmanuel, 30/11/2026 : « je dois savoir qui fait quoi, comment et quand » — travail à distance).
 *
 * ⚠️ DES DONNÉES SUR DES SALARIÉES : seules les QUATRE personnes de l'équipe (`ConnexionCode::PERSONNES`) sont notées, sur CETTE PAGE seulement ;
 *    la page et la connexion le leur DISENT ; seul le suivi (`Reglages::SUIVI`) le lit. Aucune adresse de poste, aucun code, aucun contenu de document ou de commentaire.
 * ⚠️ « Voir en tant que » ne s'inscrit jamais au nom de la personne regardée.
 * ⚠️ IL NE CASSE RIEN : une écriture impossible est signalée au journal du serveur, le geste de la personne aboutit.
 * ⚠️ AJOUT SEUL, un fichier par mois dans le coffre ; rien ne s'y réécrit.
 */
final class Journal
{
    public const FUSEAU = 'Europe/Paris';

    /** Les gestes qui ne mettent rien à jour : ils comptent dans les heures, pas dans les mises à jour. */
    public const CONSULTATIONS = ['liste', 'fiche', 'document_vu', 'code', 'connexion', 'deconnexion'];

    public const LIBELLES = [
        'code' => 'Code de connexion envoyé', 'code_echec' => 'Code de connexion NON envoyé', 'connexion' => 'Connexion', 'deconnexion' => 'Déconnexion',
        'liste' => 'Liste ouverte', 'fiche' => 'Fiche ouverte', 'document_vu' => 'Document consulté',
        'document' => 'Document classé', 'deplacement' => 'Document déplacé', 'date' => 'Document daté', 'preavis' => 'Préavis noté', 'preavis_retire' => 'Préavis retiré',
        'vacant' => 'Lot confirmé vacant', 'occupe' => 'Lot noté occupé', 'vendu' => 'Bien noté vendu', 'perte' => 'Perte de gestion notée', 'lot_annule' => 'Réponse sur un lot annulée',
        'fin' => 'Fin de gestion déclarée', 'fin_annulee' => 'Fin de gestion annulée', 'courrier' => 'Courrier de résiliation chargé',
        'commentaire' => 'Commentaire enregistré', 'signalement' => 'Erreur signalée', 'signalement_traite' => 'Signalement traité',
        'aussi' => 'Document rattaché à un autre lot', 'proposition' => 'Proposition traitée', 'dossier' => 'Dossier OneDrive confirmé',
        'statut' => 'Statut de pièce posé', 'statut_annule' => 'Statut de pièce annulé',
        'locataire_retire' => 'Locataire retiré de la page', 'locataire_annule' => 'Retrait de locataire annulé', 'locataire_ajoute' => 'Locataire ajouté sur la page', 'locataire_ajout_retire' => 'Locataire ajouté retiré',
    ];

    public static function suivie(int $id): bool
    {
        return in_array($id, ConnexionCode::PERSONNES, true);
    }

    private static function fichier(string $mois): string
    {
        return Registre::dossierDeTravail() . '/activite-' . $mois . '.jsonl';
    }

    /** @param array<string,mixed> $plus proprietaire, compte, detail, comment */
    public static function ecrire(int $qui, string $geste, bool $reussi = true, array $plus = []): void
    {
        if (!self::suivie($qui)) {
            return;
        }
        try {
            $ligne = ['le' => date('c'), 'qui' => $qui, 'geste' => $geste, 'reussi' => $reussi] + array_filter($plus, static fn ($v): bool => $v !== null && $v !== '' && $v !== 0);
            if (@file_put_contents(self::fichier(gmdate('Y-m')), json_encode($ligne, JSON_UNESCAPED_UNICODE) . "\n", FILE_APPEND | LOCK_EX) === false) {
                error_log('[depot/activite] écriture impossible');
            }
        } catch (\Throwable $e) {
            error_log('[depot/activite] ' . $e::class);
        }
    }

    /**
     * LE GESTE D'UNE DEMANDE : quoi, avec quel détail. null : rien à noter (lecture du OneDrive, aperçu en préparation, page de suivi).
     *
     * @param array<string,mixed> $get @param array<string,mixed> $post @param array<string,mixed> $fichiers
     * @return array{geste:string,detail:string,comment:string}|null
     */
    public static function decrire(string $chemin, string $methode, array $get, array $post, array $fichiers): ?array
    {
        $r = static fn (string $geste, string $detail = '', string $comment = ''): array => ['geste' => $geste, 'detail' => mb_substr($detail, 0, 200), 'comment' => $comment];
        if ($methode === 'GET') {
            if ($chemin === '/depot') {
                return $r((int) ($get['compte'] ?? 0) > 0 ? 'fiche' : 'liste');
            }

            return $chemin === '/depot/document/apercu' && !isset($get['preparer']) ? $r('document_vu', 'document n° ' . (int) ($get['id'] ?? 0)) : null;
        }
        if ($methode !== 'POST') {
            return null;
        }
        $t = static fn (string $k): string => is_string($post[$k] ?? null) ? $post[$k] : '';
        $nomFichier = (string) ($fichiers['fichier']['name'] ?? '');

        return match ($chemin) {
            '/depot/deposer' => $r('document', trim($t('famille') . ' · ' . $t('cle') . ($nomFichier !== '' ? ' · ' . $nomFichier : '')), $t('drive_item') !== '' ? 'depuis le OneDrive' : 'depuis l’ordinateur'),
            '/depot/preavis' => $t('actif') === '1' ? $r('preavis', $t('fin') !== '' ? 'départ le ' . implode('/', array_reverse(explode('-', $t('fin')))) : 'sans date') : $r('preavis_retire'),
            '/depot/lot-vacant' => $r(['1' => 'vacant', 'occupe' => 'occupe', 'vendu' => 'vendu', 'perte' => 'perte'][$t('vacant')] ?? 'lot_annule', 'lot n° ' . (int) ($post['bien'] ?? 0)),
            '/depot/fin-gestion' => match ($t('actif')) {
                '1' => $r('fin', (Etats::CAUSES_DE_FIN[$t('cause')] ?? '') . ($nomFichier !== '' ? ' · avec courrier ' . $nomFichier : ' · sans nouveau courrier'), $nomFichier !== '' ? 'depuis l’ordinateur' : ''),
                'courrier' => $r('courrier', $nomFichier, 'depuis l’ordinateur'),
                default => $r('fin_annulee'),
            },
            '/depot/commentaire' => $r('commentaire'),
            '/depot/statut' => $t('action') === 'annuler' ? $r('statut_annule', trim($t('famille') . ' · ' . $t('cle'))) : $r('statut', trim($t('famille') . ' · ' . $t('cle') . ' · ' . (Statuts::LIBELLES[$t('statut')] ?? ''))),
            '/depot/locataire' => match ($t('action')) {
                'retirer' => $r('locataire_retire'),
                'annuler_retrait' => $r('locataire_annule'),
                'ajouter' => $r('locataire_ajoute', Locataires::TYPES[$t('type')] ?? ''),
                default => $r('locataire_ajout_retire'),
            },
            '/depot/deplacer' => $r('deplacement', 'document n° ' . (int) ($post['id'] ?? 0)),
            '/depot/dater' => $r('date', 'document n° ' . (int) ($post['id'] ?? 0)),
            '/depot/signaler' => $r('signalement'),
            '/depot/signalement/traiter' => $r('signalement_traite'),
            '/depot/aussi' => $r('aussi'),
            '/depot/proposition' => $r('proposition', $t('action') === 'valider' ? 'validée' : 'écartée'),
            '/depot/dossier/confirmer' => $r('dossier'),
            default => null,
        };
    }

    /** Les lignes des `$jours` derniers jours (heure de Paris), de la plus ancienne à la plus récente. @return list<array<string,mixed>> */
    public static function lire(int $jours): array
    {
        $paris = new \DateTimeZone(self::FUSEAU);
        $depuis = (new \DateTimeImmutable('today', $paris))->modify('-' . max(0, $jours - 1) . ' days');
        $out = [];
        $mois = $depuis->modify('-1 day')->format('Y-m');
        $dernier = gmdate('Y-m', time() + 86400);
        while ($mois <= $dernier) {
            $f = self::fichier($mois);
            foreach (is_file($f) ? (file($f, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: []) : [] as $l) {
                $x = json_decode($l, true);
                if (!is_array($x) || !isset($x['le'], $x['qui'], $x['geste'])) {
                    continue;
                }
                $quand = (new \DateTimeImmutable((string) $x['le']))->setTimezone($paris);
                if ($quand >= $depuis) {
                    $out[] = $x + ['quand' => $quand];
                }
            }
            $mois = (new \DateTimeImmutable($mois . '-01'))->modify('+1 month')->format('Y-m');
        }
        usort($out, static fn (array $a, array $b): int => $a['quand'] <=> $b['quand']);

        return $out;
    }
}
