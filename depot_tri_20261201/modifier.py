# Applique la correction du repérage (01/12) sur les copies du code en ligne. Chaque remplacement doit trouver son texte UNE fois.
import io, shutil
BS = chr(92)
def remplacer(f, ancien, nouveau):
    s = io.open('nouveau/' + f, encoding='utf-8', newline='').read()
    assert s.count(ancien) == 1, (f, ancien[:60], s.count(ancien))
    io.open('nouveau/' + f, 'w', encoding='utf-8', newline='').write(s.replace(ancien, nouveau))
for f in ['src/Depot/Analyses.php', 'src/Depot/Controleur.php', 'src/Depot/Page.php', 'src/Ui/PiecesGestionVue.php', 'src/Depot/Candidats.php', 'src/Depot/Confirmation.php', 'src/Depot/Analyseur.php', 'src/Depot/Ocr.php', 'src/Ged/PiecesAuto.php']:
    shutil.copyfile('original/' + f, 'nouveau/' + f)

# 1. « EDLE » est un état des lieux d'entrée ; une sortie n'est jamais proposée comme entrée
f = 'src/Ged/PiecesAuto.php'
remplacer(f, r"['/etat des lieux|\bedl\b/', 'locataire'", r"['/etat des lieux|\bedl\b|\bedle\b/', 'locataire'")
remplacer(f, "        foreach (self::REGLES as [$re, $famille, $cle, $type]) {\n",
 "        // un état des lieux de SORTIE n'est pas l'état des lieux d'ENTRÉE (« EDLS », « EDL-S ») ; s'il annonce aussi une entrée, la lecture départage\n"
 r"        if (preg_match('/\bedls\b|\bedl s\b|(?:\bedl|etat des lieux)(?: de)? sortie\b/', $n) === 1 && preg_match('/entree|\bedle\b|\bedl e\b/', $n) !== 1) {" "\n"
 "            return null;\n        }\n"
 "        foreach (self::REGLES as [$re, $famille, $cle, $type]) {\n")

# 2. les candidats : le DOSSIER du fichier compte désormais
f = 'src/Depot/Candidats.php'
remplacer(f, "    /**\n     * @param array<string,mixed> $d la fiche\n",
r"""    /** Un dossier d'ANCIENS locataires : rien de ce qu'il contient n'est proposé à un locataire en place. */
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
""")
remplacer(f, "    public static function pour(array $d, string $nomFichier): ?array\n    {\n",
"""    public static function pour(array $d, string $nomFichier, string $chemin = ''): ?array
    {
        $photo = self::photo($d, $nomFichier, $chemin);
        if ($photo !== null) {
            return $photo;
        }
""")
remplacer(f, "        $cibles = [];\n        foreach (self::blocs($d) as $b) {\n            if ($b['famille'] !== $famille) {\n                continue;\n            }\n",
"""        // une pièce d'identité est celle du propriétaire OU d'un locataire : la lecture départage sur le nom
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
""")
remplacer(f, "'nom' => (string) $b['nom'], 'piece' => (string) $p['libelle']];\n                }\n            }\n        }\n\n        return $cibles",
"""'nom' => (string) $b['nom'], 'piece' => (string) $p['libelle']]
                        // le locataire est-il nommé par le dossier ou le nom du fichier ? (un scan penché ou manuscrit ne rend pas toujours son nom)
                        + ($famille === 'locataire' ? ['au_chemin' => Confirmation::citee(['libelle' => (string) $b['nom'], 'lieu' => false], $ou)] : []);
                }
            }
        }

        return $cibles""")

# 3. la confirmation : jamais la pièce d'un autre locataire
f = 'src/Depot/Confirmation.php'
remplacer(f, "'cni' => ['carte nationale d identite', 'passeport'],", "'cni' => ['carte nationale d identite', 'passeport', 'passport'],")
remplacer(f, "return 'le nom du propriétaire n’est pas retrouvé : ce document peut être celui d’une autre personne';",
             "return 'le nom attendu n’est pas retrouvé : ce document peut être celui d’une autre personne';")
