<?php
declare(strict_types=1);

namespace Mbi\Depot;

use Mbi\Acces\Identite;
use Mbi\Acces\Portee;
use Mbi\Acces\Lecture;
use Mbi\Ged\DriveGestion;
use Mbi\Ged\DriveSyndic;
use Mbi\Ged\PiecesGestion;
use Mbi\Ui\GedDepot;
use Mbi\Ui\Jeton;

/**
 * TOUTES LES ADRESSES `/depot…`. Chaque demande repasse les mêmes contrôles, dans cet ordre : un membre → un propriétaire de Riom ou Chamalières
 * lisible par SA session → pour un document, un objet ou un fichier du OneDrive : appartient-il à CE propriétaire ?
 * ⚠️ L'adresse et les champs envoyés ne sont jamais un passe-droit : tout est relu ici.
 */
final class Controleur
{
    private const INTROUVABLE = 'Introuvable, ou hors de la page de dépôt.';

    /** @param array<string,mixed> $moi la session @param array<string,mixed> $get @param array<string,mixed> $post @param array<string,mixed> $fichiers */
    /** Pour le journal de CE geste : le motif d'un refus, et ce que le geste a fait. */
    private static string $motif = '';
    private static string $precision = '';

    public static function traiter(string $chemin, string $methode, array $moi, array $get, array $post, array $fichiers): void
    {
        self::$motif = self::$precision = '';
        $membre = Reglages::membre($moi);
        if ($membre === null) {
            self::json(['erreur' => 'La page de dépôt ne vous est pas ouverte.'], 403);
            return;
        }
        $ident = Identite::deSession($moi);
        // ⚠️ prêté au compte qui EST ce membre, et à lui seul ; retiré à la fin du geste
        $pret = (int) $ident->idLocal === $membre['id'] ? (Reglages::AGENCES_PRETEES[$membre['id']] ?? []) : [];
        if ($pret !== []) {
            Portee::preter($membre['id'], $pret, Reglages::METIERS_PRETES);
        }
        Chrono::demarrer(self::nomDuGeste($chemin, $methode, $get, $post));
        try {
            self::aiguiller($chemin, $methode, $moi, $membre, $ident, $get, $post, $fichiers);
        } finally {
            self::journaliser($moi, $membre, $ident, $chemin, $methode, $get, $post, $fichiers);   // avant de rendre le prêt : le nom du propriétaire se lit avec lui
            if ($pret !== []) {
                Portee::preter($membre['id'], []);
            }
            Chrono::finir((int) (http_response_code() ?: 200));
        }
    }

    /** Le journal d'activité de l'équipe (`Journal`) : jamais pendant « Voir en tant que », et il ne fait jamais échouer le geste. */
    private static function journaliser(array $moi, array $membre, Identite $ident, string $chemin, string $methode, array $get, array $post, array $fichiers): void
    {
        try {
            if (!empty($moi['impersonating']) || !Journal::suivie((int) $membre['id']) || (int) $ident->idLocal !== (int) $membre['id']) {
                return;
            }
            $g = Journal::decrire($chemin, $methode, $get, $post, $fichiers);
            if ($g === null) {
                return;
            }
            $compte = (int) (($methode === 'POST' ? ($post['compte'] ?? 0) : ($get['compte'] ?? 0)));
            $nom = $compte > 0 ? (string) (Lecture::ligne($ident, 'mandants', ['id' => $compte])['libelle'] ?? '') : '';
            if ($chemin === '/depot/lot-vacant' && (int) ($post['bien'] ?? 0) > 0) {
                $lot = trim((string) (Lecture::ligne($ident, 'biens', ['id' => (int) $post['bien']])['designation'] ?? ''));
                $g['detail'] = $lot !== '' ? $lot . ' (' . $g['detail'] . ')' : $g['detail'];
            }
            $reussi = (int) (http_response_code() ?: 200) < 400;
            if ($reussi && self::$precision !== '') {
                $g['detail'] = self::$precision;
            }
            Journal::ecrire((int) $membre['id'], $g['geste'], $reussi, ['compte' => $compte, 'proprietaire' => $nom, 'detail' => $g['detail'], 'comment' => $g['comment'],
                'motif' => $reussi ? '' : mb_substr(self::$motif, 0, 400)]);
        } catch (\Throwable $e) {
            error_log('[depot/activite] ' . $e::class);
        }
    }

    /** Le suivi de l'équipe, réservé (`Reglages::SUIVI`). */
    private static function suivi(array $moi, array $membre, array $get): void
    {
        if (!in_array((int) $membre['id'], Reglages::SUIVI, true) || !empty($moi['impersonating'])) {
            self::json(['erreur' => 'Cette page est réservée.'], 403);
            return;
        }
        $jours = (int) ($get['jours'] ?? 7);
        $jours = in_array($jours, [1, 7, 14, 31], true) ? $jours : 7;
        self::html(Suivi::rendre(Journal::lire($jours), $jours), 200);
    }

    /** Le geste, pour le chronométrage : des mots d'une liste fermée, jamais une valeur venue de la demande. */
    private static function nomDuGeste(string $chemin, string $methode, array $get, array $post): string
    {
        if ($chemin === '/depot/drive') {
            $a = (string) ($get['a'] ?? 'liste');

            return 'onedrive:' . (in_array($a, ['liste', 'dossier', 'choisir', 'fichier'], true) ? $a : 'autre');
        }
        if ($chemin === '/depot') {
            return (int) ($get['compte'] ?? 0) > 0 ? 'page:proprietaire' : 'page:liste';
        }
        if ($chemin === '/depot/deposer') {
            return (string) ($post['drive_item'] ?? '') !== '' ? 'deposer:onedrive' : 'deposer:ordinateur';
        }
        $connus = ['/depot/deplacer' => 'deplacer', '/depot/dater' => 'dater', '/depot/proposition' => 'proposition', '/depot/commentaire' => 'commentaire', '/depot/aussi' => 'aussi', '/depot/lot-vacant' => 'lot-vacant', '/depot/preavis' => 'preavis', '/depot/fin-gestion' => 'fin-gestion', '/depot/document' => 'document', '/depot/document/apercu' => 'document:apercu', '/depot/signaler' => 'signaler',
            '/depot/dossier/confirmer' => 'dossier:confirmer', '/depot/signalement/traiter' => 'signalement:traiter', '/depot/absent' => 'absent', '/depot/analyse' => 'analyse', '/depot/statut' => 'statut', '/depot/locataire' => 'locataire'];

        return $connus[$chemin] ?? 'autre';
    }

    private static function aiguiller(string $chemin, string $methode, array $moi, array $membre, Identite $ident, array $get, array $post, array $fichiers): void
    {
        try {
            if ($methode === 'GET' || $methode === 'HEAD') {
                match ($chemin) {
                    '/depot' => self::page($moi, $membre, $ident, (int) ($get['compte'] ?? 0)),
                    '/depot/drive' => self::drive($membre, $ident, $get),
                    '/depot/suivi' => self::suivi($moi, $membre, $get),
                    '/depot/document' => self::document($ident, $get),
                    '/depot/document/apercu' => self::apercu($ident, $get),
                    '/depot/deplacer' => self::destinations($membre, $ident, $get),
                    '/depot/analyse' => self::analyseEtat($ident, $get),
                    default => self::json(['erreur' => 'Page inconnue.'], 404),
                };
                return;
            }
            if ($methode !== 'POST') {
                self::json(['erreur' => 'Méthode refusée.'], 405);
                return;
            }
            if (!empty($moi['impersonating'])) {
                self::json(['erreur' => 'Pendant « Voir en tant que », rien ne s’enregistre. Rien n’a été modifié.'], 403);
                return;
            }
            if (!Jeton::verifier(isset($post['csrf']) ? (string) $post['csrf'] : null)) {
                self::json(['erreur' => 'Jeton de sécurité expiré : rechargez la page. Rien n’a été enregistré.'], 403);
                return;
            }
            match ($chemin) {
                '/depot/deposer' => self::deposer($ident, $post, $fichiers),
                '/depot/signaler' => self::signaler($membre, $ident, $post),
                '/depot/deplacer' => self::deplacer($membre, $ident, $post),
                '/depot/dater' => self::dater($membre, $ident, $post),
                '/depot/commentaire' => self::commenter($membre, $ident, $post),
                '/depot/aussi' => self::aussi($ident, $post),
                '/depot/lot-vacant' => self::lotVacant($membre, $ident, $post),
                '/depot/preavis' => self::preavis($membre, $ident, $post),
                '/depot/fin-gestion' => self::finDeGestion($membre, $ident, $post, $fichiers),
                '/depot/proposition' => self::proposition($membre, $ident, $post),
                '/depot/dossier/confirmer' => self::confirmer($membre, $ident, $post),
                '/depot/signalement/traiter' => self::traiterSignalement($membre, $post),
                '/depot/analyse' => self::analyser($membre, $ident, $post),
                '/depot/absent' => self::absent($membre, $ident, $post),
                '/depot/statut' => self::statutDePiece($membre, $ident, $post),
                '/depot/locataire' => self::locataire($membre, $ident, $post),
                default => self::json(['erreur' => 'Geste inconnu.'], 404),
            };
        } catch (\InvalidArgumentException | \DomainException $e) {
            self::$motif = $e->getMessage();
            self::json(['erreur' => $e->getMessage()], 400);
        } catch (\Throwable $e) {
            self::$motif = 'Panne : ' . $e::class;
            error_log('[depot] ' . $e::class . ' : ' . $e->getMessage());
            self::json(['erreur' => 'La demande n’a pas abouti. Rien n’a été modifié.'], 503);
        }
    }

    // ── LE PÉRIMÈTRE ─────────────────────────────────────────────────────────

    /** Les agences de Riom et Chamalières que CETTE personne peut lire. @return list<array{id:int,nom:string}> */
    public static function agences(Identite $ident): array
    {
        return Chrono::etape('acces', static fn (): array => self::lireAgences($ident));
    }

