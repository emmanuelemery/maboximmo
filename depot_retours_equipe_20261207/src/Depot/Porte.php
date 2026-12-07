<?php
declare(strict_types=1);

namespace Mbi\Depot;

/**
 * LA PORTE DU DÉPÔT SEUL — en tête du contrôleur frontal, AVANT toute route.
 *
 * ⚠️ LISTE BLANCHE EXACTE : un compte restreint n'ouvre QUE ces adresses, avec CES méthodes. Tout le reste est refusé, y compris les routes ajoutées demain.
 *    Pas de préfixe : `/depot/../ged` ou `/depot/inconnu` ne passent pas.
 * ⚠️ Elle ne couvre que les applications qui exécutent ce fichier. Les autres sites sont fermés par le portier du service de connexion (module DEPOT).
 */
final class Porte
{
    /** chemin exact → méthodes permises */
    public const PERMIS = [
        '/depot'                    => ['GET', 'HEAD'],
        '/depot/drive'              => ['GET'],
        '/depot/document'           => ['GET'],
        '/depot/document/apercu'    => ['GET'],
        '/depot/deposer'            => ['POST'],
        '/depot/signaler'           => ['POST'],
        '/depot/deplacer'           => ['GET', 'POST'],
        '/depot/dater'              => ['POST'],
        '/depot/commentaire'        => ['POST'],
        '/depot/aussi'              => ['POST'],
        '/depot/lot-vacant'         => ['POST'],
        '/depot/preavis'            => ['POST'],
        '/depot/statut'             => ['POST'],
        '/depot/locataire'          => ['POST'],
        '/depot/fin-gestion'        => ['POST'],
        '/depot/proposition'        => ['POST'],
        // la connexion et la sortie
        '/login'                    => ['GET', 'POST'],
        '/logout'                   => ['POST'],
        '/passage/entree'           => ['GET'],
    ];

    /**
     * @param array<string,mixed>|null $session
     * @return array{code:int,entetes:array<string,string>,corps:string}|null null : laisser passer
     */
    public static function filtrer(string $chemin, string $methode, string $hote, ?array $session): ?array
    {
        if ($session === null) {
            return null;   // la route dira « connectez-vous »
        }
        $methode = strtoupper($methode);
        // ⚠️ L'HÔTE NE DÉCIDE DE RIEN : le dépôt vit sur gestion.maboximmo.com, que toute la Gestion utilise. Seul le COMPTE restreint est enfermé.
        $membre = Reglages::membre($session);

        if ($membre !== null && $membre['restreint'] && Reglages::fermetureActive()) {
            if (in_array($methode, self::PERMIS[$chemin] ?? [], true)) {
                return null;
            }
            // une adresse ouverte à la main ramène à la page ; tout le reste (données, envois) est refusé net
            if (($methode === 'GET' || $methode === 'HEAD') && ($chemin === '/' || $chemin === '/ma-journee')) {
                return ['code' => 303, 'entetes' => ['Location' => 'https://' . Reglages::HOTE . '/depot', 'Cache-Control' => 'no-store'], 'corps' => ''];
            }

            return self::refus();
        }
        return null;
    }

    /** @return array{code:int,entetes:array<string,string>,corps:string} */
    private static function refus(): array
    {
        return ['code' => 403, 'entetes' => ['Content-Type' => 'text/html; charset=utf-8', 'Cache-Control' => 'no-store'],
                'corps' => '<!doctype html><html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Accès refusé</title></head>'
                    . '<body style="font:16px system-ui;padding:40px;max-width:520px;margin:auto"><h1 style="font-size:20px">Cette page ne vous est pas ouverte</h1>'
                    . '<p>Votre compte sert uniquement au dépôt de documents.</p><p><a href="https://' . Reglages::HOTE . '/depot">Revenir au dépôt</a></p></body></html>'];
    }
}