remplacer(f, "        if (in_array($type, self::SIGNES, true)) {\n",
"""        // ⚠️ UNE PIÈCE DE LOCATAIRE demande son nom DANS le document, ou à défaut sur son dossier : sinon elle peut être celle d'un ancien locataire
        foreach ($cibles as $c) {
            if ($c['cle'] === $cible && array_key_exists('au_chemin', $c) && !self::citee($c, $n, $ecartes) && !$c['au_chemin']) {
                return ['verdict' => 'non', 'cible' => null, 'raisons' => ['type retrouvé dans le document', 'le nom du locataire en place n’est ni dans le document ni sur son dossier'], 'date' => self::date($texte)];
            }
        }
        if (in_array($type, self::SIGNES, true)) {
""")

# 4. l'analyse : garde le dossier de chaque fichier, propose les photos sans les télécharger, relit un scan couché
f = 'src/Depot/Analyseur.php'
remplacer(f, "    public const PROFONDEUR_MAX = 5;\n", "    public const PROFONDEUR_MAX = 5;\n    public const PHOTOS_MAX = 12;\n")
remplacer(f, "        $file = [[$racine, 0]];\n", "        $file = [[$racine, 0, '']];\n")
remplacer(f, "[$dossier, $profondeur] = array_shift($file);", "[$dossier, $profondeur, $chemin] = array_shift($file);")
remplacer(f, "$file[] = [$e['id'], $profondeur + 1];", "$file[] = [$e['id'], $profondeur + 1, ltrim($chemin . '/' . $e['name'], '/')];")
remplacer(f, "                    $liste[] = $e;\n", "                    $liste[] = $e + ['chemin' => $chemin];\n")
remplacer(f, "        foreach ($t['liste'] as $f) {\n", "        $photos = 0;\n        foreach ($t['liste'] as $f) {\n")
remplacer(f, "$c = Candidats::pour($fiche, (string) $f['name']);", "$c = Candidats::pour($fiche, (string) $f['name'], (string) ($f['chemin'] ?? ''));")
remplacer(f, "            if ($c === null) {\n                continue;\n            }\n",
"""            if ($c === null || (!empty($c['sans_lecture']) && ++$photos > self::PHOTOS_MAX)) {
                continue;
            }
""")
remplacer(f, "            $copie = null;\n",
"""            if (!empty($c['sans_lecture'])) {
                $x = $c['cibles'][0];
                Analyses::noter($compte, (string) $f['id'], ['nom' => (string) $f['name'], 'taille' => (int) $f['taille'], 'modifie' => (string) $f['modifie'], 'genre' => (string) $f['genre'],
                    'type' => $c['type'], 'verdict' => 'a_verifier', 'raisons' => ['rangée dans le dossier PHOTOS du propriétaire, qui n’a qu’un logement', 'image non regardée : à vérifier à l’écran'], 'date' => null,
                    'lecture' => 'aucune', 'statut' => 'a_valider', 'famille' => $x['famille'], 'piece_cle' => $x['piece_cle'], 'id' => $x['id'], 'cible' => $x['nom'], 'piece' => $x['piece']]);
                $bilan['a_verifier']++;
                continue;
            }
            $copie = null;
""")
remplacer(f, "                $j = Confirmation::juger($c['type'], $lu['texte'], $c['cibles'], $ecartes);\n",
"""                $j = Confirmation::juger($c['type'], $lu['texte'], $c['cibles'], $ecartes);
                if ($j['verdict'] === 'non' && $lu['methode'] === 'OCR') {
                    // un scan couché ou à l'envers : on le relit en le redressant
                    $droit = Ocr::lire($copie['tmp_name'], (string) $f['name'], Ocr::PAGES_MAX, true);
                    $j2 = Confirmation::juger($c['type'], $droit['texte'], $c['cibles'], $ecartes);
                    if ($j2['verdict'] !== 'non') {
                        [$lu, $j] = [$droit, $j2];
                    }
                }
""")