    /** @return list<array{id:int,nom:string}> */
    private static function lireAgences(Identite $ident): array
    {
        $out = [];
        foreach (GedDepot::perimetres($ident) as $a) {
            $l = Lecture::ligne($ident, 'agences', ['id' => (int) $a['id']]);
            if ($l !== null && (int) ($l['id_societe'] ?? 0) === Reglages::SOCIETE && in_array((string) ($l['code_agence'] ?? ''), Reglages::AGENCES, true)) {
                $out[] = ['id' => (int) $a['id'], 'nom' => (string) $a['nom']];
            }
        }

        return $out;
    }

    /** Le propriétaire demandé, s'il est de Riom ou Chamalières ET lisible. @return array{agence:int,donnees:array<string,mixed>}|null */
    public static function proprietaire(Identite $ident, int $compte): ?array
    {
        $m = $compte > 0 ? Lecture::ligne($ident, 'mandants', ['id' => $compte]) : null;
        $agence = (int) ($m['id_agence'] ?? 0);
        if ($agence <= 0 || isset(Reglages::RETIRES[$compte]) || !in_array($agence, array_column(self::agences($ident), 'id'), true)) {
            return null;
        }
        $parId = [];
        foreach (self::mandants($ident) as $x) {
            $parId[(int) $x['id']] = $x;
        }
        $membres = Groupe::membresParmi(array_values($parId), $compte);
        $fiches = [];
        foreach ($membres as $id) {
            $d = Chrono::etape('fiche', static fn (): ?array => PiecesGestion::pour($ident, $id, self::lectureEtat()));
            if ($d !== null) {
                $fiches[$id] = ['agence' => (int) $parId[$id]['id_agence'], 'donnees' => $d];
            }
        }
        if ($fiches === []) {
            return null;
        }
        $r = Groupe::fusionner($fiches);
        $nom = Noms::impose(array_keys($fiches));
        if ($nom !== null) {
            $r['donnees']['proprietaire']['nom'] = $nom;
        }
        // quel immeuble porte quel logement : de quoi faire une carte par immeuble
        $r['donnees']['immeuble_du_bien'] = [];
        foreach (\Mbi\Ged\Liste::parmi($ident, 'biens', 'id', array_map(static fn (array $l): int => (int) $l['ancres']['BIEN'], $r['donnees']['biens'])) as $b) {
            $r['donnees']['immeuble_du_bien'][(int) $b['id']] = (int) ($b['id_immeuble'] ?? 0);
        }

        // lot vacant, préavis et dernier loyer : sur la fiche réunie
        $ids = array_map(static fn (array $l): int => (int) $l['ancres']['BIEN'], $r['donnees']['biens']);
        // les locataires RETIRÉS ou AJOUTÉS sur la page (avant la composition des personnes et des locations, que `Etats::appliquer` refait)
        $meta = [];
        $docsAjoutes = Locataires::documentsDes($ids);
        foreach ($docsAjoutes === [] ? [] : \Mbi\Ged\Liste::documents($ident, $docsAjoutes) as $x) {
            $libelle = trim((string) ($x['libelle'] ?? ''));
            $meta[(int) $x['id']] = ['nom' => $libelle !== '' ? $libelle : \Mbi\Ged\NomGed::visible((string) $x['nom_fichier']), 'depot' => substr((string) ($x['created_at'] ?? ''), 0, 10),
                'date' => substr((string) ($x['date_doc'] ?? ''), 0, 10) ?: null];
        }
        $r['donnees'] = Locataires::appliquer($r['donnees'], $meta);
        $baux = [];
        foreach (\Mbi\Ged\Liste::parmi($ident, 'baux', 'id_bien', $ids) as $b) {
            $baux[(int) $b['id_bien']][] = $b;
        }
        $natures = [];
        foreach (\Mbi\Ged\Liste::parmi($ident, 'biens', 'id', $ids) as $b) {
            $natures[(int) $b['id']] = (string) ($b['nature_code'] ?? '');
        }
        $r['donnees'] = Etats::appliquer($r['donnees'], Registre::etatsDesLots(), array_map(static fn (array $l): array => Loyers::de($l), $baux), $natures);
        // les statuts de pièce : « pas en notre possession » / « pas à jour » comptent comme effectués, « pas nécessaire » sort du pourcentage
        $r['donnees'] = Statuts::appliquer($r['donnees'], Statuts::deLaFiche(array_map('intval', $r['donnees']['comptes'] ?? array_keys($fiches))));
        $r['donnees']['fin'] = Registre::finDeGestion(array_keys($fiches));
        $r['donnees']['courrier'] = Registre::courrierDeResiliation(array_keys($fiches));

        return $r;
    }

    /**
     * L'identité qui ne sert qu'à savoir QU'UN DOCUMENT RÉSERVÉ EXISTE (mandat classé en « transaction », RIB, titre, taxe foncière) : jamais à le lire ni à le nommer (`PiecesGestion::pour`).
     * ⚠️ Un compte clos ou illisible ne donne rien : la fiche se calcule alors avec les seuls droits de la personne (les pièces réservées y restent manquantes), jamais en panne.
     */
    private static function lectureEtat(): ?Identite
    {
        try {
            return new Identite(Reglages::LECTURE_ETAT);
        } catch (\Throwable $e) {
            error_log('[depot/etat] ' . $e::class);

            return null;
        }
    }

    /** Les comptes de la page : ceux de ses agences, moins les RETIRÉS. @return list<array<string,mixed>> */
    private static function mandants(Identite $ident): array
    {
        $l = \Mbi\Ged\Liste::parmi($ident, 'mandants', 'id_agence', array_column(self::agences($ident), 'id'));

        return array_values(array_filter($l, static fn (array $m): bool => !isset(Reglages::RETIRES[(int) $m['id']])));
    }

    /** Les comptes du même propriétaire (au moins celui-ci). @return list<int> */
    private static function membres(Identite $ident, int $compte): array
    {
        return Groupe::membresParmi(self::mandants($ident), $compte) ?: [$compte];
    }

    /** Un seul commentaire par propriétaire : là où il a déjà été écrit, sinon sur le compte principal. */
    private static function cleCommentaire(Identite $ident, int $compte): int
    {
        $membres = self::membres($ident, $compte);
        foreach ($membres as $id) {
            if (Registre::commentaire($id) !== null) {
                return $id;
            }
        }

        return $membres[0];
    }

    /** @return array{agence:int,donnees:array<string,mixed>} */
    private static function exiger(Identite $ident, int $compte): array
    {
        return self::proprietaire($ident, $compte) ?? throw new \DomainException(self::INTROUVABLE);
    }

    /**
     * LE CONTRÔLE LÉGER, pour parcourir le OneDrive : les MÊMES conditions que la fiche (`PiecesGestion::pour` : propriétaire lisible, non clos,
     * avec un mandat de gestion en cours), de Riom ou Chamalières — sans lire ses biens, ses locataires ni ses documents.
     * ⚠️ Déposer, voir un document et signaler gardent la fiche complète : eux doivent savoir ce qui appartient au propriétaire.
     * ⚠️ SI LA RÈGLE « EN GESTION » CHANGE DANS `PiecesGestion::pour`, ELLE CHANGE ICI.
     */
    public static function enGestion(Identite $ident, int $compte): bool
    {
        return Chrono::etape('droit', static function () use ($ident, $compte): bool {
            $m = $compte > 0 ? Lecture::ligne($ident, 'mandants', ['id' => $compte]) : null;
            $agence = (int) ($m['id_agence'] ?? 0);
            if ($m === null || ($m['date_fin'] ?? null) !== null || $agence <= 0 || isset(Reglages::RETIRES[$compte]) || !in_array($agence, array_column(self::agences($ident), 'id'), true)) {
                return false;
            }
            $jour = date('Y-m-d');
            foreach (\Mbi\Ged\Liste::parmi($ident, 'mandats', 'id_mandant', [$compte]) as $x) {
                if ((string) ($x['type_code'] ?? '') === 'gestion'
                    && (($x['date_debut'] ?? null) === null || substr((string) $x['date_debut'], 0, 10) <= $jour)
                    && (($x['date_fin'] ?? null) === null || substr((string) $x['date_fin'], 0, 10) >= $jour)) {
                    return true;
                }
            }

            return false;
        });
    }

    private static function exigerDroit(Identite $ident, int $compte): void
    {
        if (!self::enGestion($ident, $compte)) {
            throw new \DomainException(self::INTROUVABLE);
        }
    }

    /** Toutes les entités de la page. @param array<string,mixed> $d @return list<array<string,mixed>> */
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

    /** Les documents montrés pour ce propriétaire : id → [nom, entité, pièce]. @param array<string,mixed> $d @return array<int,array{nom:string,entite:string,piece:string}> */
    public static function documentsDe(array $d): array
    {
        $out = [];
        if (!empty($d['courrier'])) {   // le courrier de résiliation chargé ici se relit ici
            $out[(int) $d['courrier']['document']] = ['nom' => (string) $d['courrier']['nom'], 'entite' => (string) $d['proprietaire']['nom'], 'piece' => 'Courrier de résiliation'];
        }
        foreach (self::blocs($d) as $b) {
            foreach ($b['pieces'] as $p) {
                foreach ($p['documents'] as $doc) {
                    if (empty($doc['cache'])) {   // un document réservé (l'état seul se montre) ne s'ouvre, ne se date et ne se déplace pas
                        $out[(int) $doc['id']] = ['nom' => (string) ($doc['nom'] ?? ''), 'entite' => (string) $b['nom'], 'piece' => (string) $p['libelle']];
                    }
                }
            }
        }

        return $out;
    }

    /** L'objet visé par un dépôt est-il une entité de CE propriétaire ? @param array<string,mixed> $d */
    public static function objetDuProprietaire(array $d, string $famille, string $cle, int $idObjet): bool
    {
        $spec = PiecesGestion::depot($famille, $cle);
        if ($spec === null || $idObjet <= 0) {
            return false;
        }
        foreach (self::blocs($d) as $b) {
            if ($b['famille'] === $famille && (int) ($b['ancres'][$spec[0]] ?? 0) === $idObjet) {
                return true;
            }
        }

        return false;
    }

