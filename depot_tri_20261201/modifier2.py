# 02/12 : montrer dans la fiche les documents TROUVÉS mais ÉCARTÉS (périmés, nom absent…). Part de original2/ (= le code en ligne après la première pose).
import io, shutil
def remplacer(f, ancien, nouveau):
    s = io.open('nouveau/' + f, encoding='utf-8', newline='').read()
    assert s.count(ancien) == 1, (f, ancien[:60], s.count(ancien))
    io.open('nouveau/' + f, 'w', encoding='utf-8', newline='').write(s.replace(ancien, nouveau))
for f in ['src/Depot/Controleur.php', 'src/Depot/Page.php', 'src/Ui/PiecesGestionVue.php']:
    shutil.copyfile('original2/' + f, 'nouveau/' + f)

f = 'src/Depot/Controleur.php'
remplacer(f, "            'analyse' => $p === null ? null : EtatAnalyse::lire($compte),\n",
 "            'analyse' => $p === null ? null : EtatAnalyse::lire($compte),\n            'ecartes' => $p === null || !empty($p['donnees']['fin']) ? [] : self::ecartesDe($p['donnees'], $compte),\n")
remplacer(f, "    // ── LES PROPOSITIONS DE L'ANALYSE ────────────────────────────────────────\n",
r"""    // ── LES PROPOSITIONS DE L'ANALYSE ────────────────────────────────────────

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
            $statut = (string) ($x['statut'] ?? '');
            $raison = $statut === 'a_valider' ? Confirmation::refusLigne($x)
                : ($statut === 'non_confirme' && ($x['verdict'] ?? 'non') !== 'non' ? (Confirmation::refusLigne($x) ?? 'lecture à vérifier') : null);
            if ($raison !== null) {
                $out[(string) $item] = $x + ['pourquoi' => $raison];
            }
        }

        return $out;
    }
""")

f = 'src/Depot/Page.php'
remplacer(f, "self::propositions($compte, $v['propositions'] ?? []), $v['absences'] ?? []);",
 "array_merge(self::propositions($compte, $v['propositions'] ?? []), self::ecartes($compte, $v['ecartes'] ?? [])), $v['absences'] ?? []);")
remplacer(f, "    /** « Modifié par X, le … » — ou rien tant que personne n'a écrit.",
r"""    /** Les documents trouvés mais écartés : posés dans leur fiche, sans bouton de validation. @param array<string,array<string,mixed>> $l @return list<array{famille:string,cle:string,id:int,html:string}> */
    private static function ecartes(int $compte, array $l): array
    {
        $cartes = [];
        foreach ($l as $item => $x) {
            $voir = '/depot/drive?compte=' . $compte . '&a=fichier&f=' . rawurlencode((string) $item);
            $date = preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', (string) ($x['date'] ?? ''), $m) === 1 ? ' · date lue : ' . $m[3] . '/' . $m[2] . '/' . $m[1] : '';
            $cartes[] = ['famille' => (string) $x['famille'], 'cle' => (string) $x['piece_cle'], 'id' => (int) $x['id'], 'html' => '<div class="dp-pl dp-ec"><div class="dp-pt"><span class="dp-v doute">Trouvé, écarté</span> <b>'
                . self::h((string) $x['piece']) . '</b> · ' . self::h((string) $x['cible']) . '</div><div class="dp-pf">' . self::h((string) $x['nom']) . '</div>'
                . '<div class="dp-pr">' . self::h(ucfirst((string) $x['pourquoi']) . $date) . '</div><div class="dp-pa">'
                . '<a class="pg-voir" target="_blank" rel="noopener" data-genre="' . self::h((string) $x['genre']) . '" data-nom="' . self::h((string) $x['nom']) . '" href="' . self::h($voir) . '">Voir</a></div></div>'];
        }

        return $cartes;
    }

    /** « Modifié par X, le … » — ou rien tant que personne n'a écrit.""")

f = 'src/Ui/PiecesGestionVue.php'
remplacer(f, "        $n = count($cartes);\n\n        return $n === 0 ? '' : '<div class=\"dp-prop\"><strong>' . $n . ' proposition' . ($n > 1 ? 's' : '') . ' à valider</strong>' . implode('', $cartes) . '</div>';",
 "        $n = count(array_filter($cartes, static fn (string $c): bool => !str_contains($c, 'dp-ec')));   // les documents trouvés mais écartés ne sont pas des propositions\n\n"
 "        return $cartes === [] ? '' : '<div class=\"dp-prop\"><strong>' . ($n > 0 ? $n . ' proposition' . ($n > 1 ? 's' : '') . ' à valider' : 'Trouvé dans le OneDrive, écarté') . '</strong>' . implode('', $cartes) . '</div>';")
print('ok')