f = 'src/Depot/Ocr.php'
remplacer(f, "public static function lire(string $chemin, string $nom, int $pagesMax = self::PAGES_MAX): array",
             "public static function lire(string $chemin, string $nom, int $pagesMax = self::PAGES_MAX, bool $redresser = false): array")
remplacer(f, "self::outil(['tesseract', $image, 'stdout', '-l', 'fra'])", "self::outil(array_merge(['tesseract', $image, 'stdout', '-l', 'fra'], $redresser ? ['--psm', '1'] : []))")

# 5. les mauvaises propositions DÉJÀ enregistrées ne s'affichent plus ; un DPE de plus de 10 ans n'est plus proposé
f = 'src/Depot/Confirmation.php'
remplacer(f, "private const VALIDITE = ['diagnostic_erp' => '-6 months'];", "private const VALIDITE = ['diagnostic_erp' => '-6 months', 'diagnostic_dpe' => '-10 years'];")
remplacer(f, "    /** type => [ expressions du TITRE",
"""    /**
     * La même question pour une ligne ENREGISTRÉE : en plus, une pièce de locataire seulement « à vérifier » doit porter son nom sur son dossier.
     * @param array<string,mixed> $l
     */
    public static function refusLigne(array $l): ?string
    {
        if (($l['famille'] ?? '') === 'locataire' && ($l['verdict'] ?? '') !== 'confirme' && empty($l['au_chemin'])) {
            return 'le nom du locataire en place n’est ni dans le document ni sur son dossier';
        }

        return self::refus((string) ($l['type'] ?? ''), (string) ($l['verdict'] ?? ''), $l['date'] ?? null);
    }

    /** type => [ expressions du TITRE""")
remplacer('src/Depot/Analyses.php', "Confirmation::refus((string) ($l['type'] ?? ''), (string) ($l['verdict'] ?? ''), $l['date'] ?? null) === null", "Confirmation::refusLigne($l) === null")
remplacer('src/Depot/Controleur.php', "Confirmation::refus((string) $x['type'], (string) $x['verdict'], $x['date'] ?? null) === null", "Confirmation::refusLigne($x) === null")
remplacer('src/Depot/Analyseur.php', "'famille' => $cible['famille'] ?? null,", "'au_chemin' => $cible['au_chemin'] ?? false, 'famille' => $cible['famille'] ?? null,")

# 6. chaque proposition DANS la fiche concernée, plus en bloc en haut de la page
f = 'src/Depot/Page.php'
remplacer(f, "                . self::propositions($compte, $v['propositions'] ?? []) . PiecesGestionVue::entitesParBien($d, $v['signales'] ?? [], Groupe::offres($d));",
             "                . PiecesGestionVue::entitesParBien($d, $v['signales'] ?? [], Groupe::offres($d), self::propositions($compte, $v['propositions'] ?? []));")
s = io.open('nouveau/' + f, encoding='utf-8', newline='').read()
a = s.index("    /** En haut de la fiche : ce que l'analyse propose.")
b = s.index("    /** « Modifié par X, le", a)
bloc = s[a:b]
def dans(x, y):
    global bloc
    assert bloc.count(x) == 1, x[:50]
    bloc = bloc.replace(x, y)
dans("/** En haut de la fiche : ce que l'analyse propose. Chaque ligne se vérifie puis se valide, une par une. @param array<string,array<string,mixed>> $l */",
     "/** Ce que l'analyse propose, une carte par fichier ; la vue les range dans la fiche concernée. @param array<string,array<string,mixed>> $l @return list<array{famille:string,cle:string,id:int,html:string}> */")