    // ── LA PAGE ──────────────────────────────────────────────────────────────

    private static function page(array $moi, array $membre, Identite $ident, int $compte): void
    {
        $agences = self::agences($ident);
        $p = $compte > 0 ? self::proprietaire($ident, $compte) : null;
        if ($compte > 0 && $p === null) {
            self::html(Page::rendre($moi, $membre, ['agences' => $agences, 'introuvable' => true]), 404);
            return;
        }
        $liste = [];
        if ($p === null) {
            foreach ($agences as $a) {
                foreach (Chrono::etape('liste_proprietaires', static fn (): array => \Mbi\Ged\Remplissage::liste(self::lectureEtat() ?? $ident, 'proprietaire', $a['id'])) as $ligne) {
                    if (preg_match('/compte=(\d+)/', (string) $ligne['url'], $n) !== 1 || !isset(Reglages::RETIRES[(int) $n[1]])) {
                        $liste[$ligne['url']] = $ligne;
                    }
                }
            }
            $cles = [];
            foreach (self::mandants($ident) as $m) {
                $cles[(int) $m['id']] = Groupe::cle($m);
            }
            $liste = Groupe::liste(array_values($liste), $cles);
            $liste = self::tauxDuDossier($liste);
            $liste = Noms::ranger($liste);
        }
        // une seule liste pour les deux agences ; chaque ligne dit la sienne (et la recherche la trouve)
        if ($p === null) {
            $nomAgence = [];
            foreach ($agences as $a) {
                $nomAgence[(int) $a['id']] = (string) preg_replace('/^(Agence|EMERY IMMO)\s+/u', '', (string) $a['nom']);
            }
            $agenceDuCompte = [];
            foreach (self::mandants($ident) as $m) {
                $agenceDuCompte[(int) $m['id']] = $nomAgence[(int) ($m['id_agence'] ?? 0)] ?? '';
            }
            foreach ($liste as &$ligne) {
                $ligne['agence_nom'] = implode(' + ', array_unique(array_filter(array_map(static fn ($id): string => $agenceDuCompte[(int) $id] ?? '', $ligne['comptes'] ?? []))));
            }
            unset($ligne);
        }
        // les propriétaires en fin de gestion quittent la liste active (et avec elle : lots à confirmer, préavis, propositions)
        $finis = [];
        foreach ($liste as $k => $ligne) {
            $siens = array_map('intval', $ligne['comptes'] ?? []);
            $fin = Registre::finDeGestion($siens);
            if ($fin !== null) {
                $finis[] = ['compte' => (int) ($ligne['comptes'][0] ?? 0), 'nom' => (string) $ligne['nom'], 'courrier' => Registre::courrierDeResiliation($siens) !== null] + $fin;
                unset($liste[$k]);
            }
        }
        $liste = array_values($liste);
        $signalements = Registre::ouverts();
        if ($p !== null) {
            $compte = (int) $p['donnees']['compte']['id'];
        }
        $vue = [
            'agences' => $agences, 'proprietaires' => $liste, 'donnees' => $p['donnees'] ?? null,
            // ⚠️ SEULEMENT LE DOSSIER DÉJÀ CONNU : s'il faut le chercher dans OneDrive, la page s'affiche d'abord et le panneau le cherche ensuite
            'dossier' => $p === null ? null : self::dossierConnu($ident, $compte),
            'commentaire' => $p === null ? null : Registre::commentaire(self::cleCommentaire($ident, $compte)),
            'propositions' => $p === null || !empty($p['donnees']['fin']) ? [] : self::propositionsDe($p['donnees'], $compte),
            'compteurs' => $p === null ? Analyses::compteurs() : [],
            'absences' => $p === null ? [] : Absences::deLaFiche(array_map('intval', $p['donnees']['comptes'] ?? [$compte])),
            'statuts_actifs' => $p !== null,
            'analyse' => $p === null ? null : EtatAnalyse::lire($compte),
            'ecartes' => $p === null || !empty($p['donnees']['fin']) ? [] : self::ecartesDe($p['donnees'], $compte),
            // le référent voit tous les signalements ouverts ; les autres, seulement la marque « Signalé » sur les documents
            'departs' => $p === null ? self::departs($liste) : [],
            'vacances' => $p === null ? Chrono::etape('vacances', static fn (): array => Vacances::pour($ident, $liste)) : [],
            'perdus' => $p === null ? self::perdus($ident) : [],
            'finis' => $finis,
            'signalements' => $membre['referent'] ? $signalements : [],
            'signales' => array_values(array_unique(array_map(static fn (array $s): int => (int) $s['document'], $signalements))),
        ];
        self::html(Chrono::etape('rendu', static fn (): string => Page::rendre($moi, $membre, $vue)), 200);
    }

    /** Les propriétaires dont la gestion est perdue, des seules agences que la personne lit : leur nom et leurs lots, sans lien (leur fiche reste fermée). @return list<array{nom:string,lots:string,motif:string}> */
    /**
     * LE TAUX DE LA LISTE = CELUI DU DOSSIER ENTIER (celui de la fiche et de la rubrique du Pilotage), pas les seules pièces du propriétaire : sans cela la liste dit « 2 / 4 » quand la fiche dit « 7 / 28 ».
     * Lu dans le dernier calcul (`Avancement::lire`, rafraîchi toutes les 30 minutes) ; un propriétaire qui n'y figure pas garde son chiffre.
     *
     * @param list<array<string,mixed>> $liste @return list<array<string,mixed>>
     */
    private static function tauxDuDossier(array $liste): array
    {
        try {
            $av = Avancement::lire();
        } catch (\Throwable $e) {
            return $liste;
        }
        $par = [];
        foreach ($av['proprietaires'] ?? [] as $x) {
            $par[(int) $x['compte']] = $x;
        }
        foreach ($liste as &$l) {
            $x = $par[(int) ($l['comptes'][0] ?? 0)] ?? null;
            if ($x !== null && (int) $x['attendues'] > 0) {
                $l['valides'] = (int) $x['valides'];
                $l['attendues'] = (int) $x['attendues'];
                $l['pct'] = Avancement::pourcent((int) $x['valides'], (int) $x['attendues']);
            }
        }
        unset($l);

        return $liste;
    }

    private static function perdus(Identite $ident): array
    {
        $agences = array_column(self::agences($ident), 'id');
        $out = [];
        foreach (\Mbi\Ged\Liste::parmi($ident, 'mandants', 'id', Reglages::PERDUS) as $m) {
            $id = (int) $m['id'];
            if (!in_array($id, Reglages::PERDUS, true) || !in_array((int) ($m['id_agence'] ?? 0), $agences, true)) {
                continue;
            }
            $lots = [];
            foreach (\Mbi\Ged\Liste::parmi($ident, 'biens', 'id_mandant', [$id]) as $b) {
                $lots[] = trim((string) ($b['designation'] ?? ''));
            }
            $dernier = Reglages::DERNIER_LOYER[$id] ?? '';
            $out[] = ['nom' => Noms::affiche((string) ($m['libelle'] ?? '')), 'lots' => implode(' ; ', array_filter($lots)), 'motif' => (string) (Reglages::RETIRES[$id] ?? '')
                . ' · ' . ($dernier !== '' ? 'dernier loyer au ' . Etats::nomDuTrimestre($dernier) . ' (comptes rendus)' : 'date de fin inconnue')];
        }
        usort($out, static fn (array $a, array $b): int => Noms::cle($a['nom']) <=> Noms::cle($b['nom']));

        return $out;
    }

    /** Les préavis des propriétaires DE CETTE LISTE, la date la plus proche d'abord. @param list<array<string,mixed>> $liste @return list<array<string,mixed>> */
    private static function departs(array $liste): array
    {
        $ici = [];
        foreach ($liste as $l) {
            foreach ($l['comptes'] ?? [] as $id) {
                $ici[(int) $id] = (string) $l['nom'];
            }
        }
        $out = [];
        foreach (Registre::etatsDesLots()['preavis'] as $x) {
            if (isset($ici[(int) $x['compte']])) {
                $out[] = ['proprietaire' => $ici[(int) $x['compte']]] + $x;
            }
        }
        usort($out, static fn (array $a, array $b): int => strcmp((string) $a['fin'], (string) $b['fin']));

        return $out;
    }

    // ── LE ONEDRIVE, ENFERMÉ DANS LE DOSSIER CONFIRMÉ ────────────────────────

    /** La racine permise : le dossier de CE propriétaire — choisi à la main, sinon trouvé au nom sans ambiguïté ; sinon rien. */
    private static function racinePermise(Identite $ident, int $compte): array
    {
        return self::dossierDe($ident, $compte) ?? throw new \DomainException(
            'Le dossier OneDrive de ce propriétaire n’a pas pu être reconnu avec certitude. ' . Reglages::referent()['nom'] . ' peut le désigner. Vous pouvez déposer depuis votre ordinateur.');
    }

    /** Le dossier que MBI connaît SANS interroger OneDrive : le choix fait à la main, sinon celui reconnu dans les sept derniers jours. */
    private static function dossierConnu(Identite $ident, int $compte): ?array
    {
        $choisi = null;
        foreach (self::membres($ident, $compte) as $id) {
            $l = Registre::dossier($id);
            if ($l !== null && ($choisi === null || strcmp((string) $l['le'], (string) $choisi['le']) > 0)) {
                $choisi = $l;
            }
        }
        if ($choisi !== null) {
            return $choisi;
        }
        try {
            $memo = Registre::trouveRecemment($compte, self::empreinteProprietaires($ident));

            return $memo !== null ? $memo + ['auto' => true] : null;
        } catch (\Throwable $e) {
            error_log('[depot/dossier] ' . $e::class . ' : ' . $e->getMessage());

            return null;
        }
    }

