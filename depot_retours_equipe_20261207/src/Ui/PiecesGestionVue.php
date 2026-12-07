<?php
declare(strict_types=1);

namespace Mbi\Ui;

/**
 * ═══════════════════════════════════════════════════════════════════════════
 *  « COMPLÉTER LES DOSSIERS » — le HTML des deux colonnes, et rien d'autre (24/11/2026)
 * ═══════════════════════════════════════════════════════════════════════════
 *
 * À gauche les entités du propriétaire (lui, ses immeubles, ses biens, leurs locataires) et leurs pièces en boutons ; à droite le OneDrive de la gestion.
 * Un bouton est VERT (pièce en place), ORANGE (à revoir : périmée, ou pas assez nombreuse), ROUGE (manquante), BLEU (proposée par la recherche
 * automatique) ; une pièce SUIVIE (pas due par tous) est en pointillé et ne compte pas.
 *
 * ⚠️ LA PAGE EST CELLE DE LA COQUILLE MBI2 (`PiecesGestionCoquille` : le design de la coquille Syndic, dans la gestion) : cette classe ne rend que le contenu des deux panneaux et SES SEULES
 *    règles propres (boutons de pièces). Les couleurs viennent des jetons de la charte (`--green`, `--ink`, `--muted`, les teintes de `.notice`), jamais d'un hexadécimal propre.
 * ⚠️ TOUT CE QUI VIENT DE LA BASE EST ÉCHAPPÉ ICI. La coquille reçoit du HTML déjà sûr.
 */