dans("private static function propositions(int $compte, array $l): string", "private static function propositions(int $compte, array $l): array")
dans("        if ($l === []) {\n            return '';\n        }\n        $lignes = '';\n", "        $cartes = [];\n")
dans("            $lignes .= '<div class=\"dp-pl\"", "            $cartes[] = ['famille' => (string) $x['famille'], 'cle' => (string) $x['piece_cle'], 'id' => (int) $x['id'], 'html' => '<div class=\"dp-pl\"")
dans("<div class=\"dp-pe\" role=\"status\" aria-live=\"polite\"></div></div>';\n", "<div class=\"dp-pe\" role=\"status\" aria-live=\"polite\"></div></div>'];\n")
r0 = bloc.index("        return '<div class=\"dp-prop\">")
r1 = bloc.index("    }\n", r0)
bloc = bloc[:r0] + "        return $cartes;\n" + bloc[r1:]
io.open('nouveau/' + f, 'w', encoding='utf-8', newline='').write(s[:a] + bloc + s[b:])

f = 'src/Ui/PiecesGestionVue.php'
remplacer(f, "    public static function entitesParBien(array $d, array $signales, array $offres = []): string\n    {\n",
             "    public static function entitesParBien(array $d, array $signales, array $offres = [], array $propositions = []): string\n    {\n        self::$aPlacer = $propositions;\n")
remplacer(f, "            return '<p class=\"pg-legende\"><b>' . $pct . ' %</b> des pièces comptées sont en place (' . $d['valides'] . ' sur ' . $d['attendues'] . '). '",
             "            $page = '<p class=\"pg-legende\"><b>' . $pct . ' %</b> des pièces comptées sont en place (' . $d['valides'] . ' sur ' . $d['attendues'] . '). '")
remplacer(f, "($cartes === [] ? '<p class=\"pg-note\">Aucun lot en gestion.</p>' : implode('', $cartes));\n        } finally {\n            self::$restreint = null;\n",
             "($cartes === [] ? '<p class=\"pg-note\">Aucun lot en gestion.</p>' : implode('', $cartes));\n\n            // une proposition dont la fiche n'est pas à l'écran reste visible, en bas : rien ne disparaît en silence\n            return $page . self::cadrePropositions(array_column(self::$aPlacer, 'html'));\n        } finally {\n            self::$restreint = null;\n            self::$aPlacer = [];\n")
remplacer(f, "    /** @param array<string,mixed> $b un bloc de `PiecesGestion` */\n    private static function entite(",
"""    /** @var list<array{famille:string,cle:string,id:int,html:string}> les propositions qui attendent leur fiche */
    private static array $aPlacer = [];

    /** @param list<string> $cartes */
    private static function cadrePropositions(array $cartes): string
    {
        $n = count($cartes);

        return $n === 0 ? '' : '<div class="dp-prop"><strong>' . $n . ' proposition' . ($n > 1 ? 's' : '') . ' à valider</strong>' . implode('', $cartes) . '</div>';
    }

    /** Celles de CETTE fiche : même famille, même objet, et la pièce y est demandée. Chacune ne se pose qu'une fois. @param array<string,mixed> $b */
    private static function propositionsDeLaFiche(array $b): string
    {
        $miennes = [];
        $cles = array_column($b['pieces'], 'cle');
        foreach (self::$aPlacer as $i => $x) {
            $spec = $x['famille'] === ($b['famille'] ?? '') && in_array($x['cle'], $cles, true) ? \\Mbi\\Ged\\PiecesGestion::depot($x['famille'], $x['cle']) : null;
            if ($spec !== null && (int) ($b['ancres'][$spec[0]] ?? 0) === $x['id']) {
                $miennes[] = $x['html'];
                unset(self::$aPlacer[$i]);
            }
        }

        return self::cadrePropositions($miennes);
    }

    /** @param array<string,mixed> $b un bloc de `PiecesGestion` */
    private static function entite(""")
remplacer(f, "'<div class=\"pg-pb\">' . $boutons . '</div>' . $panneaux . $contenu . '</div>';", "'<div class=\"pg-pb\">' . $boutons . '</div>' . self::propositionsDeLaFiche($b) . $panneaux . $contenu . '</div>';")
print('modifications appliquées')