    /** Le choix fait à la main l'emporte ; à défaut, le dossier trouvé au nom. Un drive qui ne répond pas rend null, jamais une autre racine. */
    public static function dossierDe(Identite $ident, int $compte): ?array
    {
        $connu = self::dossierConnu($ident, $compte);
        if ($connu !== null) {
            return $connu;
        }
        try {
            $trouve = Chrono::etape('recherche_dossier', static fn (): ?array => self::dossierAuNom($ident, $compte));
            if ($trouve !== null) {
                Registre::retenirTrouve($compte, $trouve['id'], $trouve['nom'], self::empreinteProprietaires($ident));

                return $trouve + ['auto' => true];
            }
        } catch (\Throwable $e) {
            error_log('[depot/dossier] ' . $e::class . ' : ' . $e->getMessage());
        }

        return null;
    }

    /** Une empreinte des propriétaires en cours des agences : ce dont dépend le « sans ambiguïté » d'une reconnaissance au nom. */
    private static function empreinteProprietaires(Identite $ident): string
    {
        return Chrono::etape('empreinte', static function () use ($ident): string {
            $lignes = [];
            foreach (\Mbi\Ged\Liste::parmi($ident, 'mandants', 'id_agence', array_column(self::agences($ident), 'id')) as $m) {
                if (($m['date_fin'] ?? null) === null) {
                    $lignes[] = (int) $m['id'] . ':' . \Mbi\Ged\PiecesAuto::normaliser(trim((string) ($m['libelle'] ?? ''))) . ':' . (int) ($m['id_tiers'] ?? 0);
                }
            }
            sort($lignes);

            return sha1(implode("\n", $lignes));
        });
    }

    /**
     * Le dossier désigné par le NOM, seulement s'il n'y a pas de doute : un seul dossier au meilleur score, jamais la racine ni une rubrique,
     * et aucun AUTRE propriétaire en gestion de ces agences que ce même dossier désignerait aussi (deux « CABARET » : personne n'est servi d'office).
     *
     * @return array{id:string,nom:string}|null
     */
    private static function dossierAuNom(Identite $ident, int $compte): ?array
    {
        $m = Lecture::ligne($ident, 'mandants', ['id' => $compte]);
        $nom = trim((string) ($m['libelle'] ?? ''));
        if ($nom === '' && !empty($m['id_tiers'])) {
            $nom = trim((string) (Lecture::ligne($ident, 'tiers', ['id' => (int) $m['id_tiers']])['nom_affichage'] ?? ''));
        }
        if ($nom === '') {
            return null;
        }
        [$racine] = self::racineAgence($ident, $compte);
        $t = DriveGestion::dossierDuProprietaire($nom, $racine);
        if ($t === null || (int) $t['autres'] > 0 || $t['id'] === $racine || str_contains(\Mbi\Ged\PiecesAuto::normaliser($t['nom']), 'proprietaires')) {
            return null;
        }
        $dossier = [['id' => $t['id'], 'name' => $t['nom'], 'dossier' => true]];
        foreach (\Mbi\Ged\Liste::parmi($ident, 'mandants', 'id_agence', array_column(self::agences($ident), 'id')) as $autre) {
            if ((int) $autre['id'] === $compte || ($autre['date_fin'] ?? null) !== null) {
                continue;
            }
            $lui = trim((string) ($autre['libelle'] ?? ''));
            // un même nom écrit deux fois est le même propriétaire ; un nom DIFFÉRENT que ce dossier désigne aussi : doute
            if ($lui !== '' && \Mbi\Ged\PiecesAuto::normaliser($lui) !== \Mbi\Ged\PiecesAuto::normaliser($nom)
                && \Mbi\Ged\PiecesAuto::dossiersDuProprietaire($lui, $dossier) !== []) {
                return null;
            }
        }

        // rangé hors des actifs : le nom le dit à l'écran
        return ['id' => (string) $t['id'], 'nom' => (string) $t['nom'] . (empty($t['ou']) ? '' : ' (rangé dans ' . $t['ou'] . ')')];
    }

    private static function drive(array $membre, Identite $ident, array $get): void
    {
        $compte = (int) ($get['compte'] ?? 0);
        self::exigerDroit($ident, $compte);
        $action = (string) ($get['a'] ?? 'liste');

        // LE CHOIX DU DOSSIER : au référent seul, qui parcourt le drive de gestion de l'agence pour désigner le bon
        if ($action === 'choisir') {
            if (!$membre['referent']) {
                self::json(['erreur' => 'Réservé à la personne qui confirme les dossiers.'], 403);
                return;
            }
            [$racine, $source] = self::racineAgence($ident, $compte);
            $d = (string) ($get['d'] ?? '');
            $candidats = [];
            if ($d === '') {
                $m = Lecture::ligne($ident, 'mandants', ['id' => $compte]);
                $candidats = trim((string) ($m['libelle'] ?? '')) !== '' ? DriveGestion::dossiersAuNom((string) $m['libelle'], $racine) : [];
                $propose = trim((string) ($m['libelle'] ?? '')) !== '' ? DriveGestion::dossierDuProprietaire((string) $m['libelle'], $racine) : null;
                $d = $racine;
                foreach (self::lignes($racine) as $l) {
                    $n = \Mbi\Ged\PiecesAuto::normaliser($l['nom']);
                    if ($l['dossier'] && str_contains($n, 'proprietaires') && !str_contains($n, 'perdu') && !str_contains($n, 'fin gestion')) {
                        $d = $l['id'];
                        break;
                    }
                }
            } elseif (!Chrono::etape('controle', static fn (): bool => Vus::sous($d, $racine))) {
                self::json(['erreur' => 'Ce dossier n’appartient pas au drive de cette agence.'], 403);
                return;
            }
            $lignes = self::lignes($d);
            Vus::retenir($racine, $d, $lignes);
            self::json(['racine' => $racine, 'libelle' => $source['libelle'], 'dossier' => $d, 'propose' => $propose ?? null, 'candidats' => $candidats,
                        'lignes' => array_values(array_filter($lignes, static fn (array $l): bool => $l['dossier']))]);
            return;
        }

        if ($action === 'dossier') {
            // ICI seulement le dossier est cherché dans OneDrive quand il n'est pas encore connu : la page est déjà à l'écran
            $d = self::dossierDe($ident, $compte);
            if ($d === null) {
                self::json(['depot' => true, 'introuvable' => true]);
                return;
            }
            // l'écran s'ouvre sur ce dossier, qui est SA racine : rien au-dessus n'existe pour lui
            self::json(['depot' => true, 'racine' => $d['id'], 'libelle' => $d['nom'], 'trouve' => false, 'dossier' => '', 'chemin' => [], 'autres' => 0,
                        'auto' => !empty($d['auto']), 'par' => (string) ($d['par'] ?? '')]);
            return;
        }
        $permis = self::racinePermise($ident, $compte);
        if ($action === 'liste') {
            $d = (string) ($get['d'] ?? '') ?: $permis['id'];
            if (!Chrono::etape('controle', static fn (): bool => Vus::sous($d, $permis['id']))) {
                self::json(['erreur' => 'Ce dossier est en dehors du dossier de ce propriétaire.'], 403);
                return;
            }
            $lignes = self::lignes($d);
            Vus::retenir($permis['id'], $d, $lignes);
            self::json(['racine' => $permis['id'], 'libelle' => $permis['nom'], 'dossier' => $d, 'lignes' => $lignes]);
            return;
        }
        if ($action === 'fichier') {
            $f = (string) ($get['f'] ?? '');
            // ⚠️ un FICHIER : jamais de mémoire, sa place est redemandée à Microsoft à l'instant
            if (!DriveSyndic::idValide($f) || !Chrono::etape('controle', static fn (): bool => DriveSyndic::appartient($f, [$permis['id']]))) {
                self::json(['erreur' => 'Ce fichier est en dehors du dossier de ce propriétaire.'], 403);
                return;
            }
            $el = DriveSyndic::element($f);
            if ($el === null || $el['genre'] === 'dossier') {
                self::json(['erreur' => 'Fichier introuvable.'], 404);
                return;
            }
            $range = isset($_SERVER['HTTP_RANGE']) ? (string) $_SERVER['HTTP_RANGE'] : null;
            Chrono::etape('envoi', static fn () => DriveSyndic::envoyer($f, $el['name'], (string) ($get['v'] ?? '') === 'pdf' && $el['genre'] === 'office', $range));
            return;
        }
        // ⚠️ PAS D'ACTION « chercher » : la recherche automatique peut balayer tout le drive de l'agence.
        self::json(['erreur' => 'Demande inconnue.'], 400);
    }

    /** @return array{0:string,1:array{libelle:string,chemin:string,agence:string}} */
    private static function racineAgence(Identite $ident, int $compte): array
    {
        $source = DriveGestion::sourceDuCompte($ident, $compte) ?? throw new \DomainException('Aucun drive de gestion n’est relié à cette agence.');

        return [DriveGestion::racineId($source['chemin']), $source];
    }

    /** @return list<array<string,mixed>> */
    private static function lignes(string $dossier): array
    {
        $out = [];
        foreach (Chrono::etape('onedrive', static fn (): array => DriveSyndic::enfants($dossier)) as $e) {
            $out[] = ['id' => $e['id'], 'nom' => $e['name'], 'dossier' => $e['dossier'], 'taille' => $e['taille'], 'modifie' => $e['modifie'], 'genre' => $e['genre']];
        }

        return $out;
    }

