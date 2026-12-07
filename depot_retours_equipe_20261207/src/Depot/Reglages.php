<?php
declare(strict_types=1);

namespace Mbi\Depot;

/**
 * LA PAGE DE DÉPÔT SEULE (Emmanuel, 25/11/2026) : « cette page est pour les agences de Riom et Chamalières, Noa, Margaux, Mélissa et Amélie uniquement ».
 * Tout ce qui dit QUI et OÙ est ici, et seulement ici. Identifiants relevés dans MBI le 25/11/2026.
 */
final class Reglages
{
    public const HOTE = 'gestion.maboximmo.com';   // adresse PARTAGÉE avec la Gestion : seuls les chemins /depot… sont à cette page
    /** La fermeture des comptes restreints est-elle ACTIVÉE ? Éteinte tant que MBI_DEPOT_FERMETURE ne vaut pas 1 : poser le code ne retire alors aucun accès. */
    public static function fermetureActive(): bool
    {
        return getenv('MBI_DEPOT_FERMETURE') === '1';
    }

    /** La société dont les propriétaires sont ouverts : EMERY IMMOBILIER (`societes.id`), et elle seule (Emmanuel, 25/11/2026). */
    public const SOCIETE = 2;
    /** ET ses agences (`agences.code_agence`) : Riom, Chamalières. Les deux conditions s'exigent. */
    public const AGENCES = ['63-1', '63-2'];
    /** AGENCES PRÊTÉES SUR CETTE PAGE SEULEMENT : Mélissa teste Riom ET Chamalières (accord d'Emmanuel, 28/11/2026) ; ses accès MBI restent ceux de Riom. */
    public const AGENCES_PRETEES = [186 => [5, 6], 171 => [5, 6], 172 => [5, 6], 167 => [5, 6]];

    /** Le métier de document prêté avec elles, sur la page seulement : tous y complètent des dossiers de GESTION. */
    public const METIERS_PRETES = ['gestion'];

    /**
     * Le compte dont les droits ne servent qu'à savoir QU'UNE PIÈCE RÉSERVÉE EXISTE (mandat classé en « transaction », RIB, titre de propriété, taxe foncière) : l'équipe ne les lit pas, la page doit
     * pourtant les dire « en place » (retour de l'équipe, 07/12/2026). Jamais pour lire, nommer ni ouvrir un document.
     */
    public const LECTURE_ETAT = 113;

    /** QUI LIT LE SUIVI DE L'ÉQUIPE (`/depot/suivi`) : Emmanuel seul. */
    public const SUIVI = [113];

    /**
     * RETIRÉS DE LA PAGE (retour de Mélissa du 26/11, recoupé avec les avis d'échéance de décembre) : compte `mandants.id` => motif.
     * ⚠️ MASQUÉS ICI SEULEMENT : rien n'est supprimé ni clos dans MBI (dettes et documents restent, aucune date de fin inventée). Retirer la ligne les fait revenir.
     */
    public const RETIRES = [
        6393 => 'COUSSEGAL : plus en gestion',
        6435 => 'SCI TAMALIKI : lots vendus',
        6530 => 'VANTALON : plus en gestion',
        6864 => 'TARDIF : plus en gestion',
        6592 => 'MORGAT : plus en gestion',
        6468 => 'Succession BEAUMEL : plus en gestion',
        6377 => 'SCI CARINA, 2 rue Porte aux Boeufs seulement : repris par REDON (le compte 25 rue des Forges RESTE)',
        6485 => 'Succession NICOLAS, 106 Blanzat : ancien compte, le lot est sur le compte NICOLAS Michel (avis de décembre)',
    ];

    /** Parmi les RETIRÉS, les gestions PERDUES (montrées grisées sous leur vignette). Les autres retirés sont d'anciens comptes de lots toujours gérés : ce ne sont pas des pertes. */
    public const PERDUS = [6393, 6435, 6530, 6864, 6592, 6468];

    /**
     * LE DERNIER TRIMESTRE AVEC UN LOYER dans les comptes rendus 2026 (mesure du 30/11/2026) : encaissé, sinon appelé (BEAUMEL), sinon la dernière écriture de loyer (VANTALON).
     * ⚠️ CE N'EST PAS LA DATE DE RÉSILIATION : l'écran dit « dernier loyer », jamais « fin le ».
     */
    public const DERNIER_LOYER = [6393 => '2026-T1', 6435 => '2026-T1', 6468 => '2026-T2', 6530 => '2026-T1', 6592 => '2026-T1', 6864 => '2026-T2'];

    /** Le nom montré sur la page quand le mandat a changé de nom (avis d'échéance de décembre, mandat 0298). */
    public const NOMS = [6552 => 'NICOLAS Jean-Paul et Michel'];

    /**
     * restreint : le compte ne peut RIEN ouvrir d'autre dans MBI.  referent : reçoit les signalements, confirme les dossiers OneDrive, garde ses accès habituels.
     */
    public const MEMBRES = [
        186 => ['nom' => 'Noa AUDIER',       'email' => 'noa@emery.immo',     'restreint' => true,  'referent' => false],
        171 => ['nom' => 'Margaux CALCHERA', 'email' => 'margaux@emery.immo', 'restreint' => true,  'referent' => false],
        172 => ['nom' => 'Amélie LAURENT',   'email' => 'amelie@emery.immo',  'restreint' => true,  'referent' => false],
        167 => ['nom' => 'Mélissa ANTUNES',  'email' => 'melissa@emery.immo', 'restreint' => false, 'referent' => true],
        // le superadmin (Emmanuel, 25/11/2026) : mêmes gestes que le référent, avec SON compte ; les signalements par e-mail vont au premier référent de la liste (Mélissa)
        113 => ['nom' => 'Emmanuel EMERY',   'email' => 'emmanuel.emery@regie-emery.com', 'restreint' => false, 'referent' => true],
        177 => ['nom' => 'Pierre-Emmanuel EMERY', 'email' => 'lyon.gestion@agence-emery.com', 'restreint' => false, 'referent' => true],
    ];

    /**
     * Le membre que cette session désigne, par son identifiant OU son adresse : l'un des deux suffit, pour qu'un compte restreint ne s'échappe pas
     * parce que l'autre a changé.
     *
     * @param array<string,mixed>|null $session
     * @return array{id:int,nom:string,email:string,restreint:bool,referent:bool}|null
     */
    public static function membre(?array $session): ?array
    {
        if ($session === null) {
            return null;
        }
        $id = (int) ($session['id_local'] ?? 0);
        $email = strtolower(trim((string) ($session['email'] ?? '')));
        $trouve = null;
        foreach (self::MEMBRES as $cle => $m) {
            if ($cle === $id || ($email !== '' && $email === $m['email'])) {
                $candidat = ['id' => $cle] + $m;
                if ($m['restreint']) {
                    return $candidat;   // la fermeture l'emporte toujours
                }
                $trouve ??= $candidat;
            }
        }

        return $trouve;
    }

    /** @return array{id:int,nom:string,email:string} */
    public static function referent(): array
    {
        foreach (self::MEMBRES as $id => $m) {
            if ($m['referent']) {
                return ['id' => $id, 'nom' => $m['nom'], 'email' => $m['email']];
            }
        }
        throw new \LogicException('Aucun référent déclaré pour la page de dépôt.');
    }
}