# 7. un fichier lu AVANT cette correction et non tranché par une personne est relu une fois
remplacer('src/Depot/Analyses.php', "        return $c !== null && $c['nom'] === $f['name']",
"""        if ($c !== null && !array_key_exists('au_chemin', $c) && !array_key_exists('relu', $c) && in_array($c['statut'] ?? '', ['a_valider', 'non_confirme'], true)) {
            return false;   // lu avec les anciennes règles, et personne n’a tranché
        }

        return $c !== null && $c['nom'] === $f['name']""")
remplacer('src/Depot/Analyseur.php', "'lecture' => 'aucune', 'statut' => 'a_valider',", "'lecture' => 'aucune', 'relu' => true, 'statut' => 'a_valider',")
print('relecture ajoutée')


# ═══ 8. L'ANALYSE DU DOSSIER PAR CLAUDE (bouton) ET « PAS DANS LE ONEDRIVE » ═══════════════════════════════
f = 'src/Depot/Controleur.php'
remplacer(f, "'/depot/dossier/confirmer' => 'dossier:confirmer', '/depot/signalement/traiter' => 'signalement:traiter'];",
 "'/depot/dossier/confirmer' => 'dossier:confirmer', '/depot/signalement/traiter' => 'signalement:traiter', '/depot/absent' => 'absent', '/depot/analyse' => 'analyse'];")
remplacer(f, "                    '/depot/deplacer' => self::destinations($membre, $ident, $get),\n",
 "                    '/depot/deplacer' => self::destinations($membre, $ident, $get),\n                    '/depot/analyse' => self::analyseEtat($ident, $get),\n")
remplacer(f, "                '/depot/signalement/traiter' => self::traiterSignalement($membre, $post),\n",
 "                '/depot/signalement/traiter' => self::traiterSignalement($membre, $post),\n                '/depot/analyse' => self::analyser($membre, $ident, $post),\n                '/depot/absent' => self::absent($membre, $ident, $post),\n")
remplacer(f, "            'compteurs' => $p === null ? Analyses::compteurs() : [],\n",
 "            'compteurs' => $p === null ? Analyses::compteurs() : [],\n"
 "            'absences' => $p === null ? [] : Absences::deLaFiche(array_map('intval', $p['donnees']['comptes'] ?? [$compte])),\n"
 "            'analyse' => $p === null ? null : EtatAnalyse::lire($compte),\n")
remplacer(f, "    // ── CE DOCUMENT VAUT AUSSI POUR UN AUTRE LOT DU MÊME LOCATAIRE ──────────\n",
r"""    // ── L'ANALYSE DU DOSSIER PAR CLAUDE, ET « PAS DANS LE ONEDRIVE » ────────

    /** L'état de l'analyse et le texte que la page en montre. @return array{etat:string,texte:string} */
    private static function etatAnalyse(int $compte): array
    {
        $e = EtatAnalyse::lire($compte);

        return ['etat' => (string) ($e['etat'] ?? 'jamais'), 'texte' => Page::texteAnalyse($e)];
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

    // ── CE DOCUMENT VAUT AUSSI POUR UN AUTRE LOT DU MÊME LOCATAIRE ──────────
""")

f = 'src/Depot/Page.php'
remplacer(f, "PiecesGestionVue::entitesParBien($d, $v['signales'] ?? [], Groupe::offres($d), self::propositions($compte, $v['propositions'] ?? []));",
 "PiecesGestionVue::entitesParBien($d, $v['signales'] ?? [], Groupe::offres($d), self::propositions($compte, $v['propositions'] ?? []), $v['absences'] ?? []);")