    private static function confirmer(array $membre, Identite $ident, array $post): void
    {
        if (!$membre['referent']) {
            self::json(['erreur' => 'Réservé à la personne qui confirme les dossiers.'], 403);
            return;
        }
        $compte = (int) ($post['compte'] ?? 0);
        self::exigerDroit($ident, $compte);
        [$racine] = self::racineAgence($ident, $compte);
        $id = (string) ($post['dossier'] ?? '');
        if (!DriveSyndic::idValide($id) || $id === $racine || !DriveSyndic::appartient($id, [$racine])) {
            throw new \DomainException('Choisissez le dossier d’UN propriétaire, dans le drive de son agence. Rien n’a été confirmé.');
        }
        $el = DriveSyndic::element($id);
        if ($el === null || $el['genre'] !== 'dossier') {
            throw new \DomainException('Ce n’est pas un dossier. Rien n’a été confirmé.');
        }
        // une RUBRIQUE (« 00 - PROPRIETAIRES »…) ouvrirait tous les propriétaires d'un coup
        if (str_contains(\Mbi\Ged\PiecesAuto::normaliser($el['name']), 'proprietaires')) {
            throw new \DomainException('« ' . $el['name'] . ' » regroupe plusieurs propriétaires : entrez dedans et choisissez le sien. Rien n’a été confirmé.');
        }
        Registre::confirmerDossier($compte, $id, $el['name'], $membre['nom']);
        self::json(['ok' => true, 'nom' => $el['name']]);
    }

    // ── DÉPOSER ──────────────────────────────────────────────────────────────

    private static function deposer(Identite $ident, array $post, array $fichiers): void
    {
        $compte = (int) ($post['compte'] ?? 0);
        $p = self::exiger($ident, $compte);
        $famille = (string) ($post['famille'] ?? '');
        $cle = (string) ($post['cle'] ?? '');
        $id = (int) ($post['id'] ?? 0);
        if (!self::objetDuProprietaire($p['donnees'], $famille, $cle, $id)) {
            throw new \DomainException('Cet élément n’appartient pas au propriétaire affiché. Rien n’a été déposé.');
        }
        $p['agence'] = Groupe::agenceDe($p['donnees'], $famille, $cle, $id, $p['agence']);
        $type = (string) ($post['type_code'] ?? '');
        $date = (string) ($post['date_doc'] ?? '') !== '' ? (string) $post['date_doc'] : null;
        $item = (string) ($post['drive_item'] ?? '');
        if ($item === '') {
            $refus = GedDepot::refusEnvoi($fichiers['fichier'] ?? null, (int) ($_SERVER['CONTENT_LENGTH'] ?? 0));
            if ($refus !== null) {
                throw new \DomainException($refus);
            }
            // ⚠️ l'agence est CELLE DU PROPRIÉTAIRE, jamais celle de la requête
            self::json(Chrono::etape('classement', static fn (): array => self::classer($ident, $p['donnees'], $famille, $cle, $id, $type, $date, $fichiers['fichier'], $p['agence'])));
            return;
        }
        $permis = self::racinePermise($ident, $compte);
        if (!DriveSyndic::idValide($item) || !Chrono::etape('controle', static fn (): bool => DriveSyndic::appartient($item, [$permis['id']]))) {
            throw new \DomainException('Ce fichier est en dehors du dossier de ce propriétaire. Rien n’a été déposé.');
        }
        $f = Chrono::etape('copie_onedrive', static fn (): array => DriveGestion::telecharger($item));
        try {
            self::json(Chrono::etape('classement', static fn (): array => self::classer($ident, $p['donnees'], $famille, $cle, $id, $type, $date, $f, $p['agence'])));
        } catch (\Throwable $e) {
            @unlink($f['tmp_name']);
            throw $e;
        }
    }

    /** `PiecesGestion::deposer`, et quand le fichier est DÉJÀ classé sur ce propriétaire : chez qui, et par où le corriger. @param array<string,mixed> $d @param array<string,mixed> $fichier @return array<string,mixed> */
    private static function classer(Identite $ident, array $d, string $famille, string $cle, int $id, string $type, ?string $date, array $fichier, int $agence): array
    {
        $empreinte = (string) @hash_file('sha256', (string) ($fichier['tmp_name'] ?? ''));
        if ($famille === Locataires::FAMILLE) {
            // un locataire ajouté sur la page : son dossier se range sur LE LOT, au nom de la personne, et la note le garde
            $a = Locataires::ajout($id) ?? throw new \DomainException('Ce locataire n’est plus sur la page : rechargez. Rien n’a été déposé.');
            $agence = (int) ($d['agences_objets']['lot/BIEN:' . (int) $a['bien']] ?? $agence);
            $r = PiecesGestion::deposer($ident, $famille, $cle, $id, $type, $date, $fichier, $agence, ['bien' => (int) $a['bien'], 'nom' => (string) $a['nom']]);
            Locataires::joindre($id, (int) $r['id']);

            return $r;
        }
        try {
            return PiecesGestion::deposer($ident, $famille, $cle, $id, $type, $date, $fichier, $agence);
        } catch (\InvalidArgumentException $e) {
            if ($empreinte === '' || !str_contains($e->getMessage(), 'déjà classé')) {
                throw $e;
            }
            $ici = self::documentsDe($d);
            foreach (\Mbi\Ged\Liste::parmi($ident, 'documents', 'sha256', [$empreinte]) as $existant) {
                $x = $ici[(int) $existant['id']] ?? null;
                if ($x !== null) {
                    throw new \InvalidArgumentException($e->getMessage() . ' Il est classé chez « ' . $x['entite'] . ' » (' . $x['piece'] . '). S’il est au mauvais endroit, ouvrez cette pièce et utilisez « Mal classé : déplacer ».');
                }
            }
            throw $e;
        }
    }

    // ── MAL CLASSÉ : DÉPLACER ────────────────────────────────────────────────

    /** @param array<string,mixed> $membre @return array{doc:array<string,mixed>,nom:string,chez:string,cibles:array<string,array<string,mixed>>} */
    private static function aDeplacer(array $membre, Identite $ident, int $compte, int $id): array
    {
        $p = self::exiger($ident, $compte);
        $montre = self::documentsDe($p['donnees'])[$id] ?? throw new \DomainException(self::INTROUVABLE);
        $doc = \Mbi\Ged\Fiche::ligne($ident, $id) ?? throw new \DomainException(self::INTROUVABLE);
        $refus = $id === (int) ($p['donnees']['courrier']['document'] ?? 0) ? 'Le courrier de résiliation ne se déplace pas.' : Deplacement::refus($doc, $membre);
        if ($refus !== null) {
            throw new \DomainException($refus);
        }

        return ['doc' => $doc, 'nom' => $montre['nom'], 'chez' => $montre['entite'] . ' — ' . $montre['piece'], 'cibles' => Deplacement::cibles(self::blocs($p['donnees']), $doc)];
    }

    private static function destinations(array $membre, Identite $ident, array $get): void
    {
        $x = self::aDeplacer($membre, $ident, (int) ($get['compte'] ?? 0), (int) ($get['id'] ?? 0));
        self::json(['ok' => true, 'chez' => $x['chez'], 'cibles' => array_map(static fn (string $v, array $c): array => ['v' => $v, 'libelle' => $c['libelle']], array_keys($x['cibles']), array_values($x['cibles']))]);
    }

    private static function deplacer(array $membre, Identite $ident, array $post): void
    {
        $compte = (int) ($post['compte'] ?? 0);
        $id = (int) ($post['id'] ?? 0);
        $x = self::aDeplacer($membre, $ident, $compte, $id);
        $cible = $x['cibles'][is_string($post['vers'] ?? null) ? $post['vers'] : ''] ?? throw new \DomainException('Cette destination n’est pas proposée pour ce document. Rien n’a été modifié.');
        Deplacement::deplacer($ident, $x['doc'], $cible);
        self::$precision = $x['nom'] . ' : de « ' . $x['chez'] . ' » vers « ' . $cible['libelle'] . ' »';
        self::json(['ok' => true, 'message' => 'Document déplacé vers ' . $cible['libelle'] . '.']);
    }

    /** « Ajouter la date » d’un document déjà classé (`Datation`) : le serveur relit que ce document est montré à CE propriétaire, dans une pièce dont la date compte. */
    private static function dater(array $membre, Identite $ident, array $post): void
    {
        $p = self::exiger($ident, (int) ($post['compte'] ?? 0));
        $id = (int) ($post['id'] ?? 0);
        $montre = self::documentsDe($p['donnees'])[$id] ?? throw new \DomainException(self::INTROUVABLE);
        $doc = \Mbi\Ged\Fiche::ligne($ident, $id) ?? throw new \DomainException(self::INTROUVABLE);
        $refus = !Datation::datable(self::blocs($p['donnees']), $id) ? 'La date ne compte pas pour cette pièce. Rien n’a été modifié.' : Datation::refus($doc, $membre);
        if ($refus !== null) {
            throw new \DomainException($refus);
        }
        $date = Datation::exigerDate(is_string($post['date'] ?? null) ? $post['date'] : '', date('Y-m-d'));
        Datation::dater($ident, $doc, $date);
        $fr = implode('/', array_reverse(explode('-', $date)));
        self::$precision = $montre['nom'] . ' : daté du ' . $fr . ' (' . $montre['entite'] . ' — ' . $montre['piece'] . ')';
        self::json(['ok' => true, 'message' => 'Date enregistrée : ' . $fr . '.']);
    }

    // ── VOIR UN DOCUMENT ─────────────────────────────────────────────────────

    /** La fiche d'un document, seulement s'il est montré sur la page de CE propriétaire. @return array<string,mixed> */
    private static function documentPermis(Identite $ident, array $get): array
    {
        $p = self::exiger($ident, (int) ($get['compte'] ?? 0));
        $id = (int) ($get['id'] ?? 0);
        if (!isset(self::documentsDe($p['donnees'])[$id])) {
            throw new \DomainException(self::INTROUVABLE);
        }

        return \Mbi\Ged\Fiche::ligne($ident, $id) ?? throw new \DomainException(self::INTROUVABLE);
    }

    private static function document(Identite $ident, array $get): void
    {
        $doc = self::documentPermis($ident, $get);
        $nom = (string) ($doc['nom_origine'] ?? '') ?: (string) $doc['nom_fichier'];
        self::json(['nom_origine' => $nom, 'apercu' => \Mbi\Ged\Apercu::voie((string) $doc['nom_fichier'])]);
    }

