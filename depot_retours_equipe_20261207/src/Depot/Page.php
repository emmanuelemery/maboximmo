<?php
declare(strict_types=1);

namespace Mbi\Depot;

use Mbi\Ui\Jeton;
use Mbi\Ui\PiecesGestionVue;

/**
 * LA PAGE, SEULE : ni barre latérale, ni recherche générale, ni aucun lien hors d'elle-même. Tout le reste s'ouvre en fenêtre.
 * ⚠️ Une page entière, avec son style et son script dedans : elle ne dépend d'aucune adresse que le compte restreint n'a pas.
 */
final class Page
{
    private static function h(string $s): string
    {
        return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /** @param array<string,mixed> $moi @param array<string,mixed> $membre @param array<string,mixed> $v */
    public static function rendre(array $moi, array $membre, array $v): string
    {
        $jeton = Jeton::poser();
        $d = $v['donnees'] ?? null;
        $noms = implode(' et ', array_map(static fn (array $a): string => (string) $a['nom'], $v['agences'] ?? []));
        $racine = '';
        $droite = '';
        $note = '';
        if (!empty($v['introuvable'])) {
            $gauche = '<p class="notice">Ce propriétaire n’est pas dans la page de dépôt.</p><p><a href="/depot">← Tous les propriétaires</a></p>';
        } elseif ($d === null) {
            $liste = $v['proprietaires'] ?? [];
            // la liste de la page actuelle, ses liens ramenés ici
            $gauche = ($v['agences'] ?? []) === [] ? '<p class="notice">Aucune agence de Riom ou Chamalières n’est ouverte à votre compte. Prévenez ' . self::h(Reglages::referent()['nom']) . '.</p>'
                : str_replace('href="/ged/pieces?compte=', 'href="/depot?compte=', PiecesGestionVue::choix(array_map(
                    static fn (array $p): array => ['url' => (string) preg_replace('/^.*compte=(\d+).*$/', '/ged/pieces?compte=$1', (string) $p['url'])] + $p, $liste), [], 0));
            $droite = '<p class="pg-note">Choisissez un propriétaire : son dossier OneDrive s’affiche ici, en lecture seule.</p>';
        } else {
            $compte = (int) $d['compte']['id'];
            $gauche = '<p class="pg-legende"><a href="/depot">← Tous les propriétaires</a></p><h2 class="dp-nom">' . self::h((string) $d['proprietaire']['nom']) . '</h2>'
                . PiecesGestionVue::entitesParBien($d, $v['signales'] ?? [], Groupe::offres($d), array_merge(self::propositions($compte, $v['propositions'] ?? []), self::ecartes($compte, $v['ecartes'] ?? [])), $v['absences'] ?? [], !empty($v['statuts_actifs']));
            $racine = ' id="pg" data-csrf="' . self::h($jeton) . '" data-agence="0" data-compte="' . $compte . '" data-depot="/depot/deposer" data-doc-seul="/depot/document"';
            $droite = self::drive($membre, $compte, $v['dossier'] ?? null, $v['analyse'] ?? null);
            $note = self::commentaire((string) $d['proprietaire']['nom'], $v['commentaire'] ?? null);
        }

        if ($d !== null) {
            $gauche = str_replace('<h3 class="dp-titre-niveau">1 · Propriétaire</h3>', self::alerteVacants($d) . '<h3 class="dp-titre-niveau">1 · Propriétaire</h3>', $gauche);
        }
        if ($d === null && empty($v['introuvable']) && ($v['departs'] ?? []) !== []) {
            $gauche = self::departs($v['departs']) . $gauche;
        }
        if ($d === null && empty($v['introuvable']) && ($v['compteurs'] ?? []) !== []) {
            $gauche = self::enAttente($v['proprietaires'] ?? [], $v['compteurs']) . $gauche;
        }

        if ($d === null && empty($v['introuvable']) && ($v['agences'] ?? []) !== []) {
            $gauche = self::vues($v['vacances'] ?? [], $gauche, $v['perdus'] ?? [], count($v['proprietaires'] ?? []), $v['finis'] ?? []);
        }

        $alertes = '';
        if ($membre['referent'] && ($v['signalements'] ?? []) !== []) {
            $lignes = '';
            foreach ($v['signalements'] as $s) {
                $lignes .= '<div class="dp-sl"><div><b>' . self::h((string) $s['proprietaire']) . '</b> · ' . self::h((string) $s['entite']) . ' · ' . self::h((string) $s['piece'])
                    . '<br><span>' . self::h((string) $s['nom']) . '</span><br><em>« ' . self::h((string) $s['message']) . ' »</em> — ' . self::h((string) $s['par'])
                    . ', le ' . self::h(date('d/m/Y à H:i', (int) strtotime((string) $s['le']))) . '</div>'
                    . '<a class="pg-voir" href="/depot?compte=' . (int) $s['compte'] . '">Ouvrir</a>'
                    . '<button type="button" class="pg-voir dp-traiter" data-id="' . self::h((string) $s['id']) . '">Marquer « Traité »</button></div>';
            }
            $n = count($v['signalements']);
            $alertes = '<button type="button" class="dp-alerte" data-ouvre="dp-liste">' . $n . ' signalement' . ($n > 1 ? 's' : '') . ' à traiter</button>'
                . '<div class="pgv-fond" id="dp-liste" hidden><div class="pgv-modal pgt-modal" role="dialog" aria-modal="true"><div class="pgv-tete"><strong>Signalements à traiter</strong>'
                . '<button type="button" class="pg-voir" data-ferme>Fermer</button></div><div class="pgt-corps"><p class="pg-note">La correction se fait avec vos accès habituels dans MBI.</p>' . $lignes . '</div></div></div>';
        }

        $initiales = (string) ($membre['nom'] ?? '');

        return '<!doctype html><html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex">'
            . '<title>Dépôt de documents — Riom et Chamalières</title>' . PiecesGestionVue::style() . self::style() . '</head><body>'
            . '<header class="dp-haut"><div><strong>Dépôt de documents</strong><small>' . self::h($noms !== '' ? $noms : 'Riom et Chamalières') . '</small></div>'
            . $alertes . (Journal::suivie((int) ($membre['id'] ?? 0)) ? '<span class="dp-trace">Votre activité sur cette page (connexions, consultations, mises à jour, avec date et heure) est enregistrée et suivie par la direction.</span>' : '')
            . (in_array((int) ($membre['id'] ?? 0), Reglages::SUIVI, true) ? '<a class="pg-voir" href="/depot/suivi">Suivi de l’équipe</a>' : '')
            . '<span class="dp-qui">' . self::h($initiales) . '</span>'
            . '<button type="button" class="pg-voir" data-ouvre="dp-aide">Aide</button>'
            . (empty($moi['depot_code']) ? '<form method="post" action="/logout">' : '<form method="post" action="/depot/deconnexion"><input type="hidden" name="csrf" value="' . self::h($jeton) . '">')
            . '<button type="submit" class="pg-voir">Se déconnecter</button></form></header>'
            . '<main' . $racine . ' class="dp-corps" data-jeton="' . self::h($jeton) . '">'
            . '<section class="dp-carte"><div class="work-body">' . $gauche . '</div>' . $note . '</section>'
            . '<section class="dp-carte"><div class="dp-titre"><strong>OneDrive du propriétaire</strong><span class="pg-ro">lecture seule</span></div><div class="dp-drive">' . $droite . '</div></section></main>'
            . '<div class="pgv-fond" id="dp-aide" hidden><div class="pgv-modal pgt-modal" role="dialog" aria-modal="true"><div class="pgv-tete"><strong>Comment déposer</strong><button type="button" class="pg-voir" data-ferme>Fermer</button></div>'
            . '<div class="pgt-corps"><p>1. Choisissez le propriétaire.</p><p>2. Glissez un fichier (de votre ordinateur ou du OneDrive à droite) sur le bouton de la pièce.</p>'
            . '<p>3. Le suivi en bas à droite dit si le dépôt a réussi, ou pourquoi il est refusé.</p><p>Le commentaire, sous les pièces, est propre à chaque propriétaire et partagé entre les personnes de la page. Cliquez sur « Enregistrer ».</p><p>Une erreur ? Ouvrez la pièce puis « Signaler une erreur » : ' . self::h(Reglages::referent()['nom']) . ' la corrige. Ne déposez pas le document une seconde fois.</p></div></div></div>'
            . '<script>' . (string) file_get_contents(dirname(__DIR__) . '/Ui/pieces_gestion.js') . '</script>'
            . '<script>' . (string) file_get_contents(__DIR__ . '/depot.js') . '</script></body></html>';
    }

    /** En tête de la liste : les propriétaires qui ont des propositions à valider. @param list<array<string,mixed>> $liste @param array<int,int> $compteurs */
    private static function enAttente(array $liste, array $compteurs): string
    {
        $liens = '';
        foreach ($liste as $l) {
            $compte = preg_match('/compte=(\d+)/', (string) $l['url'], $m) === 1 ? (int) $m[1] : 0;
            $n = array_sum(array_intersect_key($compteurs, array_flip($l['comptes'] ?? [$compte])));
            if ($n > 0) {
                $liens .= '<a class="dp-att" href="/depot?compte=' . $compte . '">' . self::h((string) $l['nom']) . ' <b>' . (int) $n . '</b></a>';
            }
        }

        return $liens === '' ? '' : '<div class="dp-prop"><strong>Propositions à valider</strong><div class="dp-atts">' . $liens . '</div></div>';
    }

    /** En haut d'une fiche : les lots qui attendent une réponse, en évidence. @param array<string,mixed> $d */
    private static function alerteVacants(array $d): string
    {
        $liens = '';
        $n = 0;
        foreach (empty($d['fin']) ? $d['biens'] : [] as $lot) {
            if (!empty($lot['a_confirmer'])) {
                $n++;
                $liens .= '<a class="dp-att echu" href="#lot-' . (int) $lot['ancres']['BIEN'] . '">' . self::h((string) $lot['nom']) . '</a>';
            }
        }

        return $n === 0 ? '' : '<div class="dp-question"><strong>' . $n . ' lot' . ($n > 1 ? 's' : '') . ' à confirmer : vacant ou occupé ?</strong><div class="dp-atts">' . $liens . '</div></div>';
    }

    /** LES FILTRES DE LA LISTE : les propriétaires, les lots à confirmer, les vacants confirmés, les notés occupés. @param list<array<string,mixed>> $vacances */
    private static function vues(array $vacances, string $tous, array $perdus = [], int $actifs = 0, array $finis = []): string
    {
        $titres = ['a_confirmer' => 'Lots vacants à confirmer', 'vacant' => 'Vacants confirmés', 'occupe' => 'Notés occupés', 'vendu' => 'Biens vendus', 'perte' => 'Gestions perdues'];
        $boutons = '<button type="button" class="on" data-vue="tous" aria-pressed="true">Propriétaires actifs <b>' . $actifs . '</b></button>';
        $vues = '<div class="dp-vue" data-nom="tous">' . $tous . '</div>';
        foreach ($titres as $nom => $titre) {
            $lignes = array_values(array_filter($vacances, static fn (array $x): bool => $x['etat'] === $nom));
            $classe = $nom === 'a_confirmer' && $lignes !== [] ? ' class="urgent"' : '';
            $partis = $nom === 'perte' ? $perdus : [];
            $declares = $nom === 'perte' ? $finis : [];
            $boutons .= '<button type="button"' . $classe . ' data-vue="' . $nom . '" aria-pressed="false">' . $titre . ' <b>' . (count($lignes) + count($partis) + count($declares)) . '</b></button>';
            $contenu = '';
            foreach ($declares as $x) {
                $contenu .= '<div class="dp-vl sorti" data-zone><div><b>' . self::h((string) $x['nom']) . '</b> · fin de gestion<br><span>' . self::h(Etats::phraseDeFin($x)) . '</span><br><span>' . (!empty($x['courrier']) ? 'Courrier de résiliation joint' : 'Courrier de résiliation manquant') . '</span><br><span>Noté par '
                    . self::h((string) $x['par']) . ', le ' . date('d/m/Y', (int) strtotime((string) $x['le'])) . '</span></div><div class="dp-reponses"><button type="button" class="pg-voir dp-fin-rouvrir" data-compte="' . (int) $x['compte']
                    . '">Annuler cette réponse</button><a class="pg-voir" href="/depot?compte=' . (int) $x['compte'] . '">Ouvrir la fiche</a></div><span class="dp-pe" role="status" aria-live="polite"></span></div>';
            }
            foreach ($partis as $x) {
                $contenu .= '<div class="dp-vl sorti"><div><b>' . self::h((string) $x['nom']) . '</b> · propriétaire parti' . ($x['lots'] !== '' ? ' · ' . self::h((string) $x['lots']) : '') . '<br><span>' . self::h((string) $x['motif']) . '</span></div>'
                    . '<span class="dp-badge-vacant">GESTION PERDUE</span></div>';
            }
            foreach ($lignes as $x) {
                $geste = static fn (string $reponse, string $c, string $texte): string => '<button type="button" class="' . $c . '" data-reponse="' . $reponse . '" data-compte="' . (int) $x['compte'] . '" data-bien="' . (int) $x['bien'] . '">' . $texte . '</button>';
                $gestes = $nom === 'a_confirmer' ? $geste('1', 'dp-ok', 'Confirmer vacant') . $geste('occupe', 'pg-voir', 'Il est occupé') . $geste('vendu', 'pg-voir dp-sortir', 'Bien vendu') . $geste('perte', 'pg-voir dp-sortir', 'Perte de gestion')
                    : $geste('0', 'pg-voir', 'Annuler cette réponse');
                $contenu .= '<div class="dp-vl' . (isset(Etats::SORTIES[$nom]) ? ' sorti' : '') . '" data-zone><div><b>' . self::h((string) $x['proprietaire']) . '</b> · ' . self::h((string) $x['lot']) . ($x['immeuble'] !== '' ? ' · ' . self::h((string) $x['immeuble']) : '')
                    . '<br><span>' . self::h((string) $x['detail']) . '</span>' . ($x['dernier'] !== null ? '<br><span>Dernier loyer appelé : ' . self::h(Loyers::phrase($x['dernier'])) . '</span>' : '') . '</div>'
                    . '<div class="dp-reponses">' . $gestes . '<a class="pg-voir" href="/depot?compte=' . (int) $x['compte'] . '">Ouvrir la fiche</a></div><span class="dp-pe" role="status" aria-live="polite"></span></div>';
            }
            $vues .= '<div class="dp-vue" data-nom="' . $nom . '" hidden>' . ($contenu === '' ? '<p class="pg-note">Aucun lot ici.</p>' : $contenu) . '</div>';
        }

        return '<div class="dp-filtres" role="group" aria-label="Filtre">' . $boutons . '</div>' . $vues;
    }

    /** En tête de la liste : les préavis notés, la date la plus proche d'abord. @param list<array<string,mixed>> $l */
    private static function departs(array $l): string
    {
        $liens = '';
        foreach ($l as $x) {
            $fin = (string) $x['fin'];
            $quand = $fin === '' ? 'date à saisir' : date('d/m/Y', (int) strtotime($fin));
            $liens .= '<a class="dp-att' . (Etats::echu($fin) ? ' echu' : '') . '" href="/depot?compte=' . (int) $x['compte'] . '">' . self::h((string) $x['proprietaire']) . ' · '
                . self::h((string) $x['locataire']) . ' <b>' . $quand . '</b></a>';
        }

        return '<div class="dp-prop"><strong>Préavis en cours (' . count($l) . ')</strong><div class="dp-atts">' . $liens . '</div></div>';
    }

    /** Ce que l'analyse propose, une carte par fichier ; la vue les range dans la fiche concernée. @param array<string,array<string,mixed>> $l @return list<array{famille:string,cle:string,id:int,html:string}> */
    private static function propositions(int $compte, array $l): array
    {
        $cartes = [];
        foreach ($l as $item => $x) {
            $voir = '/depot/drive?compte=' . $compte . '&a=fichier&f=' . rawurlencode((string) $item);
            $ok = $x['verdict'] === 'confirme';
            $per = Confirmation::perime((string) ($x['type'] ?? ''), $x['date'] ?? null);
            $cartes[] = ['famille' => (string) $x['famille'], 'cle' => (string) $x['piece_cle'], 'id' => (int) $x['id'], 'html' => '<div class="dp-pl" data-item="' . self::h((string) $item) . '"><div class="dp-pt"><span class="dp-v ' . ($ok ? 'ok' : 'doute') . '">' . ($ok ? 'Lecture concordante' : 'À vérifier') . '</span>' . ($per ? ' <span class="dp-v perime">Périmé : à mettre à jour</span>' : '') . ' <b>'
                . self::h((string) $x['piece']) . '</b> · ' . self::h((string) $x['cible']) . '</div><div class="dp-pf">' . self::h((string) $x['nom']) . '</div>'
                . '<div class="dp-pr">' . self::h(implode(' · ', (array) $x['raisons'])) . '</div><div class="dp-pa"><label>Date du document <input type="date" class="dp-date" value="' . self::h((string) ($x['date'] ?? '')) . '"></label>'
                . '<a class="pg-voir" target="_blank" rel="noopener" data-genre="' . self::h((string) $x['genre']) . '" data-nom="' . self::h((string) $x['nom']) . '" href="' . self::h($voir) . '">Voir</a>'
                . '<button type="button" class="dp-ok dp-valider">Valider</button><button type="button" class="pg-voir dp-ecarter">Écarter</button></div><div class="dp-pe" role="status" aria-live="polite"></div></div>'];
        }

        return $cartes;
    }

    /** Les documents trouvés mais écartés : posés dans leur fiche, sans bouton de validation. @param array<string,array<string,mixed>> $l @return list<array{famille:string,cle:string,id:int,html:string}> */
    private static function ecartes(int $compte, array $l): array
    {
        $cartes = [];
        foreach ($l as $item => $x) {
            $voir = '/depot/drive?compte=' . $compte . '&a=fichier&f=' . rawurlencode((string) $item);
            $date = preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', (string) ($x['date'] ?? ''), $m) === 1 ? ' · date lue : ' . $m[3] . '/' . $m[2] . '/' . $m[1] : '';
            $cartes[] = ['famille' => (string) $x['famille'], 'cle' => (string) $x['piece_cle'], 'id' => (int) $x['id'], 'html' => '<div class="dp-pl dp-ec"><div class="dp-pt"><span class="dp-v doute">Trouvé, non proposé</span> <b>'
                . self::h((string) $x['piece']) . '</b> · ' . self::h((string) $x['cible']) . '</div><div class="dp-pf">' . self::h((string) $x['nom']) . '</div>'
                . '<div class="dp-pr">' . self::h(ucfirst((string) $x['pourquoi']) . $date) . '</div><div class="dp-pa">'
                . '<a class="pg-voir" target="_blank" rel="noopener" data-genre="' . self::h((string) $x['genre']) . '" data-nom="' . self::h((string) $x['nom']) . '" href="' . self::h($voir) . '">Voir</a></div></div>'];
        }

        return $cartes;
    }

    /** « Modifié par X, le … » — ou rien tant que personne n'a écrit. @param array<string,mixed>|null $c */
    public static function mentionCommentaire(?array $c): string
    {
        return $c === null ? 'Aucun commentaire pour le moment.'
            : (((string) $c['texte']) === '' ? 'Effacé par ' : 'Enregistré par ') . $c['par'] . ', le ' . date('d/m/Y à H:i', (int) strtotime((string) $c['le'])) . '.';
    }

    /** @param array<string,mixed>|null $c */
    private static function commentaire(string $proprietaire, ?array $c): string
    {
        return '<div class="dp-com" data-version="' . (int) ($c['version'] ?? 0) . '"><label for="dp-com-texte">Commentaire sur ' . self::h($proprietaire) . '</label>'
            . '<textarea id="dp-com-texte" maxlength="' . Registre::COMMENTAIRE_MAX . '" rows="3" placeholder="Ce qu’il faut savoir sur le dossier de ce propriétaire : ce qui manque, ce qui reste à vérifier…">'
            . "\n" . self::h((string) ($c['texte'] ?? '')) . '</textarea>'
            . '<div class="dp-com-bas"><span class="dp-com-mention">' . self::h(self::mentionCommentaire($c)) . '</span>'
            . '<button type="button" class="dp-ok dp-com-ok" disabled>Enregistrer</button></div>'
            . '<div class="dp-com-etat" role="status" aria-live="polite"></div></div>';
    }

    /**
     * La colonne de droite : le dossier du propriétaire, tout de suite. Quand le nom ne le désigne pas avec certitude, le référent le choisit ICI, dans le panneau.
     *
     * @param array<string,mixed> $membre @param array<string,mixed>|null $dossier
     */
    private static function drive(array $membre, int $compte, ?array $dossier, ?array $analyse = null): string
    {
        $liste = '<div id="pgd" data-url="/depot/drive" data-compte="' . $compte . '"><div class="pg-fils" id="pgd-chemin"></div><div id="pgd-liste"><p class="pg-note">'
            . ($dossier === null ? 'Recherche du dossier dans OneDrive…' : 'Chargement…') . '</p></div>'
            . '<p class="pg-note">Cliquez des fichiers pour les sélectionner (Maj : une plage), puis glissez-les sur un bouton de pièce. Les originaux restent dans OneDrive.</p></div>';
        if ($dossier === null) {
            // pas encore connu : la recherche se fait APRÈS l'affichage ; les deux messages d'échec attendent, cachés, le script les montre
            $echec = $membre['referent'] ? 'Le nom ne désigne pas un dossier avec certitude : choisissez-le ci-dessous.'
                : 'Le dossier OneDrive de ce propriétaire n’a pas pu être reconnu avec certitude. Demandez à ' . self::h(Reglages::referent()['nom'])
                    . ' de le désigner. Vous pouvez déposer depuis votre ordinateur.';

            return '<p class="pg-note dp-origine" hidden></p><p class="notice dp-introuvable" hidden>' . $echec . '</p>'
                . ($membre['referent'] ? '<div class="dp-choix" data-compte="' . $compte . '" hidden></div>' : '') . $liste;
        }
        $origine = !empty($dossier['auto']) ? 'Dossier ouvert d’après le nom du propriétaire : vérifiez que c’est le bon.' : 'Dossier choisi par ' . self::h((string) $dossier['par']) . '.';
        $changer = $membre['referent'] ? ' <button type="button" class="pg-voir dp-choisir">Changer de dossier</button>' : '';

        return self::blocAnalyse($compte, $analyse) . '<p class="pg-note">' . $origine . $changer . '</p>' . ($membre['referent'] ? '<div class="dp-choix" data-compte="' . $compte . '" hidden></div>' : '') . $liste;
    }

    /** EN HAUT DE LA CARTE : le bouton qui lance l'analyse du dossier par Claude, et son état. @param array<string,mixed>|null $e */
    private static function blocAnalyse(int $compte, ?array $e): string
    {
        $en = ($e['etat'] ?? '') === 'en_cours';

        return '<div class="dp-an" data-compte="' . $compte . '" data-etat="' . self::h((string) ($e['etat'] ?? 'jamais')) . '"><button type="button" class="dp-ok dp-an-go"' . ($en ? ' disabled' : '')
            . ' title="Claude lit les documents probables de ce dossier, propose leur classement et relève leur date. Rien n’entre en GED sans votre validation.">Lancer l’analyse du dossier</button>'
            . '<span class="dp-an-etat" role="status" aria-live="polite">' . self::h(self::texteAnalyse($e ?? [])) . '</span>'
            . '<span class="dp-an-chrono" title="Temps écoulé, à titre indicatif" data-ecoule="' . ($en ? max(0, time() - (int) ($e['debut'] ?? time())) : -1) . '"></span></div>';
    }

    /** 75 → « 1 min 15 s » */
    public static function duree(int $s): string
    {
        return $s < 60 ? $s . ' s' : intdiv($s, 60) . ' min ' . str_pad((string) ($s % 60), 2, '0', STR_PAD_LEFT) . ' s';
    }

    /** Ce que la page dit de l'analyse. @param array<string,mixed> $e */
    public static function texteAnalyse(array $e): string
    {
        $le = static fn (string $k): string => isset($e[$k]) ? date('d/m/Y à H:i', (int) $e[$k]) : '';
        $nb = static fn (int $n, string $mot): string => $n . ' ' . $mot . ($n > 1 ? 's' : '');
        switch ($e['etat'] ?? 'jamais') {
            case 'en_cours':
                return 'Analyse en cours' . (isset($e['par']) ? ' (lancée par ' . $e['par'] . ')' : '') . ' : ' . (string) ($e['phase'] ?? '…');
            case 'fini':
                $lus = (int) ($e['lus'] ?? 0);
                $deja = (int) ($e['deja'] ?? 0);
                $cout = (float) ($e['cout'] ?? 0);

                return 'Dernière analyse le ' . $le('fin') . (isset($e['par']) ? ' par ' . $e['par'] : '') . ' : ' . $lus . ' nouveau' . ($lus > 1 ? 'x' : '') . ' document' . ($lus > 1 ? 's' : '') . ' lu' . ($lus > 1 ? 's' : '')
                    . ($deja > 0 ? ', ' . $deja . ' déjà lu' . ($deja > 1 ? 's' : '') . ' (non repayé' . ($deja > 1 ? 's' : '') . ')' : '')
                    . ($cout < 0.005 ? ' · gratuite : rien de nouveau à payer' : ' · coût ' . number_format($cout, 2, ',', ' ') . ' $')
                    . ' · durée ' . self::duree((int) ($e['duree'] ?? max(0, (int) ($e['fin'] ?? 0) - (int) ($e['debut'] ?? 0)))) . ' (indicative)'
                    . (!empty($e['plafond_atteint']) ? '. Arrêtée au plafond de coût : relancez pour continuer' : '') . ((int) ($e['echecs'] ?? 0) > 0 ? '. ' . $nb((int) $e['echecs'], 'fichier') . ' non lu' . ((int) $e['echecs'] > 1 ? 's' : '') : '') . '.';
            case 'echec':
                return 'L’analyse n’a pas abouti : ' . (string) ($e['erreur'] ?? 'cause inconnue') . ' Rien n’a été modifié.';
            case 'interrompue':
                return 'La dernière analyse s’est interrompue : relancez-la.';
            default:
                return '';
        }
    }

    private static function style(): string
    {
        return '<style>:root{--ink:#202534;--muted:#66727f;--green:#3e9766}*{box-sizing:border-box}body{margin:0;font:14px/1.45 Inter,system-ui,-apple-system,"Segoe UI",sans-serif;color:var(--ink);background:#eef2f5}'
            . '.dp-haut{display:flex;gap:12px;align-items:center;padding:12px 20px;color:#fff;background:linear-gradient(180deg,#4d6575,#435867)}.dp-haut>div{flex:1;display:flex;flex-direction:column}'
            . '.dp-haut strong{font-size:17px}.dp-haut small{opacity:.85}.dp-haut form{margin:0}.dp-haut .pgt-corps{color:#202534}.dp-qui{font-size:13px;font-weight:650}'
            . '.dp-alerte{border:0;border-radius:999px;padding:6px 14px;font:inherit;font-size:13px;font-weight:700;background:#f2d57e;color:#4a3a05;cursor:pointer}'
            . '.dp-corps{display:grid;grid-template-columns:minmax(0,1.35fr) minmax(0,1fr);gap:14px;padding:14px;height:calc(100vh - 66px)}'
            . '.dp-carte{display:flex;flex-direction:column;min-height:0;background:#fff;border:1px solid #dde4ea;border-radius:14px;overflow:hidden}'
            . '.work-body,.dp-drive{flex:1;min-height:0;overflow:auto;padding:14px}.dp-titre{display:flex;justify-content:space-between;padding:12px 14px;border-bottom:1px solid #e8edf1}'
            . '.dp-bien{margin:0 0 14px;border:2px solid #b9c9d4;border-radius:14px;overflow:hidden}'
            . '.dp-bien-tete{padding:10px 14px;background:#e7eef3;border-bottom:1px solid #b9c9d4}.dp-bien-tete strong{font-size:15px}.dp-bien-ligne{display:flex;flex-wrap:wrap;gap:4px 14px;justify-content:space-between;align-items:baseline}.dp-bien-ligne b{margin-left:auto;text-align:right;font-size:15px}.dp-bien-ligne b.dp-bien-vide{font-size:12px;font-weight:500;color:#66727f}.dp-bien-tete span{font-size:12px;color:#44525e}'
            . '.dp-bien-corps{padding:10px 10px 0}.dp-titre-niveau{font-size:15px;margin:18px 0 8px;padding-bottom:4px;border-bottom:2px solid #b9c9d4}'
            . '.dp-aussi{display:flex;flex-wrap:wrap;gap:8px;align-items:center;margin-top:8px;padding:8px 10px;border:1px dashed #8fb6c9;border-radius:9px;background:#f3f8fb;font-size:12px}'
            . '.dp-nom{font-size:18px;margin:0 0 10px}.notice{padding:10px 12px;border-radius:10px;background:#f6efd9;color:#5c4a12;font-size:13px}'
            . '.dp-dep-vers{display:block;width:100%;margin-top:4px;font:inherit;font-size:13px;border:1px solid #c9d3dc;border-radius:7px;padding:7px 8px;background:#fff}'
            . '.pg-liste{max-height:calc(100vh - 230px)}.dp-signale{font-size:12px;font-weight:700;padding:3px 10px;border-radius:8px;background:#f6efd9;color:#6b571d}'
            . '.dp-sl{display:flex;gap:10px;align-items:center;padding:10px 0;border-top:1px solid #e8edf1;font-size:13px}.dp-sl>div{flex:1;min-width:0;overflow-wrap:anywhere}'
            . '.dp-ok{font:inherit;font-size:12px;font-weight:700;padding:6px 16px;border:0;border-radius:9px;background:var(--green);color:#fff;cursor:pointer}.dp-ok[disabled]{opacity:.5}.pgd-sel[hidden],.pg-dl[hidden],.dp-choix[hidden],#pgd[hidden],.dp-origine[hidden],.dp-introuvable[hidden]{display:none}.dp-filtre{width:100%;height:34px;margin:0 0 8px;padding:0 10px;border:1px solid #c9d3dc;border-radius:9px;font:inherit}.pg-doc{flex-wrap:wrap}.pg-doc-nom{flex-basis:100%;white-space:normal;overflow-wrap:anywhere}.dp-zone{width:100%;min-height:76px;padding:10px;border:1px solid #c9d3dc;border-radius:10px;font:inherit}'
            . '.dp-an{display:flex;flex-wrap:wrap;gap:6px 10px;align-items:center;margin:0 0 12px;padding:8px 10px;border:1px solid #c3d9cd;border-radius:10px;background:#f4faf6}.dp-an-etat{font-size:12px;color:#44525e;flex:1;min-width:180px}.dp-an-chrono{font-size:12px;font-weight:650;color:#44525e;font-variant-numeric:tabular-nums}.dp-an-chrono:empty{display:none}.dp-v.perime{background:#f6d9d3;color:#8a2f1a}.dp-abs{display:flex;flex-wrap:wrap;gap:6px 10px;align-items:center;margin-top:10px;padding-top:8px;border-top:1px dashed #cdd6dc;font-size:12px;color:#44525e}.pg-p.absente{border-style:dashed;opacity:.8}.dp-abs-e.ko{color:#a23b3b}.dp-prop{margin:0 0 12px;padding:10px 12px;border:1px solid #c3d9cd;border-radius:12px;background:#f4faf6}.dp-pl{padding:8px 0;border-top:1px solid #d9e8df;font-size:13px}'
            . '.dp-pf{overflow-wrap:anywhere;color:var(--muted)}.dp-pr{font-size:12px;color:var(--muted)}.dp-pa{display:flex;flex-wrap:wrap;gap:8px;align-items:center;margin-top:6px;font-size:12px}'
            . '.dp-date{font:inherit;font-size:12px;border:1px solid #c9d3dc;border-radius:7px;padding:3px 6px}.dp-v{font-size:11px;font-weight:700;padding:2px 8px;border-radius:999px}.dp-v.ok{background:#d8efe1;color:#1f6a3e}.dp-v.doute{background:#f6e5c4;color:#6b4a0c}'
            . '.dp-pe{font-size:12px;color:#9a3324}.dp-atts{display:flex;flex-wrap:wrap;gap:6px;margin-top:8px}.dp-att{padding:4px 10px;border:1px solid #c3d9cd;border-radius:999px;background:#fff;font-size:12px;text-decoration:none;color:var(--ink)}'
            . '.dp-com{flex:none;padding:10px 14px 12px;border-top:1px solid #e8edf1;background:#fafbfc}.dp-com label{display:block;font-size:13px;font-weight:700;margin-bottom:6px}'
            . '.dp-com textarea{width:100%;min-height:64px;max-height:30vh;resize:vertical;padding:8px 10px;border:1px solid #c9d3dc;border-radius:10px;font:inherit;font-size:13px}'
            . '.dp-com-bas{display:flex;gap:10px;align-items:center;justify-content:space-between;margin-top:6px}.dp-com-mention{font-size:12px;color:var(--muted)}'
            . '.dp-st{display:flex;flex-wrap:wrap;gap:6px 10px;align-items:center;margin-top:10px;padding-top:8px;border-top:1px dashed #cdd6dc;font-size:12px;color:#44525e}.dp-st-e{font-size:12px}.dp-st-e.ko{color:#a23b3b}'
            . '.dp-loc{display:flex;flex-wrap:wrap;gap:6px 10px;align-items:center;margin:8px 0 0;padding:7px 10px;border:1px solid #dde4ea;border-radius:9px;background:#fafbfc;font-size:13px}.dp-loc-lot{font-weight:650}.dp-loc-form{display:inline-flex;flex-wrap:wrap;gap:6px;align-items:center}'
            . '.dp-loc-nom{font:inherit;font-size:13px;border:1px solid #c9d3dc;border-radius:7px;padding:5px 8px;min-width:240px}.dp-loc-retirer.confirme{background:#f6d9d3;border-color:#c98b7d;color:#8a2f1a}.dp-retire{background:#f4f4f4;color:#5c6878}'
            . '.dp-com-etat{font-size:12px;margin-top:4px}.dp-com-etat.ok{color:#2c7a4b}.dp-com-etat.ko{color:#9a3324;white-space:pre-wrap;overflow-wrap:anywhere}'
            . '.pg-voir:focus-visible,.pg-p:focus-visible,.dp-alerte:focus-visible{outline:3px solid #8fb6c9;outline-offset:2px}'
            . '.dp-etat-lot{display:flex;flex-wrap:wrap;gap:6px 14px;align-items:center;margin:8px 0 0;padding:7px 10px;border:1px solid #dde4ea;border-radius:9px;background:#fafbfc;font-size:13px}'
            . '.dp-etat-lot label{display:flex;gap:6px;align-items:center;margin:0;font-weight:650;cursor:pointer}.dp-etat-lot input[type=checkbox]{width:16px;height:16px}'
            . '.dp-etat-lot.actif{border-color:#e0b95c;background:#fdf6e3}.dp-preavis-fin{font:inherit;font-size:12px;border:1px solid #c9d3dc;border-radius:7px;padding:3px 6px}'
            . '.dp-etat-note{font-size:12px;color:var(--muted)}.dp-echu{font-size:12px;color:#9a3324}.dp-att.echu{border-color:#d99a8d;background:#fbeeeb}'
            . '.dp-question,.dp-confirme{display:flex;flex-direction:column;gap:6px;margin:8px 0;padding:11px 13px;border:2px solid #d97706;border-radius:11px;background:#fff3dc;font-size:13px}'
            . '.dp-question strong,.dp-confirme strong{font-size:14px;color:#8a4b04}.dp-confirme{width:100%}.dp-confirme[hidden],.dp-vue[hidden]{display:none}'
            . '.dp-reponses{display:flex;flex-wrap:wrap;gap:8px;align-items:center}.dp-etat-lot.vacant{border:2px solid #7c8a96;background:#eef1f4}'
            . '.dp-badge-vacant{font-size:11px;font-weight:800;letter-spacing:.04em;padding:3px 9px;border-radius:999px;background:#435867;color:#fff}'
            . '.dp-loyer{margin:8px 0 0;padding:7px 10px;border-left:3px solid #8fb6c9;background:#f3f8fb;font-size:12.5px}.dp-ecart{font-weight:700}'
            . '.dp-joindre{padding:6px 12px;border:2px dashed #b7791f;border-radius:9px;background:#fff;cursor:pointer}.dp-joint{font-size:12px;font-weight:700;color:#2c7a4b}'
            . '.dp-filtres{display:flex;flex-wrap:wrap;gap:6px;margin:0 0 12px}.dp-filtres button{font:inherit;font-size:12.5px;font-weight:650;padding:6px 13px;border:1px solid #c9d3dc;border-radius:999px;background:#fff;cursor:pointer}'
            . '.dp-filtres button.urgent{border-color:#d97706;background:#fff3dc;color:#8a4b04}.dp-filtres button.on{background:#435867;border-color:#435867;color:#fff}'
            . '.dp-vl{display:flex;flex-wrap:wrap;gap:8px 14px;align-items:center;justify-content:space-between;padding:10px 0;border-top:1px solid #e8edf1;font-size:13px}.dp-vl>div:first-child{flex:1;min-width:220px}'
            . '.dp-vl span{color:var(--muted);font-size:12px}.dp-vl.fait{opacity:.6}.dp-vl .dp-pe{color:#2c7a4b}.dp-vl a.pg-voir{text-decoration:none}'
            . '.dp-vl.sorti,.dp-etat-lot.sorti{background:#e3e3e3;color:#6d6d6d;border-radius:9px;padding-left:10px;padding-right:10px}.dp-bien.sorti{border-color:#bdbdbd;filter:grayscale(1);opacity:.75}'
            . '.dp-ag{margin-left:6px;padding:1px 8px;border:1px solid #c9d3dc;border-radius:999px;font-size:11px;color:var(--muted);white-space:nowrap}'
            . '.dp-trace{font-size:11px;line-height:1.35;max-width:330px;opacity:.85}.dp-haut a.pg-voir{text-decoration:none}'
            . '.dp-carte.dp-voit>.dp-titre,.dp-carte.dp-voit>.dp-drive{display:none}.dp-vision{flex:1;min-height:0;display:flex;flex-direction:column}.dp-vision[hidden]{display:none}'
            . '.dp-vision-tete{display:flex;gap:10px;align-items:center;justify-content:space-between;padding:10px 14px;border-bottom:1px solid #e8edf1}.dp-vision-tete strong{min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}.dp-vision-tete button{flex:none}.dp-vision .pgv-corps{flex:1 1 auto}'
            . '@media (max-width:860px){.dp-vision{height:80vh}}'
            . '.dp-fin-quand{display:grid;grid-template-columns:1fr 1fr;gap:10px}.dp-fin-date,.dp-fin-trimestre{font:inherit;font-size:13px;border:1px solid #c9d3dc;border-radius:7px;padding:7px 8px;background:#fff;width:100%;box-sizing:border-box}'
            . '.dp-candidats{display:flex;flex-direction:column;gap:5px;margin:0 0 10px;padding:10px;border:1px solid #c3d9cd;border-radius:10px;background:#f4faf6;font-size:13px}.dp-candidats button{text-align:left}.dp-candidats small{color:var(--muted);font-weight:400}'
            . '.dp-fin{margin-top:8px}.dp-fin-form{display:flex;flex-direction:column;gap:12px;font-size:13px}.dp-fin-effets{padding:10px 13px;border:2px solid #d97706;border-radius:11px;background:#fff3dc}.dp-fin-effets ul{margin:6px 0 0;padding-left:18px}.dp-fin-effets li{margin:3px 0}'
            . '.dp-fin-champ{display:flex;flex-direction:column;gap:5px;font-weight:700}.dp-fin-champ>*{font-weight:400}.dp-fin-cause,.dp-fin-precision{font:inherit;font-size:13px;border:1px solid #c9d3dc;border-radius:7px;padding:7px 8px;background:#fff;width:100%;box-sizing:border-box}.dp-fin-precision{resize:vertical}'
            . '.dp-fin-zone{display:block;padding:14px;border:2px dashed #b7791f;border-radius:10px;background:#fffdf8;text-align:center;cursor:pointer;overflow-wrap:anywhere}.dp-fin-zone.choisi{border-style:solid;border-color:#2c7a4b;background:#f4faf6}'
            . '.dp-fin-sans{display:flex;gap:7px;align-items:center;cursor:pointer}.dp-fin-manque{display:flex;flex-wrap:wrap;gap:8px 12px;align-items:center;flex-basis:100%}.dp-fin-manque .dp-fin-zone{padding:7px 14px}'
            . '.dp-sortir.arme{background:#b45309;border-color:#b45309;color:#fff;font-weight:700}'
            . '@media (max-width:860px){.dp-corps{grid-template-columns:1fr;height:auto}.dp-haut{flex-wrap:wrap}}</style>';
    }
}