remplacer(f, "$droite = self::drive($membre, $compte, $v['dossier'] ?? null);", "$droite = self::drive($membre, $compte, $v['dossier'] ?? null, $v['analyse'] ?? null);")
remplacer(f, "    private static function drive(array $membre, int $compte, ?array $dossier): string\n",
r"""    private static function drive(array $membre, int $compte, ?array $dossier, ?array $analyse = null): string
""")
remplacer(f, "        return '<p class=\"pg-note\">' . $origine . $changer . '</p>' . ($membre['referent'] ? '<div class=\"dp-choix\" data-compte=\"' . $compte . '\" hidden></div>' : '') . $liste;\n    }\n",
r"""        return self::blocAnalyse($compte, $analyse) . '<p class="pg-note">' . $origine . $changer . '</p>' . ($membre['referent'] ? '<div class="dp-choix" data-compte="' . $compte . '" hidden></div>' : '') . $liste;
    }

    /** EN HAUT DE LA CARTE : le bouton qui lance l'analyse du dossier par Claude, et son état. @param array<string,mixed>|null $e */
    private static function blocAnalyse(int $compte, ?array $e): string
    {
        $en = ($e['etat'] ?? '') === 'en_cours';

        return '<div class="dp-an" data-compte="' . $compte . '" data-etat="' . self::h((string) ($e['etat'] ?? 'jamais')) . '"><button type="button" class="dp-ok dp-an-go"' . ($en ? ' disabled' : '')
            . ' title="Claude lit les documents probables de ce dossier, propose leur classement et relève leur date. Rien n’entre en GED sans votre validation.">Lancer l’analyse du dossier</button>'
            . '<span class="dp-an-etat" role="status" aria-live="polite">' . self::h(self::texteAnalyse($e ?? [])) . '</span></div>';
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
                $prop = (int) ($e['confirmes'] ?? 0) + (int) ($e['a_verifier'] ?? 0);

                return 'Dernière analyse le ' . $le('fin') . (isset($e['par']) ? ' par ' . $e['par'] : '') . ' : ' . $nb((int) ($e['lus'] ?? 0), 'document') . ' lu' . ((int) ($e['lus'] ?? 0) > 1 ? 's' : '') . ', '
                    . $nb($prop, 'proposition') . ', ' . $nb((int) ($e['dates'] ?? 0), 'date') . ' relevée' . ((int) ($e['dates'] ?? 0) > 1 ? 's' : '')
                    . (isset($e['cout']) ? ', ' . number_format((float) $e['cout'], 2, ',', ' ') . ' $' : '')
                    . (!empty($e['plafond_atteint']) ? '. Arrêtée au plafond de coût : relancez pour continuer' : '') . ((int) ($e['echecs'] ?? 0) > 0 ? '. ' . $nb((int) $e['echecs'], 'fichier') . ' non lu' . ((int) $e['echecs'] > 1 ? 's' : '') : '') . '.';
            case 'echec':
                return 'L’analyse n’a pas abouti : ' . (string) ($e['erreur'] ?? 'cause inconnue') . ' Rien n’a été modifié.';
            case 'interrompue':
                return 'La dernière analyse s’est interrompue : relancez-la.';
            default:
                return '';
        }
    }
""")
remplacer(f, ".dp-prop{margin:0 0 12px;",
 ".dp-an{display:flex;flex-wrap:wrap;gap:6px 10px;align-items:center;margin:0 0 12px;padding:8px 10px;border:1px solid #c3d9cd;border-radius:10px;background:#f4faf6}.dp-an-etat{font-size:12px;color:#44525e;flex:1;min-width:180px}"
 ".dp-abs{display:flex;flex-wrap:wrap;gap:6px 10px;align-items:center;margin-top:10px;padding-top:8px;border-top:1px dashed #cdd6dc;font-size:12px;color:#44525e}.pg-p.absente{border-style:dashed;opacity:.8}.dp-abs-e.ko{color:#a23b3b}"
 ".dp-prop{margin:0 0 12px;")

f = 'src/Ui/PiecesGestionVue.php'
remplacer(f, "    private static array $aPlacer = [];\n",
r"""    private static array $aPlacer = [];

    /** @var array<string,array{par:string,le:string}>|null « Pas dans le OneDrive » : null hors de la page de dépôt (le geste n'existe pas ailleurs) */
    private static ?array $absences = null;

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
""")
remplacer(f, "public static function entitesParBien(array $d, array $signales, array $offres = [], array $propositions = []): string\n    {\n        self::$aPlacer = $propositions;\n",
 "public static function entitesParBien(array $d, array $signales, array $offres = [], array $propositions = [], ?array $absences = null): string\n    {\n        self::$aPlacer = $propositions;\n        self::$absences = $absences;\n")