    private static function apercu(Identite $ident, array $get): void
    {
        $doc = self::documentPermis($ident, $get);
        if (!isset($get['preparer'])) {
            GedDepot::journalLecture($ident, $doc, 'aperçu');   // une pièce sensible ne s'ouvre pas sans trace : si le journal échoue, rien n'est servi
        }
        $a = Chrono::etape('apercu', static fn (): array => \Mbi\Ged\Apercu::fichier($doc));
        if (isset($get['preparer'])) {
            self::json(['voie' => $a['voie'], 'pourquoi' => $a['pourquoi']], $a['voie'] === 'refus' ? 422 : 200);
            return;
        }
        if ($a['voie'] === 'refus' || $a['chemin'] === null) {
            self::json(['erreur' => (string) $a['pourquoi']], 422);
            return;
        }
        \Mbi\Ged\Diffusion::apercu($a, (string) $doc['nom_fichier']);
    }

    // ── SIGNALER UNE ERREUR ──────────────────────────────────────────────────

    private static function signaler(array $membre, Identite $ident, array $post): void
    {
        $compte = (int) ($post['compte'] ?? 0);
        $p = self::exiger($ident, $compte);
        $id = (int) ($post['id'] ?? 0);
        $doc = self::documentsDe($p['donnees'])[$id] ?? throw new \DomainException(self::INTROUVABLE);
        $texte = trim(mb_substr((string) ($post['message'] ?? ''), 0, 500));
        if ($texte === '') {
            throw new \DomainException('Dites en une ligne ce qui ne va pas. Rien n’a été envoyé.');
        }
        $proprietaire = (string) $p['donnees']['proprietaire']['nom'];
        // d'abord enregistré : un e-mail qui ne part pas ne perd rien
        $idSignal = Registre::signaler(['compte' => $compte, 'proprietaire' => $proprietaire, 'document' => $id, 'nom' => $doc['nom'],
            'entite' => $doc['entite'], 'piece' => $doc['piece'], 'message' => $texte, 'par' => $membre['nom']]);
        $parti = Avis::envoyer($ident, $membre, $proprietaire, $doc, $texte);
        Registre::noterEnvoi($idSignal, $parti);
        $ref = Reglages::referent()['nom'];
        self::json(['ok' => true, 'message' => $parti ? 'Signalement enregistré. Un e-mail est parti à ' . $ref . '.'
            : 'Signalement enregistré pour ' . $ref . '. L’e-mail n’est pas parti : prévenez ' . $ref . '.']);
    }

    private static function traiterSignalement(array $membre, array $post): void
    {
        if (!$membre['referent']) {
            self::json(['erreur' => 'Réservé à la personne qui traite les signalements.'], 403);
            return;
        }
        self::json(['ok' => Registre::traiter((string) ($post['signalement'] ?? ''), $membre['nom'])]);
    }

    // ── LES PROPOSITIONS DE L'ANALYSE ────────────────────────────────────────

    /**
     * Les documents que Claude a TROUVÉS pour une pièce qui manque encore, mais que le contrôle écarte (trop ancien, nom absent…) : montrés dans la fiche,
     * sans bouton de validation, pour que l'équipe sache qu'ils existent dans le dossier. @return array<string,array<string,mixed>>
     */
    private static function ecartesDe(array $donnees, int $compte): array
    {
        try {
            $tout = [];
            foreach ($donnees['comptes'] ?? [$compte] as $id) {
                $tout += Analyses::lire((int) $id);
            }
        } catch (\Throwable $e) {
            return [];
        }
        $out = [];
        foreach ($tout as $item => $x) {
            if (empty($x['ia']) || empty($x['famille']) || !Candidats::encoreAttendue($donnees, $x)) {
                continue;
            }
            if (Analyses::proposable($x) && Confirmation::refusLigne($x) === null) {
                continue;   // déjà dans les propositions
            }
            $statut = (string) ($x['statut'] ?? '');
            $raison = $statut === 'a_valider' ? Confirmation::refusLigne($x)
                : ($statut === 'non_confirme' && ($x['verdict'] ?? 'non') !== 'non' ? (Confirmation::refusLigne($x) ?? 'lecture à vérifier') : null);
            if ($raison !== null) {
                $out[(string) $item] = $x + ['pourquoi' => $raison];
            }
        }

        return $out;
    }

    /** Celles qui attendent ET dont la pièce manque toujours ; les confirmées d'abord. @return array<string,array<string,mixed>> */
    private static function propositionsDe(array $donnees, int $compte): array
    {
        try {
            $tout = [];
            foreach ($donnees['comptes'] ?? [$compte] as $id) {
                $tout += Analyses::lire((int) $id);
            }
            $l = array_filter($tout, static fn (array $x): bool => Analyses::proposable($x)
                && Confirmation::refusLigne($x) === null && Candidats::encoreAttendue($donnees, $x));
        } catch (\Throwable $e) {
            error_log('[depot/propositions] ' . $e::class);

            return [];
        }
        uasort($l, static fn (array $a, array $b): int => [$a['verdict'] !== 'confirme', $a['piece'], $a['nom']] <=> [$b['verdict'] !== 'confirme', $b['piece'], $b['nom']]);

        return $l;
    }

    /**
     * Valider ou écarter. ⚠️ LA DESTINATION VIENT DE L'ANALYSE ENREGISTRÉE, jamais de la demande ; la place du fichier est redemandée à Microsoft,
     * et un fichier modifié depuis sa lecture n'est pas classé. L'original reste dans OneDrive : la GED en reçoit une copie.
     */
    private static function proposition(array $membre, Identite $ident, array $post): void
    {
        $compte = (int) ($post['compte'] ?? 0);
        $p = self::exiger($ident, $compte);
        $item = (string) ($post['item'] ?? '');
        $l = self::propositionsDe($p['donnees'], $compte)[$item] ?? throw new \DomainException('Cette proposition n’est plus d’actualité : rechargez la page. Rien n’a été modifié.');
        $action = (string) ($post['action'] ?? '');
        if ($action === 'ecarter') {
            self::trancher($p['donnees'], $item, 'ecarte', $membre['nom']);
            self::json(['ok' => true]);
            return;
        }
        if ($action !== 'valider') {
            throw new \DomainException('Geste inconnu. Rien n’a été modifié.');
        }
        if (!self::objetDuProprietaire($p['donnees'], (string) $l['famille'], (string) $l['piece_cle'], (int) $l['id'])) {
            throw new \DomainException('La destination n’appartient plus à ce propriétaire. Rien n’a été déposé.');
        }
        $permis = self::racinePermise($ident, $compte);
        if (!DriveSyndic::idValide($item) || !Chrono::etape('controle', static fn (): bool => DriveSyndic::appartient($item, [$permis['id']]))) {
            throw new \DomainException('Ce fichier n’est plus dans le dossier de ce propriétaire. Rien n’a été déposé.');
        }
        $el = DriveSyndic::element($item);
        if ($el === null || (int) $el['taille'] !== (int) $l['taille'] || $el['name'] !== $l['nom']) {
            throw new \DomainException('Le fichier a changé depuis sa lecture : ouvrez-le et déposez-le à la main. Rien n’a été déposé.');
        }
        $date = trim((string) ($post['date_doc'] ?? ''));
        if ($date !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1) {
            throw new \DomainException('La date est illisible. Rien n’a été déposé.');
        }
        $p['agence'] = Groupe::agenceDe($p['donnees'], (string) $l['famille'], (string) $l['piece_cle'], (int) $l['id'], $p['agence']);
        $f = Chrono::etape('copie_onedrive', static fn (): array => DriveGestion::telecharger($item));
        try {
            Chrono::etape('classement', static fn (): array => PiecesGestion::deposer($ident, (string) $l['famille'], (string) $l['piece_cle'], (int) $l['id'], (string) $l['type'],
                $date !== '' ? $date : null, $f, $p['agence']));
        } catch (\Throwable $e) {
            @unlink($f['tmp_name']);
            throw $e;
        }
        self::trancher($p['donnees'], $item, 'valide', $membre['nom']);
        self::json(['ok' => true]);
    }

    /** La décision vaut partout où ce fichier est proposé pour ce propriétaire. @param array<string,mixed> $donnees */
    private static function trancher(array $donnees, string $item, string $statut, string $par): void
    {
        foreach ($donnees['comptes'] as $id) {
            if (isset(Analyses::lire((int) $id)[$item])) {
                Analyses::trancher((int) $id, $item, $statut, $par);
            }
        }
    }

    // ── L'ANALYSE DU DOSSIER PAR CLAUDE, ET « PAS DANS LE ONEDRIVE » ────────

    /** L'état de l'analyse et le texte que la page en montre. @return array{etat:string,texte:string} */
    private static function etatAnalyse(int $compte): array
    {
        $e = EtatAnalyse::lire($compte);

        return ['etat' => (string) ($e['etat'] ?? 'jamais'), 'texte' => Page::texteAnalyse($e),
            'ecoule' => ($e['etat'] ?? '') === 'en_cours' ? max(0, time() - (int) ($e['debut'] ?? time())) : -1];
    }

    private static function analyseEtat(Identite $ident, array $get): void
    {
        $p = self::exiger($ident, (int) ($get['compte'] ?? 0));
        self::json(self::etatAnalyse((int) $p['donnees']['compte']['id']));
    }

    /** ⚠️ Lance une tâche de fond : Claude lit les documents probables du dossier et PROPOSE (rien n'entre en GED). Les documents retenus partent chez Anthropic, au plafond de coût de `AnalyseClaude::plafond()`. */
    private static function analyser(array $membre, Identite $ident, array $post): void
    {
        $p = self::exiger($ident, (int) ($post['compte'] ?? 0));
        $compte = (int) $p['donnees']['compte']['id'];
        if (!empty($p['donnees']['fin'])) {
            throw new \DomainException('La gestion de ce propriétaire est terminée : rien à analyser. Rien n’a été lancé.');
        }
        if (self::dossierConnu($ident, $compte) === null) {
            throw new \DomainException('Le dossier OneDrive de ce propriétaire n’est pas encore reconnu : désignez-le d’abord. Rien n’a été lancé.');
        }
        $ia = \Mbi\Ia\Claude::disponible();
        if (!$ia['ok']) {
            throw new \DomainException((string) $ia['pourquoi'] . ' Rien n’a été lancé.');
        }
        EtatAnalyse::lancer($compte, (string) $membre['nom']);
        self::json(self::etatAnalyse($compte));
    }