final class PiecesGestionVue
{
    private static function h(string $s): string
    {
        return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /** Les règles propres aux boutons de pièces (le reste est dans `coquille_mbi2.css`). */
    public static function style(): string
    {
        return '<style>'
            . '.pg-ent{border:1px solid rgba(180,194,207,.5);border-radius:10px;margin:0 0 10px;overflow:hidden;background:rgba(255,255,255,.5)}'
            . '.pg-ent .pg-ent{margin:8px 10px 0;border-style:dashed}'
            . '.pg-et{display:flex;justify-content:space-between;align-items:baseline;gap:8px;padding:7px 12px;background:rgba(255,255,255,.55);font-weight:700;font-size:13px}'
            . '.pg-et a{color:inherit;text-decoration:none}.pg-et small{font-weight:500;color:var(--muted)}'
            . '.pg-pb{display:flex;flex-wrap:wrap;gap:6px;padding:8px 12px}'
            . '.pg-p{border:1px solid rgba(180,194,207,.8);border-radius:9px;padding:4px 10px;font-size:12px;font-weight:650;display:inline-flex;gap:5px;align-items:center;background:rgba(255,255,255,.75);color:var(--ink);font-family:inherit}'
            . '.pg-p.valides{background:rgba(62,151,102,.14);border-color:var(--green);color:#25593c}'
            . '.pg-p.a_revoir{background:rgba(232,222,190,.55);border-color:rgba(181,155,77,.6);color:#6b571d}'
            . '.pg-p.manquantes{border-color:rgba(158,70,70,.45);color:#7a3434}'
            . '.pg-p.suivie{border-style:dashed}.pg-p.suivie.manquantes{border-color:rgba(180,194,207,.9);color:var(--muted)}'
            . '.pg-n{font-size:11px;opacity:.8}'
            . 'button.pg-p{cursor:pointer}button.pg-p[aria-expanded=true]{box-shadow:0 0 0 2px #435867}'
            . 'button.pg-p.sug,button.pg-p.sur{background:rgba(67,88,103,.13);border-color:#435867;color:#2f4452}'
            . '.pg-bar{height:6px;border-radius:3px;background:rgba(32,37,52,.1);overflow:hidden;margin:6px 0 12px}.pg-bar i{display:block;height:100%;background:var(--green)}'
            . '.pg-recherche{display:flex;gap:10px;align-items:center;margin:0 0 8px}.pg-recherche input{flex:1;min-width:0;height:36px;padding:0 12px;border:1px solid rgba(180,194,207,.9);border-radius:10px;background:rgba(255,255,255,.85);font:inherit;font-size:13px;color:var(--ink)}'
            . '.pg-agences{display:flex;flex-wrap:wrap;gap:6px;margin:0 0 10px}.pg-agences a{padding:4px 12px;border:1px solid rgba(180,194,207,.9);border-radius:999px;font-size:12px;font-weight:650;text-decoration:none;color:var(--ink);background:rgba(255,255,255,.75)}'
            . '.pg-agences a.on{background:#435867;border-color:#435867;color:#fff}'
            . '.pg-liste{overflow:auto;max-height:calc(100vh - 330px);border-top:1px solid rgba(32,37,52,.08)}.pg-liste a[hidden]{display:none}'
            . '.pg-liste a{display:flex;justify-content:space-between;padding:8px 4px;border-bottom:1px solid rgba(32,37,52,.08);text-decoration:none;color:var(--ink);font-size:13px}'
            . '.pg-liste a:hover{background:rgba(255,255,255,.55)}'
            . '.pg-legende{font-size:12px;color:var(--muted);margin:0 0 8px}.pg-note{font-size:12px;color:var(--muted);margin:4px 0}.pg-note.ko{color:#7a3434}'
            . '.pg-pan{margin:0 12px 8px;border:1px solid #435867;border-radius:10px;padding:8px 12px;background:rgba(255,255,255,.7)}'
            . '.pg-pan[hidden]{display:none}.pg-pan-t{font-weight:700;margin:0 0 4px;font-size:13px}'
            . '.pg-doc{display:flex;gap:8px;align-items:baseline;padding:4px 0;border-top:1px solid rgba(32,37,52,.08);font-size:13px}'
            . '.pg-doc-nom{flex:1;min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}.pg-doc-date{font-size:12px;color:var(--muted);white-space:nowrap}'
            . '.pg-voir{font-size:12px;font-weight:650;padding:3px 11px;border:1px solid rgba(180,194,207,.9);border-radius:8px;background:rgba(255,255,255,.85);cursor:pointer;color:var(--ink);text-decoration:none;font-family:inherit}'
            . '.pg-sugs{margin:6px 0;padding:6px 10px;border-radius:9px;background:rgba(67,88,103,.1);font-size:12px}'
            . '.pg-sug{display:flex;gap:8px;align-items:baseline;padding:2px 0}.pg-sug span{flex:1;min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}'
            . '.pg-sup{color:#7a3434}.pg-conf{margin:2px 0 6px;padding:8px 10px;border-radius:9px;background:rgba(240,222,222,.5);border:1px solid rgba(158,70,70,.3);font-size:12px}'
            . '.pg-conf label{display:flex;flex-direction:column;gap:3px}.pg-motif{height:32px;padding:0 10px;border:1px solid rgba(180,194,207,.9);border-radius:8px;font:inherit;font-size:13px}'
            . '.pg-conf-btns{display:flex;gap:8px;margin-top:8px}.pg-conf-ok{background:#7a3434;border-color:#7a3434;color:#fff}'
            . '.pg-sous-liste{margin:0 0 4px}.pg-sous{display:flex;justify-content:space-between;gap:10px;padding:5px 0 2px;margin-top:6px;font-weight:700;font-size:13px;border-top:1px solid rgba(32,37,52,.1)}'
            . '.pg-sous:first-child{border-top:0;margin-top:0}.pg-sous.valides{color:#25593c}.pg-sous.a_revoir{color:#6b571d}.pg-sous.manquantes{color:#7a3434}.pg-sous.suivie.manquantes{color:var(--muted)}'
            . '.pg-sous .pg-n{font-weight:400;color:var(--muted)}'
            . '.pgt-modal{width:min(640px,94vw);height:auto;max-height:86vh}.pgt-corps{padding:14px 18px;overflow:auto;flex:1 1 auto;background:#fff}'
            . '.pgt-tous{margin:0 0 10px}.pgt-ligne{display:flex;gap:10px;align-items:center;padding:6px 0;border-top:1px solid rgba(32,37,52,.08)}'
            . '.pgt-nom{flex:1;min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;font-size:13px}.pgt-ligne select,.pgt-tous select{height:32px;border:1px solid rgba(180,194,207,.9);border-radius:8px;font:inherit;font-size:13px;padding:0 8px;max-width:260px}'
            . '.pgt-pied{display:flex;gap:10px;justify-content:flex-end;padding:10px 18px;background:#f4f6f7;border-top:1px solid rgba(32,37,52,.08)}'
            . '.pg-dep{margin:8px 0 0;border-top:1px solid rgba(32,37,52,.08);padding-top:8px}'
            . '.pg-dz{border:1px dashed rgba(32,37,52,.35);border-radius:9px;padding:10px;text-align:center;font-size:12px}'
            . '.pg-dz.sur{background:rgba(67,88,103,.12);border-color:#435867}.pg-choisir{text-decoration:underline;cursor:pointer}.pg-fic-nom{display:block;margin-top:4px;font-weight:700}'
            . '.pg-champs{display:flex;gap:10px;align-items:end;flex-wrap:wrap;margin-top:8px;font-size:12px}.pg-champ{display:flex;flex-direction:column;gap:2px}'
            . '.pg-go{font-size:12px;font-weight:700;padding:5px 16px;border:0;border-radius:9px;background:var(--green);color:#fff;cursor:pointer;font-family:inherit}.pg-go[disabled]{opacity:.5}'
            . '.pg-res{font-size:12px;margin-top:6px}.pg-res.ko{color:#7a3434}.pg-res.ok{color:#25593c}'
            . '.pg-dh{display:flex;gap:8px;align-items:baseline;margin:0 0 6px}.pg-ro{font-size:11px;color:var(--muted);font-weight:500}.pg-fils{font-size:12px;margin:0 0 8px;line-height:1.7}'
            . 'button.pg-fil{border:0;background:none;padding:0;font:inherit;text-decoration:underline;cursor:pointer;color:inherit}'
            . '.pg-dl{display:flex;gap:8px;align-items:baseline;padding:5px 4px;border-bottom:1px solid rgba(32,37,52,.07);font-size:13px}'
            . '.pg-dl.dos{cursor:pointer}.pg-dl.dos:hover{background:rgba(255,255,255,.55)}.pg-dl.fic{cursor:grab}.pg-dl.fic:hover{background:rgba(67,88,103,.09)}'
            . '.pg-dl.sel{background:rgba(67,88,103,.2);box-shadow:inset 3px 0 0 #435867}'
            . '.pgd-sel{display:flex;justify-content:space-between;align-items:center;gap:10px;margin:0 0 6px;padding:6px 10px;border-radius:9px;background:rgba(67,88,103,.12);font-size:12px;font-weight:650}'
            . '.pg-dn{flex:1;min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}.pg-dm{font-size:11px;color:var(--muted);white-space:nowrap}'
            . '.pg-auto{margin:0 0 8px}.pg-resume{font-size:12px;margin:6px 0;padding:8px 10px;border-radius:9px;background:rgba(255,255,255,.6);border:1px solid rgba(180,194,207,.5)}'
            . '.pg-resume ul{margin:4px 0 0;padding-left:16px}.pg-ac{cursor:grab;list-style:disc}'
            . '.pgf-box{position:fixed;right:18px;bottom:18px;width:360px;max-height:46vh;display:flex;flex-direction:column;z-index:1900;background:#fff;border-radius:14px;overflow:hidden;box-shadow:0 18px 50px rgba(10,24,30,.35);border:1px solid rgba(95,162,173,.5)}'
            . '.pgf-tete{display:flex;justify-content:space-between;align-items:center;gap:8px;padding:8px 12px;color:#fff;background:linear-gradient(180deg,#93C6CD,#5FA2AD);font-size:13px}'
            . '.pgf-liste{overflow:auto;padding:4px 0}.pgf-ligne{display:flex;gap:8px;padding:5px 12px;font-size:12px;border-top:1px solid rgba(32,37,52,.06)}.pgf-ligne:first-child{border-top:0}'
            . '.pgf-ic{flex:0 0 18px;text-align:center}.pgf-nom{flex:1;min-width:0;display:flex;flex-direction:column;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;font-weight:650}'
            . '.pgf-nom small{font-weight:400;color:var(--muted);overflow:hidden;text-overflow:ellipsis}.pgf-ligne.ko{background:rgba(240,222,222,.55)}.pgf-ligne.ko .pgf-nom small{color:#7a3434;white-space:normal}'
            . '.pgf-ligne.ok{color:#25593c}.pgf-ligne.attente{color:var(--muted)}'
            . '.pgv-fond{position:fixed;inset:0;z-index:2000;background:rgba(20,36,44,.55);display:flex;align-items:center;justify-content:center;padding:3vh 3vw}.pgv-fond[hidden]{display:none}'
            . '.pgv-modal{width:min(1180px,94vw);height:92vh;display:flex;flex-direction:column;border-radius:16px;overflow:hidden;background:#fff;box-shadow:0 30px 80px rgba(10,24,30,.45)}'
            . '.pgv-tete{display:flex;justify-content:space-between;align-items:center;gap:12px;padding:0 18px;height:54px;flex:0 0 auto;color:#fff;background:linear-gradient(180deg,#93C6CD,#5FA2AD)}'
            . '.pgv-tete strong{font-size:16px;min-width:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;text-shadow:0 1px 2px rgba(15,58,65,.35)}.pgv-actions{display:flex;gap:8px;flex:0 0 auto}'
            . '.pgv-corps{flex:1 1 auto;min-height:0;display:flex;align-items:center;justify-content:center;background:#f4f6f7;overflow:auto}'
            . '.pgv-cadre{width:100%;height:100%;border:0;background:#fff}.pgv-img{max-width:100%;max-height:100%;object-fit:contain}'
            . '.pgv-texte{width:100%;height:100%;margin:0;padding:16px;overflow:auto;font-size:13px;background:#fff;white-space:pre-wrap;align-self:stretch}.pgv-msg{padding:24px;color:var(--muted);font-size:14px}'
            . '.pg-vue{grid-template-rows:auto minmax(0,1fr)!important}.pg-vue .visual-stage{min-height:0}.pg-corps{padding:4px 2px}'
            . '</style>';
    }

    /**
     * La liste des propriétaires en gestion (aucun n'est choisi).
     *
     * @param list<array{nom:string,url:string,pct:float,attendues:int,valides:int}> $proprietaires de `Remplissage::liste`
     */
    public static function choix(array $proprietaires, array $agences = [], int $agence = 0): string
    {
        $suffixe = $agence > 0 ? '&agence=' . $agence : '';
        $boutons = '';
        if (count($agences) > 1) {
            // L'AGENCE : celles que la façade laisse lire à la personne (`GedDepot::perimetres`). Le choix restreint la liste ; il se garde dans les liens.
            $boutons = '<div class="pg-agences" role="group" aria-label="Agence"><a class="' . ($agence === 0 ? 'on' : '') . '" href="/ged/pieces">Toutes mes agences</a>';
            foreach ($agences as $ag) {
                $boutons .= '<a class="' . ($agence === (int) $ag['id'] ? 'on' : '') . '" href="/ged/pieces?agence=' . (int) $ag['id'] . '">' . self::h((string) $ag['nom']) . '</a>';
            }
            $boutons .= '</div>';
        }
        if ($proprietaires === []) {
            return '<p class="notice">Aucun propriétaire en gestion dans votre périmètre.</p>';
        }
        $h = $boutons . '<p class="pg-legende">Choisissez un propriétaire : ses immeubles, ses biens et ses locataires en place s’affichent avec leurs pièces.</p>'
           . '<div class="pg-recherche"><input type="search" id="pgq" autocomplete="off" placeholder="Rechercher un propriétaire…" aria-label="Rechercher un propriétaire">'
           . '<span class="pg-ro" id="pgq-n">' . count($proprietaires) . ' propriétaires</span></div><div class="pg-liste" id="pgl">';
        foreach ($proprietaires as $p) {
            if (!preg_match('/compte=(\d+)/', $p['url'], $mm)) {
                continue;
            }
            $ag = (string) ($p['agence_nom'] ?? '');   // la page de dépôt réunit deux agences : chaque ligne dit la sienne
            $h .= '<a href="/ged/pieces?compte=' . (int) $mm[1] . $suffixe . '" data-n="' . self::h(self::norm($p['nom'] . ($ag !== '' ? ' ' . $ag : ''))) . '"><span>' . self::h($p['nom'])
                . ($ag !== '' ? ' <small class="dp-ag">' . self::h($ag) . '</small>' : '') . '</span><span>' . $p['valides'] . ' / ' . $p['attendues']
                . ' · ' . (int) round($p['pct']) . ' %</span></a>';
        }
        return $h . '</div>' . self::scriptRecherche();
    }

    /** Le filtre de la liste : à chaque frappe, seules les lignes dont le nom contient TOUS les mots tapés restent ; le compte se met à jour. */
    private static function scriptRecherche(): string
    {
        return '<script>(function(){var q=document.getElementById("pgq"),l=document.getElementById("pgl"),n=document.getElementById("pgq-n");if(!q||!l){return;}'
            . 'var a=[].slice.call(l.querySelectorAll("a"));'
            . 'function norm(s){return s.toLowerCase().normalize("NFD").replace(/[̀-ͯ]/g,"").replace(/[^a-z0-9]+/g," ").trim();}'
            . 'q.addEventListener("input",function(){var m=norm(q.value).split(" ").filter(Boolean),k=0;a.forEach(function(x){var t=x.getAttribute("data-n"),ok=m.every(function(w){return t.indexOf(w)>=0;});x.hidden=!ok;if(ok){k++;}});'
            . 'n.textContent=k+(k>1?" propriétaires":" propriétaire");l.scrollTop=0;});'
            . 'q.focus();})();</script>';
    }

    /** Un nom sans accent, en minuscules : de quoi chercher « EMERY » dans « Émery » (la même règle que le script de recherche de la liste). */
    private static function norm(string $s): string
    {
        $s = mb_strtolower($s, 'UTF-8');
        $s = strtr($s, ['à' => 'a', 'â' => 'a', 'ä' => 'a', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e', 'î' => 'i', 'ï' => 'i', 'ô' => 'o', 'ö' => 'o', 'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ç' => 'c']);

        return trim((string) preg_replace('/[^a-z0-9]+/', ' ', $s));
    }

    /** Le numéro des panneaux de la page : un identifiant unique par pièce. */
    private static int $n = 0;

    /** Les lignes des documents classés d'une pièce : nom, date, dépôt, « Voir », « Supprimer ». @param list<array<string,mixed>> $documents */
    private static function lignesDocuments(array $documents): string
    {
        $lignes = '';
        foreach ($documents as $d) {
            if (!empty($d['cache'])) {
                // un document RÉSERVÉ (mandat classé en « transaction », RIB, titre, taxe foncière) : il compte, mais il ne se nomme ni ne s'ouvre ici
                $lignes .= '<div class="pg-doc"><span class="pg-doc-nom">Document classé (accès réservé)</span><span class="pg-doc-date">'
                    . ($d['date'] !== null ? 'du ' . self::h(self::jour((string) $d['date'])) : 'sans date') . '</span></div>';
                continue;
            }
            if (self::$restreint !== null) {
                // LA PAGE DE DÉPÔT SEULE : « Voir » reste dans une fenêtre, jamais de suppression, « Signaler une erreur » à la place
                $id = (int) $d['id'];
                $lignes .= '<div class="pg-doc"><span class="pg-doc-nom">' . self::h((string) $d['nom']) . '</span><span class="pg-doc-date">'
                    . ($d['date'] !== null ? 'du ' . self::h(self::jour((string) $d['date'])) : 'sans date')
                    . ($d['depot'] !== '' ? ' · déposé le ' . self::h(self::jour((string) $d['depot'])) : '') . '</span>'
                    . '<a class="pg-voir" data-doc-id="' . $id . '" href="/depot/document/apercu?compte=' . self::$restreint['compte'] . '&amp;id=' . $id . '">Voir</a>'
                    . (self::$datee && !self::$fige ? '<button type="button" class="pg-voir dp-dater" data-doc="' . $id . '" data-date="' . self::h(substr((string) ($d['date'] ?? ''), 0, 10)) . '">'
                        . ($d['date'] !== null ? 'Corriger la date' : 'Ajouter la date') . '</button>' : '')
                    . (self::$fige ? '' : '<button type="button" class="pg-voir dp-deplacer" data-doc="' . $id . '">Mal classé : déplacer</button>')
                    . (in_array($id, self::$restreint['signales'], true) ? '<span class="dp-signale">Signalé</span>'
                        : '<button type="button" class="pg-voir dp-signaler" data-doc="' . $id . '">Signaler une erreur</button>') . '</div>';
                continue;
            }
            $lignes .= '<div class="pg-doc"><span class="pg-doc-nom">' . self::h((string) $d['nom']) . '</span><span class="pg-doc-date">'
                . ($d['date'] !== null ? 'du ' . self::h(self::jour((string) $d['date'])) : 'sans date')
                . ($d['depot'] !== '' ? ' · déposé le ' . self::h(self::jour((string) $d['depot'])) : '') . '</span>'
                . '<a class="pg-voir" data-doc-id="' . (int) $d['id'] . '" target="_blank" rel="noopener" href="/ged/doc/fichier?id=' . (int) $d['id'] . '">Voir</a>'
                . '<button type="button" class="pg-voir pg-sup" data-doc="' . (int) $d['id'] . '" title="Retirer ce document de la GED">Supprimer</button></div>';
        }

        return $lignes;
    }

    /** Pendant le rendu d'une pièce qui ne se déplace pas (compte rendu de gestion). */
    private static bool $fige = false;

    /** Pendant le rendu d'une pièce dont la date compte (page de dépôt : « Ajouter la date »). */
    private static bool $datee = false;

    /** Non null pendant le rendu de la page de dépôt seule. @var array{compte:int,signales:list<int>}|null */
    private static ?array $restreint = null;

    /** La colonne de gauche de la page de dépôt seule : les mêmes pièces, sans lien vers une autre page. @param array<string,mixed> $d @param list<int> $signales */
    public static function entitesRestreintes(array $d, array $signales): string
    {
        self::$restreint = ['compte' => (int) $d['compte']['id'], 'signales' => $signales];
        try {
            return self::entites($d);
        } finally {
            self::$restreint = null;
        }
    }

    /**
     * La même vue restreinte, EN TROIS NIVEAUX (Emmanuel, 25/11/2026) : le propriétaire, les locataires (une ligne par personne, ses pièces
     * personnelles une fois), puis les lots en gestion, une carte par immeuble ; chaque lot porte sa location.
     * @param array<string,mixed> $d composé par `Depot\Groupe` (`personnes`, `biens[].locations`, `immeuble_du_bien`)
     * @param list<array{document:int,nom:string,piece:string,de:int,occupation:int,lot:string}> $offres « ce document vaut aussi pour »
     */
    public static function entitesParBien(array $d, array $signales, array $offres = [], array $propositions = [], ?array $absences = null, bool $statuts = false): string
    {
        self::$aPlacer = $propositions;
        self::$absences = $absences;
        self::$statuts = $statuts;
        self::$restreint = ['compte' => (int) $d['compte']['id'], 'signales' => $signales];
        try {
            if (!empty($d['fin'])) {
                return self::finNotee($d['fin'], $d['courrier'] ?? null);   // fin de gestion : plus aucune pièce n'est demandée
            }
            $lien = $d['immeuble_du_bien'] ?? [];
            $reste = $d['biens'];
            $cartes = [];
            foreach ($d['immeubles'] as $i) {
                $id = (int) $i['ancres']['IMMEUBLE'];
                $siens = array_values(array_filter($reste, static fn (array $l): bool => (int) ($lien[(int) $l['ancres']['BIEN']] ?? 0) === $id));
                $reste = array_values(array_filter($reste, static fn (array $l): bool => (int) ($lien[(int) $l['ancres']['BIEN']] ?? 0) !== $id));
                $cartes[] = self::carteBien((string) $i['nom'], $siens, self::entite($i), $offres);
            }
            foreach ($reste as $l) {
                $cartes[] = self::carteBien((string) $l['nom'], [$l], '', $offres);
            }
            $personnes = '';
            foreach ($d['personnes'] as $p) {
                $personnes .= self::entite($p, self::preavisDuLocataire($d['biens'], (int) $p['ancres']['TIERS']) . self::actionsLocataire($d['biens'], $p));
            }
            $pct = (int) round($d['pct']);
            $np = count($d['personnes']);
            $nl = count($d['biens']);

            $page = '<p class="pg-legende"><b>' . $pct . ' %</b> des pièces comptées sont en place (' . $d['valides'] . ' sur ' . $d['attendues'] . '). '
                . 'Vert : en place · orange : à revoir (périmée ou incomplète) · rouge : manquante · bleu : proposée · pointillé : suivie, non comptée.</p>'
                . '<div class="pg-bar"><i style="width:' . $pct . '%"></i></div>'
                . '<h3 class="dp-titre-niveau">1 · Propriétaire</h3>' . self::entite($d['proprietaire'], self::finBouton((string) $d['proprietaire']['nom'], count($d['biens']), $d['courrier'] ?? null))
                . '<h3 class="dp-titre-niveau">2 · Locataires (' . $np . ')</h3>' . ($np === 0 ? '<p class="pg-note">Aucun locataire en place dans MBI.</p>' : $personnes)
                . '<h3 class="dp-titre-niveau">3 · Lots en gestion (' . $nl . ')</h3>' . ($cartes === [] ? '<p class="pg-note">Aucun lot en gestion.</p>' : implode('', $cartes));

            // une proposition dont la fiche n'est pas à l'écran reste visible, en bas : rien ne disparaît en silence
            return $page . self::cadrePropositions(array_column(self::$aPlacer, 'html'));
        } finally {
            self::$restreint = null;
            self::$aPlacer = [];
            self::$absences = null;
            self::$statuts = false;
        }
    }

    /** @param list<array<string,mixed>> $lots @param list<array<string,mixed>> $offres */
    private static function carteBien(string $nom, array $lots, string $immeuble, array $offres): string
    {
        $resume = [];
        $locataires = [];
        $contenu = '';
        foreach ($lots as $lot) {
            $noms = [];
            $locations = '';
            foreach ($lot['locations'] as $x) {
                $noms = array_merge($noms, array_values($x['tiers']));
                $aussi = '';
                foreach ($offres as $o) {
                    if ($o['de'] === (int) $x['ancres']['OCCUPATION']) {
                        $aussi .= '<div class="dp-aussi"><span>' . self::h($o['piece']) . ' : « ' . self::h($o['nom']) . ' »</span><button type="button" class="pg-voir dp-vaut" data-doc="' . (int) $o['document']
                            . '" data-occupation="' . (int) $o['occupation'] . '" data-nom="' . self::h($o['nom']) . '" data-lot="' . self::h($o['lot']) . '">Ce document vaut aussi pour : ' . self::h($o['lot']) . '</button>'
                            . '<span class="dp-pe" role="status" aria-live="polite"></span></div>';
                    }
                }
                // les deux cases ne sont que sur la page de dépôt (`entitesParBien`)
                $locations .= self::preavisLigne($x) . self::entite($x, $aussi);
            }
            // à droite du titre : le ou les locataires ; dessous : les lots. Avec plusieurs lots, chaque location redit son locataire.
            $locataires = array_merge($locataires, $noms);
            $resume[] = self::h((string) $lot['nom']);
            if (!empty($lot['sortie'])) {
                $locataires[] = \Mbi\Depot\Etats::SORTIES[$lot['sortie']['motif']];
            }
            $contenu .= self::entite($lot, self::questionVacant($lot) . self::vacantLigne($lot, $noms) . self::loyerLigne($lot) . self::retiresLigne($lot) . self::ajoutLot($lot) . $locations);
            if (!empty($lot['vacant'])) {
                $locataires[] = 'Lot vacant';
            }
        }

        $locataires = array_values(array_unique($locataires));
        $droite = $locataires === [] ? '<b class="dp-bien-vide">Aucun locataire en place dans MBI</b>' : '<b>' . self::h(implode(', ', $locataires)) . '</b>';

        // la carte se grise quand TOUS ses lots sont sortis
        $sorti = $lots !== [] && count(array_filter($lots, static fn (array $l): bool => !empty($l['sortie']))) === count($lots);

        return '<section class="dp-bien' . ($sorti ? ' sorti' : '') . '"><div class="dp-bien-tete"><div class="dp-bien-ligne"><strong>' . self::h($nom) . '</strong>' . $droite . '</div><span>' . implode('<br>', $resume) . '</span></div>'
            . '<div class="dp-bien-corps">' . $immeuble . $contenu . '</div></section>';
    }

    /** LA QUESTION MISE EN ÉVIDENCE : « ce lot est-il vacant ? », avec ses deux réponses. @param array<string,mixed> $lot */
    private static function questionVacant(array $lot): string
    {
        if (empty($lot['a_confirmer'])) {
            return '';
        }
        $bouton = static fn (string $reponse, string $classe, string $texte): string => '<button type="button" class="' . $classe . '" data-reponse="' . $reponse . '" data-compte="' . (int) self::$restreint['compte']
            . '" data-bien="' . (int) $lot['ancres']['BIEN'] . '">' . $texte . '</button>';

        return '<div class="dp-question" data-zone id="lot-' . (int) $lot['ancres']['BIEN'] . '"><strong>À confirmer : ce lot est-il vacant ?</strong><span>' . self::h((string) $lot['a_confirmer']) . '.</span>'
            . '<div class="dp-reponses">' . $bouton('1', 'dp-ok', 'Oui, il est vacant') . $bouton('occupe', 'pg-voir', 'Non, il est occupé') . $bouton('vendu', 'pg-voir dp-sortir', 'Bien vendu') . $bouton('perte', 'pg-voir dp-sortir', 'Perte de gestion') . '</div><span class="dp-pe" role="status" aria-live="polite"></span></div>';
    }

    /** La case « Lot vacant » : la cocher OUVRE la confirmation, en évidence ; rien ne s'enregistre avant « Confirmer ». @param array<string,mixed> $lot @param list<string> $noms */
    private static function vacantLigne(array $lot, array $noms): string
    {
        $oui = !empty($lot['vacant']);
        if (!empty($lot['sortie'])) {
            $s = $lot['sortie'];

            return '<div class="dp-etat-lot sorti" data-zone><span class="dp-badge-vacant">' . self::h(mb_strtoupper(\Mbi\Depot\Etats::SORTIES[$s['motif']])) . '</span><span class="dp-etat-note">Noté par ' . self::h((string) $s['par'])
                . ', le ' . self::jour((string) $s['le']) . '. La fin de gestion reste à enregistrer dans MBI.</span><button type="button" class="pg-voir" data-reponse="0" data-compte="' . (int) self::$restreint['compte']
                . '" data-bien="' . (int) $lot['ancres']['BIEN'] . '">Annuler cette réponse</button><span class="dp-pe" role="status" aria-live="polite"></span></div>';
        }
        if (!empty($lot['a_confirmer'])) {
            return '';   // la question ci-dessus tient lieu de case
        }
        $bien = (int) $lot['ancres']['BIEN'];
        $note = '';
        if ($oui) {
            $note = '<span class="dp-badge-vacant">LOT VACANT</span><span class="dp-etat-note">Confirmé par ' . self::h((string) $lot['vacant']['par']) . ', le ' . self::jour((string) $lot['vacant']['le']) . '</span>';
        } elseif (!empty($lot['occupe'])) {
            $note = '<span class="dp-etat-note">Noté occupé par ' . self::h((string) $lot['occupe']['par']) . ', le ' . self::jour((string) $lot['occupe']['le'])
                . ($noms === [] ? ' : le locataire reste à enregistrer dans MBI' : '') . '</span>';
        }
        $confirme = $oui ? '' : '<div class="dp-confirme" data-zone hidden><strong>Confirmez-vous que ce lot est vacant ?</strong><span>'
            . ($noms === [] ? '' : self::h(implode(', ', array_unique($noms))) . ' ne sera plus affiché sur ce lot et ses pièces ne seront plus demandées. ')
            . 'Seul le dernier loyer reste affiché. Les documents classés restent dans MBI.</span><div class="dp-reponses"><button type="button" class="dp-ok" data-reponse="1" data-compte="'
            . (int) self::$restreint['compte'] . '" data-bien="' . $bien . '">Confirmer : lot vacant</button><button type="button" class="pg-voir dp-annuler">Annuler</button></div><span class="dp-pe" role="status" aria-live="polite"></span></div>';

        return '<div class="dp-etat-lot' . ($oui ? ' vacant' : '') . '" data-vacant="' . ($oui ? '1' : '0') . '"><label><input type="checkbox" class="dp-vacant" data-bien="' . $bien . '"'
            . ($oui ? ' checked' : '') . '> Lot vacant</label>' . $note . '<span class="dp-pe" role="status" aria-live="polite"></span>' . $confirme . '</div>';
    }

    /** Le dernier loyer d'un lot sans locataire, ou l'évolution face au locataire précédent. @param array<string,mixed> $lot */
    private static function loyerLigne(array $lot): string
    {
        if (!empty($lot['dernier'])) {
            return '<div class="dp-loyer"><b>Dernier loyer appelé</b> : ' . self::h(\Mbi\Depot\Loyers::phrase($lot['dernier'])) . '</div>';
        }
        $e = $lot['evolution'] ?? null;
        if ($e === null) {
            return '';
        }

        return '<div class="dp-loyer"><b>Loyer du locataire précédent</b> : ' . self::h(\Mbi\Depot\Loyers::phrase($e['avant'])) . '<br><b>Loyer actuel</b> : ' . self::h(\Mbi\Depot\Loyers::phrase($e['apres']))
            . ' <span class="dp-ecart">' . self::h(\Mbi\Depot\Loyers::ecart((float) $e['avant']['loyer'], (float) $e['apres']['loyer'])) . '</span></div>';
    }

    /**
     * « Fin de gestion » sur le propriétaire : le bouton OUVRE UNE FENÊTRE qui explique, demande la cause et le courrier de résiliation. Rien ne s'enregistre avant « Confirmer ».
     *
     * @param array<string,mixed>|null $courrier un courrier déjà classé (fin annulée puis redéclarée) : il n'est pas redemandé
     */
    private static function finBouton(string $nom, int $lots, ?array $courrier): string
    {
        $choix = '<option value="">Choisir la cause…</option>';
        foreach (\Mbi\Depot\Etats::CAUSES_DE_FIN as $code => $libelle) {
            $choix .= '<option value="' . $code . '">' . self::h($libelle) . '</option>';
        }
        $piece = $courrier === null ? '' : '<span class="dp-joint">✓ Courrier déjà chargé : ' . self::h((string) $courrier['nom']) . '</span>';
        $sans = $courrier !== null ? '' : '<label class="dp-fin-sans"><input type="checkbox" class="dp-fin-sans-courrier"> Je n’ai pas encore le courrier</label>';

        return '<div class="dp-fin"><button type="button" class="pg-voir dp-fin-ouvrir" data-ouvre="dp-fin-fenetre">Fin de gestion</button></div>'
            . '<div class="pgv-fond" id="dp-fin-fenetre" hidden><div class="pgv-modal pgt-modal" role="dialog" aria-modal="true" aria-label="Fin de gestion">'
            . '<div class="pgv-tete"><strong>Fin de gestion · ' . self::h($nom) . '</strong><button type="button" class="pg-voir" data-ferme>Fermer</button></div>'
            . '<div class="pgt-corps dp-fin-form" data-zone data-compte="' . (int) self::$restreint['compte'] . '" data-courrier="' . ($courrier === null ? '0' : '1') . '">'
            . '<div class="dp-fin-effets"><b>Ce qui se passe en confirmant</b><ul>'
            . '<li>' . self::h($nom) . ' quitte les propriétaires actifs et passe dans « Gestions perdues ».</li>'
            . '<li>' . ($lots > 1 ? 'Ses ' . $lots . ' lots ne sont plus à confirmer' : 'Son lot n’est plus à confirmer') . ' et plus aucune pièce n’est demandée.</li>'
            . '<li>Rien n’est clos dans MBI : la fin de gestion reste à y enregistrer.</li>'
            . '<li>La réponse peut être annulée. Le courrier chargé reste classé dans MBI.</li></ul></div>'
            . '<label class="dp-fin-champ">Cause<select class="dp-fin-cause">' . $choix . '</select></label>'
            . '<div class="dp-fin-quand"><label class="dp-fin-champ">Date de fin de gestion<input type="date" class="dp-fin-date"></label>'
            . '<label class="dp-fin-champ">ou, à défaut, le trimestre<select class="dp-fin-trimestre">' . self::choixTrimestres() . '</select></label></div>'
            . '<label class="dp-fin-champ">Explication<textarea class="dp-fin-precision" maxlength="1000" rows="3"></textarea></label>'
            . '<div class="dp-fin-champ">Courrier de résiliation' . $piece
            . '<label class="dp-fin-zone" tabindex="0"><span class="dp-fin-nom">📎 ' . ($courrier === null ? 'Charger le courrier de résiliation' : 'Charger un autre courrier') . '</span><input type="file" class="dp-fin-fic" hidden></label>' . $sans . '</div>'
            . '<div class="dp-reponses"><button type="button" class="dp-ok dp-fin-ok">Confirmer la fin de gestion</button><button type="button" class="pg-voir" data-ferme>Annuler</button></div>'
            . '<span class="dp-pe" role="status" aria-live="polite"></span></div></div></div>';
    }

    private static function choixTrimestres(): string
    {
        $h = '<option value="">—</option>';
        foreach (\Mbi\Depot\Etats::trimestres() as $code => $nom) {
            $h .= '<option value="' . $code . '">' . self::h($nom) . '</option>';
        }

        return $h;
    }

    /** @param array<string,mixed> $fin @param array<string,mixed>|null $courrier */
    private static function finNotee(array $fin, ?array $courrier): string
    {
        $compte = (int) self::$restreint['compte'];
        $piece = $courrier === null
            ? '<div class="dp-fin-manque"><b class="dp-echu">Courrier de résiliation manquant</b><label class="dp-fin-zone" tabindex="0"><span class="dp-fin-nom">📎 Charger le courrier de résiliation</span>'
                . '<input type="file" class="dp-fin-courrier-fic" data-compte="' . $compte . '" hidden></label></div>'
            : '<div class="dp-fin-manque"><span class="dp-joint">✓ Courrier de résiliation : ' . self::h((string) $courrier['nom']) . '</span><a class="pg-voir" data-doc-id="' . (int) $courrier['document']
                . '" href="/depot/document/apercu?compte=' . $compte . '&amp;id=' . (int) $courrier['document'] . '">Voir</a></div>';

        return '<div class="dp-etat-lot sorti" data-zone><span class="dp-badge-vacant">FIN DE GESTION</span><b>' . self::h(\Mbi\Depot\Etats::phraseDeFin($fin)) . '</b>'
            . '<span class="dp-etat-note">Noté par ' . self::h((string) $fin['par']) . ', le ' . self::jour((string) $fin['le']) . '. La fin de gestion reste à enregistrer dans MBI.</span>' . $piece
            . '<button type="button" class="pg-voir dp-fin-rouvrir" data-compte="' . $compte . '">Annuler cette réponse</button><span class="dp-pe" role="status" aria-live="polite"></span></div>';
    }

    /** La même case SUR LE LOCATAIRE (30/11) : une par location de cette personne, le lot redit s'il y en a plusieurs. @param list<array<string,mixed>> $lots */
    private static function preavisDuLocataire(array $lots, int $tiers): string
    {
        $siennes = [];
        foreach ($lots as $lot) {
            foreach ($lot['locations'] ?? [] as $x) {
                if (isset($x['tiers'][$tiers])) {
                    $siennes[] = $x;
                }
            }
        }
        $h = '';
        foreach ($siennes as $x) {
            $h .= self::preavisLigne($x, count($siennes) > 1 ? (string) $x['lot'] : '', 'sur son lot, plus bas');
        }

        return $h;
    }

    /**
     * LES ACTIONS SUR UN LOCATAIRE (équipe, 07/12/2026) : « Supprimer ce locataire » (il n'est plus locataire de ce lot), « Ajouter un colocataire au bail », « Ajouter un locataire ».
     * ⚠️ DES NOTES DE LA PAGE : aucun bail clos dans MBI. Une ligne par lot du locataire (le lot redit s'il y en a plusieurs).
     *
     * @param list<array<string,mixed>> $lots @param array<string,mixed> $p la personne
     */
    private static function actionsLocataire(array $lots, array $p): string
    {
        if (!empty($p['ajout'])) {
            return '<div class="dp-loc" data-ajout="' . (int) $p['ancres']['AJOUT'] . '"><button type="button" class="pg-voir dp-loc-retirer">Supprimer ce locataire</button>'
                . '<span class="dp-pe" role="status" aria-live="polite"></span></div>';
        }
        $tiers = (int) $p['ancres']['TIERS'];
        $siennes = [];
        foreach ($lots as $lot) {
            foreach ($lot['locations'] ?? [] as $x) {
                if (isset($x['tiers'][$tiers])) {
                    $siennes[] = [$lot, $x];
                }
            }
        }
        $h = '';
        foreach ($siennes as [$lot, $x]) {
            $h .= '<div class="dp-loc" data-occupation="' . (int) $x['ancres']['OCCUPATION'] . '" data-tiers="' . $tiers . '" data-bien="' . (int) $lot['ancres']['BIEN'] . '">'
                . (count($siennes) > 1 ? '<span class="dp-loc-lot">' . self::h((string) $lot['nom']) . ' :</span>' : '')
                . '<button type="button" class="pg-voir dp-loc-retirer">Supprimer ce locataire</button>'
                . '<button type="button" class="pg-voir dp-loc-ajout" data-type="colocataire">Ajouter un colocataire au bail</button>'
                . '<button type="button" class="pg-voir dp-loc-ajout" data-type="nouveau">Ajouter un locataire</button>'
                . self::formulaireAjout() . '<span class="dp-pe" role="status" aria-live="polite"></span></div>';
        }

        return $h;
    }

    private static function formulaireAjout(): string
    {
        return '<span class="dp-loc-form" hidden><input type="text" class="dp-loc-nom" maxlength="80" placeholder="Nom et prénom du locataire" aria-label="Nom du locataire">'
            . '<button type="button" class="dp-ok dp-loc-ok">Ajouter</button><button type="button" class="pg-voir dp-loc-x">Annuler</button></span>';
    }

    /** Sur le LOT, quand personne n'y est plus : les locataires retirés (avec « Annuler »). @param array<string,mixed> $lot */
    private static function retiresLigne(array $lot): string
    {
        $h = '';
        foreach ($lot['retires'] ?? [] as $r) {
            $h .= '<div class="dp-etat-lot dp-retire" data-zone data-cle="' . (int) $r['occupation'] . ':' . (int) $r['tiers'] . '"><span class="dp-etat-note"><b>' . self::h((string) $r['nom'])
                . '</b> n’est plus locataire de ce lot (noté par ' . self::h((string) $r['par']) . ', le ' . self::jour((string) $r['le']) . '). Aucun bail n’est clos dans MBI.</span>'
                . '<button type="button" class="pg-voir dp-loc-annuler">Annuler</button><span class="dp-pe" role="status" aria-live="polite"></span></div>';
        }

        return $h;
    }

    /** Sur le LOT sans locataire (ni confirmé vacant, ni sorti) : « Ajouter un locataire ». @param array<string,mixed> $lot */
    private static function ajoutLot(array $lot): string
    {
        if (!empty($lot['vacant']) || !empty($lot['sortie']) || !empty($lot['locations']) || !empty($lot['ajoutes'])) {
            return '';
        }

        return '<div class="dp-loc" data-bien="' . (int) $lot['ancres']['BIEN'] . '"><button type="button" class="pg-voir dp-loc-ajout" data-type="nouveau">Ajouter un locataire</button>'
            . self::formulaireAjout() . '<span class="dp-pe" role="status" aria-live="polite"></span></div>';
    }

    /** La case « En cours de préavis », sa date de départ et, à côté, le CHARGEMENT de la copie du préavis. @param array<string,mixed> $x */
    private static function preavisLigne(array $x, string $lot = '', string $ou = 'ci-dessous'): string
    {
        $p = $x['preavis'] ?? null;
        $champs = '';
        if ($p !== null) {
            $joints = 0;
            foreach ($x['pieces'] as $q) {
                $joints += $q['cle'] === 'preavis' ? count($q['documents']) : 0;
            }
            $champs = '<label>Départ le <input type="date" class="dp-preavis-fin" value="' . self::h((string) $p['fin']) . '"></label>'
                . '<button type="button" class="pg-voir dp-preavis-date">Enregistrer la date</button>'
                . '<label class="dp-joindre" tabindex="0">📎 Charger la copie du préavis<input type="file" class="dp-preavis-fic" hidden></label>'
                . ($joints > 0 ? '<span class="dp-joint">✓ ' . $joints . ' document' . ($joints > 1 ? 's' : '') . ' joint' . ($joints > 1 ? 's' : '') . ' (voir « Préavis de départ » ' . $ou . ')</span>' : '<span class="dp-etat-note">Aucune copie jointe</span>')
                . (!empty($p['echu']) ? '<b class="dp-echu">Date de départ passée</b>' : '');
        }

        return '<div class="dp-etat-lot' . ($p !== null ? ' actif' : '') . '" data-occupation="' . (int) $x['ancres']['OCCUPATION'] . '"><label><input type="checkbox" class="dp-preavis"'
            . ($p !== null ? ' checked' : '') . '> En cours de préavis' . ($lot !== '' ? ' · ' . self::h($lot) : '') . '</label>' . $champs . '<span class="dp-pe" role="status" aria-live="polite"></span></div>';
    }

    /** Le bouton « Diagnostics » : chaque type de diagnostic avec son état, puis ses documents. @param list<array<string,mixed>> $sous */
    /** @param list<array<string,mixed>> $sous @param array<string,mixed> $b */
    private static function sousPieces(array $sous, array $b = []): string
    {
        $h = '<div class="pg-sous-liste">';
        foreach ($sous as $q) {
            $ic = ['valides' => '✓', 'a_revoir' => '◷', 'manquantes' => '＋'][$q['etat']] ?? '';
            self::$datee = !empty($q['datee']);   // le bouton « Diagnostics » n'est pas daté : chaque type (DPE, ERP) l'est ou non
            $h .= '<div class="pg-sous ' . self::h((string) $q['etat']) . ($q['compte'] ? '' : ' suivie') . '"><span>' . $ic . ' ' . self::h((string) $q['libelle']) . '</span>'
                . '<span class="pg-n">' . count($q['documents']) . ' document' . (count($q['documents']) > 1 ? 's' : '') . ($q['compte'] ? '' : ' · selon l’installation') . '</span></div>'
                . self::lignesDocuments($q['documents']) . ($b === [] ? '' : self::statutZone($q, $b));
        }

        self::$datee = false;

        return $h . '</div>';
    }

    /**
     * LES DIAGNOSTICS EN UN SEUL BOUTON (un LOGEMENT, pas une annexe) : les pièces de diagnostic du lot se regroupent en UNE pièce « Diagnostics ». Son état : en place si tous les types
     * COMPTÉS le sont, à revoir si une partie seulement, manquante si aucun. Ses documents sont ceux de tous les types, ses `sous` gardent chaque type avec son état.
     *
     * @param list<array<string,mixed>> $pieces
     * @return list<array<string,mixed>>
     */
    private static function regrouperDiagnostics(array $pieces): array
    {
        $sous = [];
        $reste = [];
        $place = null;
        foreach ($pieces as $p) {
            if (in_array($p['cle'], \Mbi\Ged\PiecesGestion::DIAG_CLES, true)) {
                $place ??= count($reste);
                $sous[] = $p;
            } else {
                $reste[] = $p;
            }
        }
        if ($sous === []) {
            return $pieces;
        }
        $comptes = array_values(array_filter($sous, static fn (array $q): bool => $q['compte']));
        $bons = count(array_filter($comptes, static fn (array $q): bool => $q['etat'] === 'valides'));
        $documents = [];
        foreach ($sous as $q) {
            foreach ($q['documents'] as $d) {
                $documents[] = $d;
            }
        }
        $etat = $comptes === [] ? ($documents === [] ? 'manquantes' : 'valides') : ($bons === count($comptes) ? 'valides' : ($bons > 0 || count(array_filter($comptes, static fn (array $q): bool => $q['etat'] === 'a_revoir')) > 0 ? 'a_revoir' : 'manquantes'));
        $groupe = ['cle' => 'diagnostics', 'libelle' => 'Diagnostics', 'compte' => true, 'etat' => $etat, 'cause' => null, 'multiple' => false, 'datee' => false,
                   'documents' => $documents, 'sous' => $sous, 'badge' => $bons . '/' . count($comptes)];
        array_splice($reste, $place ?? 0, 0, [$groupe]);

        return $reste;
    }

    /**
     * Un bouton de pièce et son panneau (fermé) : un clic sur le bouton l'ouvre (`pieces_gestion.js`). « Voir » ouvre le fichier classé dans un onglet
     * (`/ged/doc/fichier`, le même que la GED de l'assemblée).
     *
     * @param array<string,mixed> $p une pièce de `Remplissage::pieces`, ses documents nommés par `PiecesGestion`
     * @param array<string,mixed> $b le bloc (entité) qui la porte
     * @return array{0:string,1:string} [le bouton, son panneau]
     */
    private static function bouton(array $p, array $b): array
    {
        $n = count($p['documents']);
        $ic = ['valides' => '✓', 'a_revoir' => '◷', 'manquantes' => '＋'][$p['etat']] ?? '';
        $cls = 'pg-p ' . self::h((string) $p['etat']) . ($p['compte'] ? '' : ' suivie') . ((self::absenceDe($p, $b)[1] ?? null) !== null ? ' absente' : '');
        $titre = $p['cause'] !== null ? ' title="' . self::h((string) $p['cause']) . '"' : '';
        $texte = $ic . ' ' . self::h((string) $p['libelle']) . (isset($p['badge']) ? ' <span class="pg-n">(' . self::h((string) $p['badge']) . ')</span>' : ($p['multiple'] && $n > 0 ? ' <span class="pg-n">(' . $n . ')</span>' : ''));
        $texte .= self::perimee($p) . self::etiquetteStatut($p);
        $id = 'pgp' . (++self::$n);
        self::$fige = in_array((string) $p['cle'], \Mbi\Depot\Deplacement::FIXES, true);
        self::$datee = !empty($p['datee']);
        $lignes = isset($p['sous']) ? self::sousPieces($p['sous'], $b) : self::lignesDocuments($p['documents']);
        self::$fige = false;
        self::$datee = false;
        $note = $p['etat'] === 'a_revoir'
            ? '<p class="pg-note">À revoir : ' . ($n < 2 && !empty($p['multiple']) ? 'il en manque.' : 'la pièce en place est périmée ou sans date. La plus récente est en tête.') . '</p>'
            : ($n === 0 ? '<p class="pg-note">Aucun document classé pour cette pièce.</p>' : '');
        $panneau = '<div class="pg-pan" id="' . $id . '" hidden><div class="pg-pan-t">' . self::h((string) $p['libelle']) . '</div>' . $note . $lignes
                 . self::depot($p, $b) . self::absence($p, $b) . (isset($p['sous']) ? '' : self::statutZone($p, $b)) . '</div>';
        return ['<button type="button" class="' . $cls . '"' . $titre . ' data-pg="' . $id . '" aria-expanded="false" aria-controls="' . $id . '">' . $texte . '</button>', $panneau];
    }

    /** « périmée » : la pièce est en place, chaque document porte une date, et c'est la date qui la rend « à revoir ». @param array<string,mixed> $p */
    private static function perimee(array $p): string
    {
        if ($p['etat'] !== 'a_revoir' || empty($p['datee']) || !empty($p['multiple']) || !empty($p['sous']) || ($p['documents'] ?? []) === []) {
            return '';
        }
        foreach ($p['documents'] as $d) {
            if (empty($d['date'])) {
                return '';
            }
        }

        return ' <span class="pg-n">· périmée</span>';
    }

    /**
     * La zone de DÉPÔT d'une pièce : le type (un choix s'il y en a plusieurs), la date si la pièce se périme, le fichier. Le serveur redit tout
     * (`PiecesGestion::deposer`) : ce que cette zone envoie n'est qu'un identifiant d'objet, une clé de pièce, un type et une date.
     *
     * @param array<string,mixed> $p
     * @param array<string,mixed> $b
     */
    private static function depot(array $p, array $b): string
    {
        $spec = \Mbi\Ged\PiecesGestion::depot((string) $b['famille'], (string) $p['cle']);
        $idObjet = $spec === null ? 0 : (int) ($b['ancres'][$spec[0]] ?? 0);
        if ($spec === null || $idObjet <= 0) {
            return '<p class="pg-note">Dépôt indisponible pour cette pièce.</p>';
        }
        $types = $spec[1];
        $diag = '';
        if ($p['cle'] === 'diagnostics') {
            // le type se LIT AU NOM du fichier (`data-diag` : les mots de chaque type) ; la liste permet de l'imposer ; un nom qui ne dit rien ouvre le choix du type avant le dépôt
            $mots = [];
            foreach (\Mbi\Ged\PiecesGestion::DIAGNOSTICS as $code => [$lib, $m]) {
                $mots[] = ['type' => $code, 'mots' => $m];
            }
            $diag = ' data-diag="' . self::h((string) json_encode($mots, JSON_UNESCAPED_UNICODE)) . '" data-types="' . self::h((string) json_encode($types, JSON_UNESCAPED_UNICODE)) . '"';
            $choix = '<label class="pg-champ">Type <select class="pg-type"><option value="">Reconnaître par le nom du fichier</option>';
            foreach ($types as $code => $lib) {
                $choix .= '<option value="' . self::h($code) . '">' . self::h($lib) . '</option>';
            }
            $choix .= '</select></label><input type="date" class="pg-date" hidden>';
        } elseif (count($types) > 1) {
            $choix = '<label class="pg-champ">Type <select class="pg-type">';
            foreach ($types as $code => $lib) {
                $choix .= '<option value="' . self::h($code) . '">' . self::h($lib) . '</option>';
            }
            $choix .= '</select></label>';
        } else {
            $choix = '<input type="hidden" class="pg-type" value="' . self::h((string) array_key_first($types)) . '">';
        }
        $date = !empty($p['datee'])
            ? '<label class="pg-champ">Date du document <input type="date" class="pg-date" max="' . date('Y-m-d') . '"></label>' : '';
        return '<div class="pg-dep" data-famille="' . self::h((string) $b['famille']) . '" data-cle="' . self::h((string) $p['cle']) . '" data-id="' . $idObjet . '"' . $diag
            . ' data-immediat="' . (count($types) === 1 && $date === '' ? '1' : '0') . '">'
            . '<div class="pg-dz" tabindex="0">Glissez le fichier ici, ou <label class="pg-choisir">choisissez-le<input type="file" class="pg-fic" multiple hidden></label>'
            . '<span class="pg-fic-nom"></span></div>'
            . '<div class="pg-champs">' . $choix . $date . '<button type="button" class="pg-go">Déposer</button></div>'
            . '<div class="pg-res" role="status" aria-live="polite"></div></div>';
    }

    private static function jour(string $iso): string
    {
        return preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $iso, $m) ? $m[3] . '-' . $m[2] . '-' . $m[1] : $iso;
    }

    /** @var list<array{famille:string,cle:string,id:int,html:string}> les propositions qui attendent leur fiche */
    private static array $aPlacer = [];

    /** @var array<string,array{par:string,le:string}>|null « Pas dans le OneDrive » : null hors de la page de dépôt (le geste n'existe pas ailleurs) */
    private static ?array $absences = null;

    /** Vrai pendant le rendu de la page de dépôt : les statuts de pièce (« pas en notre possession », « pas à jour », « pas nécessaire ») et les gestes sur les locataires n'existent que là. */
    private static bool $statuts = false;

    /**
     * LE STATUT D'UNE PIÈCE, à poser ou à annuler (retour de l'équipe, 07/12/2026). Pas de bouton sur une pièce en place, ni sur une pièce que le pourcentage ne compte pas.
     * @param array<string,mixed> $p @param array<string,mixed> $b
     */
    private static function statutZone(array $p, array $b): string
    {
        if (!self::$statuts) {
            return '';
        }
        $spec = \Mbi\Ged\PiecesGestion::depot((string) $b['famille'], (string) $p['cle']);
        $id = $spec === null ? 0 : (int) ($b['ancres'][$spec[0]] ?? 0);
        if ($id <= 0) {
            return '';
        }
        $attrs = ' data-famille="' . self::h((string) $b['famille']) . '" data-cle="' . self::h((string) $p['cle']) . '" data-id="' . $id . '"';
        $s = $p['statut'] ?? null;
        if ($s !== null) {
            $effectue = in_array($s['statut'], \Mbi\Depot\Statuts::EFFECTUES, true);

            return '<div class="dp-st"' . $attrs . '><span><b>' . self::h(\Mbi\Depot\Statuts::LIBELLES[$s['statut']] ?? '') . '</b> : noté par ' . self::h((string) $s['par']) . ', le ' . self::h(date('d/m/Y', (int) strtotime((string) $s['le'])))
                . '. ' . ($effectue ? 'Compte comme effectué ; la pièce reste à peaufiner.' : 'Ne pèse plus dans le pourcentage.')
                . '</span><button type="button" class="pg-voir dp-st-non">Annuler</button><span class="dp-st-e" role="status" aria-live="polite"></span></div>';
        }
        if (empty($p['compte']) || $p['etat'] === 'valides') {
            return '';
        }
        $boutons = '';
        foreach (\Mbi\Depot\Statuts::LIBELLES as $code => $libelle) {
            $boutons .= '<button type="button" class="pg-voir dp-st-go" data-statut="' . $code . '">' . self::h($libelle) . '</button>';
        }

        return '<div class="dp-st"' . $attrs . '><span>Pas de document à déposer ?</span>' . $boutons . '<span class="dp-st-e" role="status" aria-live="polite"></span></div>';
    }

    /** « · pas à jour » à côté du nom d'une pièce qui porte un statut. @param array<string,mixed> $p */
    private static function etiquetteStatut(array $p): string
    {
        return empty($p['statut']) ? '' : ' <span class="pg-n">· ' . self::h(mb_strtolower(\Mbi\Depot\Statuts::LIBELLES[$p['statut']['statut']] ?? '')) . '</span>';
    }

    /** @param array<string,mixed> $p @param array<string,mixed> $b @return array{0:int,1:?array{par:string,le:string}}|null [l'objet, la marque] */
    private static function absenceDe(array $p, array $b): ?array
    {
        if (self::$absences === null || $p['etat'] === 'valides' || empty($p['compte'])) {
            return null;
        }
        $spec = \Mbi\Ged\PiecesGestion::depot((string) $b['famille'], (string) $p['cle']);
        $id = $spec === null ? 0 : (int) ($b['ancres'][$spec[0]] ?? 0);

        return $id <= 0 ? null : [$id, self::$absences[\Mbi\Depot\Absences::cle((string) $b['famille'], $id, (string) $p['cle'])] ?? null];
    }

    /** @param array<string,mixed> $p @param array<string,mixed> $b */
    private static function absence(array $p, array $b): string
    {
        $a = self::absenceDe($p, $b);
        if ($a === null) {
            return '';
        }
        $attrs = ' data-famille="' . self::h((string) $b['famille']) . '" data-cle="' . self::h((string) $p['cle']) . '" data-id="' . $a[0] . '"';
        if ($a[1] === null) {
            return '<div class="dp-abs"' . $attrs . '><button type="button" class="pg-voir dp-abs-go">Pas dans le OneDrive</button><span class="dp-abs-e" role="status" aria-live="polite"></span></div>';
        }

        return '<div class="dp-abs"' . $attrs . '><span>Pas dans le OneDrive : noté par ' . self::h((string) $a[1]['par']) . ', le ' . self::h(date('d/m/Y à H:i', (int) strtotime((string) $a[1]['le'])))
            . '. La pièce reste manquante ; l’analyse ne la cherche plus.</span><button type="button" class="pg-voir dp-abs-non">Annuler</button><span class="dp-abs-e" role="status" aria-live="polite"></span></div>';
    }

    /** @param list<string> $cartes */
    private static function cadrePropositions(array $cartes): string
    {
        $n = count(array_filter($cartes, static fn (string $c): bool => !str_contains($c, 'dp-pl dp-ec')));   // les documents trouvés mais écartés ne sont pas des propositions

        return $cartes === [] ? '' : '<div class="dp-prop"><strong>' . ($n > 0 ? $n . ' proposition' . ($n > 1 ? 's' : '') . ' à valider' : 'Trouvé dans le OneDrive, non proposé') . '</strong>' . implode('', $cartes) . '</div>';
    }

    /** Celles de CETTE fiche : même famille, même objet, et la pièce y est demandée. Chacune ne se pose qu'une fois. @param array<string,mixed> $b */
    private static function propositionsDeLaFiche(array $b): string
    {
        $miennes = [];
        $cles = array_column($b['pieces'], 'cle');
        foreach (self::$aPlacer as $i => $x) {
            $spec = $x['famille'] === ($b['famille'] ?? '') && in_array($x['cle'], $cles, true) ? \Mbi\Ged\PiecesGestion::depot($x['famille'], $x['cle']) : null;
            if ($spec !== null && (int) ($b['ancres'][$spec[0]] ?? 0) === $x['id']) {
                $miennes[] = $x['html'];
                unset(self::$aPlacer[$i]);
            }
        }

        return self::cadrePropositions($miennes);
    }

    /** @param array<string,mixed> $b un bloc de `PiecesGestion` */
    private static function entite(array $b, string $contenu = ''): string
    {
        $pct = $b['attendues'] > 0 ? (int) round(100 * $b['valides'] / $b['attendues']) : 0;
        $boutons = '';
        $panneaux = '';
        $pieces = $b['famille'] === 'lot' && !empty($b['local']) ? self::regrouperDiagnostics($b['pieces']) : $b['pieces'];
        foreach ($pieces as $p) {
            [$bt, $pn] = self::bouton($p, $b);
            $boutons .= $bt;
            $panneaux .= $pn;
        }
        $nom = self::$restreint !== null ? '<b>' . self::h((string) $b['nom']) . '</b>' : '<a href="' . self::h((string) $b['url']) . '">' . self::h((string) $b['nom']) . '</a>';
        return '<div class="pg-ent"><div class="pg-et"><span>' . $nom . ' <small>'
            . self::h((string) $b['sous_titre']) . '</small></span><span>' . $b['valides'] . ' / ' . $b['attendues'] . ' · ' . $pct . ' %</span></div>'
            . '<div class="pg-pb">' . $boutons . '</div>' . self::propositionsDeLaFiche($b) . $panneaux . $contenu . '</div>';
    }

    /** La colonne de gauche : la légende, la barre, puis les entités. @param array<string,mixed> $d le résultat de `PiecesGestion::pour` */
    public static function entites(array $d): string
    {
        $biens = '';
        foreach ($d['biens'] as $lot) {
            $locs = '';
            foreach ($lot['locataires'] as $l) {
                $locs .= self::entite($l);
            }
            $biens .= self::entite($lot, $locs);
        }
        $imms = '';
        foreach ($d['immeubles'] as $i) {
            $imms .= self::entite($i);
        }
        $pct = (int) round($d['pct']);
        return '<p class="pg-legende"><b>' . $pct . ' %</b> des pièces comptées sont en place (' . $d['valides'] . ' sur ' . $d['attendues'] . '). '
            . 'Vert : en place · orange : à revoir (périmée ou incomplète) · rouge : manquante · bleu : proposée · pointillé : suivie, non comptée.</p>'
            . '<div class="pg-bar"><i style="width:' . $pct . '%"></i></div>'
            . self::entite($d['proprietaire']) . $imms . $biens;
    }

    /** Les attributs de `<main>` : le jeton, l'agence de la topbar et le compte — lus par `pieces_gestion.js`. @param array<string,mixed> $d */
    public static function racine(array $d): string
    {
        return 'id="pg" data-csrf="' . self::h(\Mbi\Ui\Jeton::poser()) . '" data-agence="' . (int) ($_GET['agence'] ?? 0) . '" data-compte="' . (int) $d['compte']['id'] . '"';
    }

    /** La colonne de droite : le OneDrive de la gestion (rempli par `pieces_gestion.js`). @param array<string,mixed> $d */
    public static function drive(array $d): string
    {
        return '<div id="pgd" data-url="/ged/pieces/drive" data-compte="' . (int) $d['compte']['id'] . '">'
            . '<div class="pg-auto"><button type="button" id="pgd-auto" class="pg-voir">Chercher les pièces dans le OneDrive</button> <span class="pg-ro">propose, n’enregistre rien</span></div>'
            . '<div id="pgd-auto-res"></div><div class="pg-fils" id="pgd-chemin"></div>'
            . '<div id="pgd-liste"><p class="pg-note">Chargement…</p></div>'
            . '<p class="pg-note">Cliquez des fichiers pour les sélectionner (Maj : une plage), puis glissez-les ensemble sur un bouton de pièce : chacun est copié en GED avec son nom, les originaux restent dans OneDrive.</p></div>';
    }
}