remplacer(f, "            self::$restreint = null;\n            self::$aPlacer = [];\n", "            self::$restreint = null;\n            self::$aPlacer = [];\n            self::$absences = null;\n")
remplacer(f, "$cls = 'pg-p ' . self::h((string) $p['etat']) . ($p['compte'] ? '' : ' suivie');",
 "$cls = 'pg-p ' . self::h((string) $p['etat']) . ($p['compte'] ? '' : ' suivie') . ((self::absenceDe($p, $b)[1] ?? null) !== null ? ' absente' : '');")
remplacer(f, "                 . self::depot($p, $b) . '</div>';", "                 . self::depot($p, $b) . self::absence($p, $b) . '</div>';")

# le JS de la page : les deux boutons
shutil.copyfile('original/src/Depot/depot.js', 'nouveau/src/Depot/depot.js')
remplacer('src/Depot/depot.js', "  var perime = false;\n  function montrer(nom) {",
r"""  /* « PAS DANS LE ONEDRIVE » : la pièce reste manquante, l'analyse ne la cherche plus ; « Annuler » le retire. */
  document.addEventListener('click', function (ev) {
    var b = ev.target.closest ? ev.target.closest('.dp-abs-go, .dp-abs-non') : null;
    if (!b) { return; }
    var zone = b.closest('.dp-abs'), e = zone.querySelector('.dp-abs-e');
    b.disabled = true;
    e.className = 'dp-abs-e'; e.textContent = 'Enregistrement…';
    envoyer('/depot/absent', { compte: corps.getAttribute('data-compte'), famille: zone.getAttribute('data-famille'), cle: zone.getAttribute('data-cle'), id: zone.getAttribute('data-id'),
      action: b.classList.contains('dp-abs-go') ? 'marquer' : 'annuler' })
      .then(function () { window.location.reload(); })
      .catch(function (err) { b.disabled = false; e.className = 'dp-abs-e ko'; e.textContent = err.message; });
  });

  /* « LANCER L'ANALYSE DU DOSSIER » : la tâche tourne sur le serveur (Claude) ; la page lit son avancement, puis se recharge pour montrer les propositions. */
  (function () {
    var bloc = document.querySelector('.dp-an');
    if (!bloc) { return; }
    var go = bloc.querySelector('.dp-an-go'), etat = bloc.querySelector('.dp-an-etat'), compte = bloc.getAttribute('data-compte'), minuteur = null, vu = false;
    function dire(j) { etat.textContent = j.texte || ''; etat.classList.remove('ko'); }
    function suivre() {
      fetch('/depot/analyse?compte=' + encodeURIComponent(compte), { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
        .then(function (r) { return r.json(); })
        .then(function (j) {
          if (j.erreur) { throw new Error(j.erreur); }
          dire(j);
          if (j.etat === 'en_cours') { vu = true; minuteur = setTimeout(suivre, 4000); return; }
          go.disabled = false;
          if (vu && j.etat === 'fini') { window.location.reload(); }
        })
        .catch(function (err) { go.disabled = false; etat.textContent = err.message; etat.classList.add('ko'); });
    }
    go.addEventListener('click', function () {
      go.disabled = true;
      etat.textContent = 'Lancement…'; etat.classList.remove('ko');
      envoyer('/depot/analyse', { compte: compte })
        .then(function (j) { dire(j); vu = true; minuteur = setTimeout(suivre, 3000); })
        .catch(function (err) { go.disabled = false; etat.textContent = err.message; etat.classList.add('ko'); });
    });
    if (bloc.getAttribute('data-etat') === 'en_cours') { go.disabled = true; vu = true; minuteur = setTimeout(suivre, 2000); }
  })();

  var perime = false;
  function montrer(nom) {""")
print('analyse Claude et absences : ajoutées')