    /** « Pas dans le OneDrive » : la pièce reste manquante, l'analyse ne la cherche plus. Annulable. */
    private static function absent(array $membre, Identite $ident, array $post): void
    {
        $p = self::exiger($ident, (int) ($post['compte'] ?? 0));
        $compte = (int) $p['donnees']['compte']['id'];
        $famille = (string) ($post['famille'] ?? '');
        $cle = (string) ($post['cle'] ?? '');
        $id = (int) ($post['id'] ?? 0);
        if (!self::objetDuProprietaire($p['donnees'], $famille, $cle, $id)) {
            throw new \DomainException('Cette pièce n’appartient pas à ce propriétaire. Rien n’a été modifié.');
        }
        $k = Absences::cle($famille, $id, $cle);
        $action = (string) ($post['action'] ?? '');
        if ($action === 'marquer') {
            Absences::marquer($compte, $k, (string) $membre['nom']);
        } elseif ($action === 'annuler') {
            Absences::annuler(array_map('intval', $p['donnees']['comptes'] ?? [$compte]), $k);
        } else {
            throw new \DomainException('Geste inconnu. Rien n’a été modifié.');
        }
        self::json(['ok' => true]);
    }

    // ── STATUT D'UNE PIÈCE : PAS EN NOTRE POSSESSION · PAS À JOUR · PAS NÉCESSAIRE ──────────

    /** Poser ou annuler le statut d'une pièce. ⚠️ L'ÉLÉMENT EST RELU DANS LA FICHE du propriétaire : ce que la page envoie n'est qu'un choix dans ce qu'elle montre. */
    private static function statutDePiece(array $membre, Identite $ident, array $post): void
    {
        $compte = (int) ($post['compte'] ?? 0);
        $p = self::exiger($ident, $compte);
        $famille = (string) ($post['famille'] ?? '');
        $cle = (string) ($post['cle'] ?? '');
        $id = (int) ($post['id'] ?? 0);
        if (!self::objetDuProprietaire($p['donnees'], $famille, $cle, $id)) {
            throw new \DomainException('Cette pièce n’appartient pas à ce propriétaire. Rien n’a été enregistré.');
        }
        $k = Statuts::cle($famille, $id, $cle);
        $comptes = array_map('intval', $p['donnees']['comptes'] ?? [$compte]);
        $nom = (string) $p['donnees']['proprietaire']['nom'];
        $entite = '';
        $piece = '';
        foreach (array_merge([$p['donnees']['proprietaire']], $p['donnees']['personnes'] ?? [], $p['donnees']['immeubles'], $p['donnees']['biens']) as $b) {
            $spec = PiecesGestion::depot((string) $b['famille'], $cle);
            if ($b['famille'] === $famille && $spec !== null && (int) ($b['ancres'][$spec[0]] ?? 0) === $id) {
                $entite = (string) $b['nom'];
                foreach ($b['pieces'] as $x) {
                    $piece = $x['cle'] === $cle ? (string) $x['libelle'] : $piece;
                }
                break;
            }
        }
        $trace = ['proprietaire' => $nom, 'entite' => $entite, 'piece' => $piece];
        $action = (string) ($post['action'] ?? '');
        if ($action === 'annuler') {
            Statuts::annuler($comptes, $k, (string) $membre['nom'], $trace);
            self::$precision = ($entite !== '' ? $entite . ' — ' : '') . $piece . ' : statut annulé';
        } elseif ($action === 'poser') {
            $statut = (string) ($post['statut'] ?? '');
            if (!isset(Statuts::LIBELLES[$statut])) {
                throw new \DomainException('Statut inconnu. Rien n’a été enregistré.');
            }
            Statuts::poser((int) $p['donnees']['compte']['id'], $k, $statut, (string) $membre['nom'], $trace);
            self::$precision = ($entite !== '' ? $entite . ' — ' : '') . $piece . ' : ' . Statuts::LIBELLES[$statut];
        } else {
            throw new \DomainException('Geste inconnu. Rien n’a été enregistré.');
        }
        self::json(['ok' => true]);
    }

    // ── LOCATAIRES : SUPPRIMER, AJOUTER UN LOCATAIRE, AJOUTER UN COLOCATAIRE AU BAIL ──────────

    /** ⚠️ Des notes de la page (`Locataires`) : aucun bail clos, aucune fiche créée dans MBI. Le lot, le locataire, la location sont RELUS dans la fiche. */
    private static function locataire(array $membre, Identite $ident, array $post): void
    {
        $compte = (int) ($post['compte'] ?? 0);
        $p = self::exiger($ident, $compte);
        $d = $p['donnees'];
        $action = (string) ($post['action'] ?? '');
        $rien = ' Rien n’a été enregistré.';
        if ($action === 'retirer') {
            $occupation = (int) ($post['occupation'] ?? 0);
            $tiers = (int) ($post['tiers'] ?? 0);
            $l = Locataires::dansLaFiche($d, $occupation, $tiers) ?? throw new \DomainException('Ce locataire n’est pas sur la fiche affichée : rechargez la page.' . $rien);
            Locataires::retirer($occupation, $tiers, $l['bien'], (int) $d['compte']['id'], $l['nom'], (string) $membre['nom']);
            self::$precision = $l['nom'] . ' n’est plus locataire (' . $l['lot'] . ')';
        } elseif ($action === 'annuler_retrait') {
            $cle = (string) ($post['cle'] ?? '');
            $r = Locataires::retraitDeLaFiche($d, $cle) ?? throw new \DomainException('Ce retrait n’est pas sur la fiche affichée : rechargez la page.' . $rien);
            Locataires::annulerRetrait($cle);
            self::$precision = $r['nom'] . ' : retrait annulé';
        } elseif ($action === 'ajouter') {
            $bien = (int) ($post['bien'] ?? 0);
            $lot = array_values(array_filter($d['biens'], static fn (array $x): bool => (int) $x['ancres']['BIEN'] === $bien))[0] ?? null;
            $nom = Locataires::nomValide((string) ($post['nom'] ?? ''));
            $type = (string) ($post['type'] ?? '');
            if ($lot === null || !isset(Locataires::TYPES[$type])) {
                throw new \DomainException('Ce lot n’appartient pas au propriétaire affiché.' . $rien);
            }
            if ($nom === null) {
                throw new \DomainException('Écrivez le nom du locataire (2 à 80 signes).' . $rien);
            }
            $occupation = (int) ($post['occupation'] ?? 0);
            if ($occupation !== 0 && !in_array($occupation, Etats::occupationsDe($lot), true)) {
                throw new \DomainException('Ce bail n’est pas sur ce lot.' . $rien);
            }
            $cle = \Mbi\Ged\PiecesAuto::normaliser($nom);
            foreach (array_merge($lot['locataires'] ?? []) as $x) {
                if (\Mbi\Ged\PiecesAuto::normaliser((string) $x['nom']) === $cle) {
                    throw new \DomainException('« ' . $nom . ' » est déjà sur ce lot.' . $rien);
                }
            }
            Locataires::ajouter($bien, (int) $d['compte']['id'], $nom, $type, $occupation, (string) $membre['nom']);
            self::$precision = $nom . ' : ' . mb_strtolower(Locataires::TYPES[$type]) . ' (' . $lot['nom'] . ')';
        } elseif ($action === 'retirer_ajout') {
            $id = (int) ($post['ajout'] ?? 0);
            $a = Locataires::ajout($id);
            $biens = array_map(static fn (array $x): int => (int) $x['ancres']['BIEN'], $d['biens']);
            if ($a === null || !in_array((int) $a['bien'], $biens, true)) {
                throw new \DomainException('Ce locataire n’est pas sur la fiche affichée : rechargez la page.' . $rien);
            }
            Locataires::retirerAjout($id, (string) $membre['nom']);
            self::$precision = $a['nom'] . ' retiré de la page (ses documents restent en GED)';
        } else {
            throw new \DomainException('Geste inconnu.' . $rien);
        }
        self::json(['ok' => true]);
    }

    // ── CE DOCUMENT VAUT AUSSI POUR UN AUTRE LOT DU MÊME LOCATAIRE ──────────

    /** ⚠️ Seul ce que la fiche PROPOSE est accepté : le document et le lot sont revérifiés ici, jamais pris tels quels de la demande. Rien n'est copié : des liens de plus. */
    private static function aussi(Identite $ident, array $post): void
    {
        $p = self::exiger($ident, (int) ($post['compte'] ?? 0));
        $document = (int) ($post['id'] ?? 0);
        $occupation = (int) ($post['occupation'] ?? 0);
        foreach (Groupe::offres($p['donnees']) as $o) {
            if ($o['document'] === $document && $o['occupation'] === $occupation) {
                Chrono::etape('classement', static fn (): int => \Mbi\Ged\LienLocation::lier($ident, $document, $occupation));
                self::json(['ok' => true]);
                return;
            }
        }
        throw new \DomainException('Ce choix n’est plus d’actualité : rechargez la page. Rien n’a été modifié.');
    }

    // ── LOT VACANT ET PRÉAVIS ────────────────────────────────────────────────
    // ⚠️ DES NOTES DE LA PAGE, PAS UN ACTE : aucun bail n'est clos, aucun lot ne change dans MBI.

    private static function lotVacant(array $membre, Identite $ident, array $post): void
    {
        $compte = (int) ($post['compte'] ?? 0);
        $p = self::exiger($ident, $compte);
        $bien = (int) ($post['bien'] ?? 0);
        $etat = (string) ($post['vacant'] ?? '');
        $lot = array_values(array_filter($p['donnees']['biens'], static fn (array $l): bool => (int) $l['ancres']['BIEN'] === $bien))[0] ?? null;
        if ($lot === null || !in_array($etat, ['0', '1', 'occupe', ...array_keys(Etats::SORTIES)], true)) {
            throw new \DomainException('Ce lot n’appartient pas au propriétaire affiché. Rien n’a été enregistré.');
        }
        $note = [];
        if ($etat === '1' && isset($lot['sortie'])) {
            throw new \DomainException('Ce lot a déjà reçu une réponse (' . Etats::SORTIES[$lot['sortie']['motif']] . ') : rechargez la page. Rien n’a été enregistré.');
        }
        if ($etat === '1' && !isset($lot['vacant'])) {
            // ce que la confirmation connaît CE JOUR-LÀ : les occupations qu'elle retire, et le dernier loyer
            $baux = \Mbi\Ged\Liste::parmi($ident, 'baux', 'id_bien', [$bien]);
            $note = ['occupations' => Etats::occupationsDe($lot), 'dernier' => Loyers::de(array_values($baux))['dernier']];
        } elseif ($etat === '1') {
            self::json(['ok' => true]);   // déjà confirmé : la première confirmation reste
            return;
        } elseif (isset(Etats::SORTIES[$etat])) {
            if (!isset($lot['a_confirmer'])) {
                throw new \DomainException('Ce lot n’attend plus de réponse : rechargez la page. Rien n’a été enregistré.');
            }
            $baux = \Mbi\Ged\Liste::parmi($ident, 'baux', 'id_bien', [$bien]);
            $note = ['occupations' => Etats::occupationsDe($lot), 'dernier' => Loyers::de(array_values($baux))['dernier']];
        } elseif ($etat === 'occupe') {
            if (!isset($lot['a_confirmer'])) {
                throw new \DomainException('Ce lot n’attend plus de réponse : rechargez la page. Rien n’a été enregistré.');
            }
            $note = ['raison' => $lot['a_confirmer']];
        }
        Registre::lotVacant($bien, $etat, $compte, $membre['nom'], $note);
        self::json(['ok' => true]);
    }

    private static function preavis(array $membre, Identite $ident, array $post): void
    {
        $compte = (int) ($post['compte'] ?? 0);
        $p = self::exiger($ident, $compte);
        $occupation = (int) ($post['occupation'] ?? 0);
        $etat = (string) ($post['actif'] ?? '');
        $lieu = Etats::location($p['donnees'], $occupation);
        if ($lieu === null || !in_array($etat, ['0', '1'], true)) {
            throw new \DomainException('Cette location n’appartient pas au propriétaire affiché. Rien n’a été enregistré.');
        }
        $fin = trim((string) ($post['fin'] ?? ''));
        if ($etat === '1' && $fin !== '' && !Etats::dateValide($fin)) {
            throw new \DomainException('La date de fin de préavis est illisible. Rien n’a été enregistré.');
        }
        if ($etat === '1' && $fin === '' && (string) (Registre::etatsDesLots()['preavis'][(string) $occupation]['fin'] ?? '') !== '') {
            self::json(['ok' => true]);   // une autre personne a déjà noté le préavis et sa date : une case cochée sur une page ancienne ne l'efface pas
            return;
        }
        Registre::preavis($occupation, $etat === '1' ? ['fin' => $fin, 'compte' => $compte, 'lot' => $lieu['lot'], 'locataire' => $lieu['locataire']] : null, $membre['nom']);
        self::json(['ok' => true]);
    }

    /** Le libellé du courrier classé en GED (type « courrier », sur le compte du propriétaire). */
    private const LIBELLE_RESILIATION = 'Résiliation mandat de gestion';

    /**
     * « Fin de gestion » sur le propriétaire : la cause, l'explication et le courrier de résiliation. `actif` : '1' déclarer, '0' annuler, 'courrier' charger le courrier après coup.
     * ⚠️ LA FIN EST UNE NOTE DE LA PAGE : rien n'est clos dans MBI. LE COURRIER, LUI, EST UN VRAI DOCUMENT classé en GED.
     * ⚠️ TOUT SE VÉRIFIE AVANT LE CLASSEMENT, et un courrier refusé n'enregistre pas la fin de gestion.
     */
    private static function finDeGestion(array $membre, Identite $ident, array $post, array $fichiers): void
    {
        $compte = (int) ($post['compte'] ?? 0);
        $p = self::exiger($ident, $compte);
        $comptes = array_map('intval', $p['donnees']['comptes'] ?? [$compte]);
        $actif = (string) ($post['actif'] ?? '');
        if (!in_array($actif, ['0', '1', 'courrier'], true)) {
            throw new \DomainException('Demande illisible. Rien n’a été enregistré.');
        }
        if ($actif === '0') {
            Registre::noterFinDeGestion($comptes, null, $membre['nom']);
            self::json(['ok' => true]);
            return;
        }
        $envoi = $fichiers['fichier'] ?? null;
        if (is_array($envoi) && (int) ($envoi['error'] ?? 0) === 4) {
            $envoi = null;   // aucun fichier choisi
        }
        $deja = Registre::finDeGestion($comptes);
        $fin = null;
        if ($actif === '1') {
            if ($deja !== null) {
                self::json(['ok' => true]);   // déjà déclarée : la première reste, et rien n'est classé une seconde fois
                return;
            }
            $cause = (string) ($post['cause'] ?? '');
            $precision = trim((string) ($post['precision'] ?? ''));
            if (!isset(Etats::CAUSES_DE_FIN[$cause])) {
                throw new \DomainException('Choisissez la cause de la fin de gestion. Rien n’a été enregistré.');
            }
            if ($cause === 'autre' && $precision === '') {
                throw new \DomainException('Expliquez la cause. Rien n’a été enregistré.');
            }
            if (mb_strlen($precision) > 1000) {
                throw new \DomainException('L’explication dépasse 1 000 caractères. Rien n’a été enregistré.');
            }
            $dateFin = trim((string) ($post['date_fin'] ?? ''));
            $trimestre = trim((string) ($post['trimestre'] ?? ''));
            if (($dateFin !== '' && !Etats::dateValide($dateFin)) || ($trimestre !== '' && !Etats::trimestreValide($trimestre))) {
                throw new \DomainException('La date ou le trimestre de fin est illisible. Rien n’a été enregistré.');
            }
            if ($dateFin === '' && $trimestre === '') {
                throw new \DomainException('Indiquez la date de fin de gestion, ou à défaut son trimestre. Rien n’a été enregistré.');
            }
            if ($envoi === null && Registre::courrierDeResiliation($comptes) === null && (string) ($post['sans_courrier'] ?? '') !== '1') {
                throw new \DomainException('Chargez le courrier de résiliation, ou cochez « Je n’ai pas encore le courrier ». Rien n’a été enregistré.');
            }
            $fin = ['cause' => $cause, 'precision' => $precision, 'date_fin' => $dateFin, 'trimestre' => $dateFin === '' ? $trimestre : ''];
        } elseif ($deja === null || $envoi === null) {
            throw new \DomainException('Aucun courrier à classer ici : rechargez la page. Rien n’a été enregistré.');
        }
        if ($envoi !== null) {
            $refus = GedDepot::refusEnvoi($envoi, (int) ($_SERVER['CONTENT_LENGTH'] ?? 0));
            if ($refus !== null) {
                throw new \DomainException($refus);
            }
            // ⚠️ l'ancrage et l'agence sont CEUX DU PROPRIÉTAIRE affiché, jamais ceux de la requête
            $doc = Chrono::etape('classement', static fn (): array => GedDepot::deposer($ident, 'MANDANT', (int) $p['donnees']['compte']['id'], 'courrier', self::LIBELLE_RESILIATION, $envoi, (int) $p['agence']));
            Registre::noterCourrier($comptes, (int) $doc['id'], mb_substr(basename((string) ($envoi['name'] ?? 'courrier')), 0, 150), $membre['nom']);
        }
        if ($fin !== null) {
            Registre::noterFinDeGestion($comptes, $fin, $membre['nom']);
        }
        self::json(['ok' => true]);
    }

    // ── LE COMMENTAIRE DU PROPRIÉTAIRE ───────────────────────────────────────

    /** Posé par tout membre de la page, sur un propriétaire de la page. */
    private static function commenter(array $membre, Identite $ident, array $post): void
    {
        $compte = (int) ($post['compte'] ?? 0);
        self::exigerDroit($ident, $compte);
        $texte = trim(str_replace(["\r\n", "\r"], "\n", (string) ($post['texte'] ?? '')));
        if (!mb_check_encoding($texte, 'UTF-8') || mb_strlen($texte) > Registre::COMMENTAIRE_MAX) {
            // jamais coupé en silence
            throw new \DomainException('Le commentaire dépasse ' . Registre::COMMENTAIRE_MAX . ' caractères. Rien n’a été enregistré.');
        }
        $r = Registre::commenter(self::cleCommentaire($ident, $compte), $texte, (int) ($post['version'] ?? 0), $membre['nom']);
        $a = $r['actuel'];
        $vu = ['texte' => (string) ($a['texte'] ?? ''), 'version' => (int) ($a['version'] ?? 0), 'mention' => Page::mentionCommentaire($a)];
        if (!$r['ok']) {
            self::json(['conflit' => true] + $vu, 409);
            return;
        }
        self::json(['ok' => true] + $vu);
    }

    // ── LES RÉPONSES ─────────────────────────────────────────────────────────

    /** @param array<string,mixed> $v */
    private static function json(array $v, int $code = 200): void
    {
        http_response_code($code);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: private, no-store');
        header('X-Content-Type-Options: nosniff');
        echo json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    private static function html(string $h, int $code): void
    {
        http_response_code($code);
        header('Content-Type: text/html; charset=utf-8');
        header('Cache-Control: private, no-store');
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: DENY');
        header('Referrer-Policy: same-origin');
        echo $h;
    }
}
