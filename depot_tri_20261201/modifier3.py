# 02/12 : (1) la tâche de fond ne retient plus la connexion du navigateur (« Lancement… » sans fin) ; (2) un chrono, à titre indicatif ;
# (3) une nouvelle analyse est GRATUITE pour les mêmes documents (repérage mémorisé, fichiers déjà lus jamais relus). Part de original3/ (= code en ligne).
import io, shutil
def remplacer(f, ancien, nouveau):
    s = io.open('nouveau/' + f, encoding='utf-8', newline='').read()
    assert s.count(ancien) == 1, (f, ancien[:70], s.count(ancien))
    io.open('nouveau/' + f, 'w', encoding='utf-8', newline='').write(s.replace(ancien, nouveau))
FICHIERS = ['src/Depot/EtatAnalyse.php', 'src/Depot/AnalyseClaude.php', 'src/Depot/Page.php', 'src/Depot/Controleur.php', 'src/Depot/depot.js']
for f in FICHIERS:
    shutil.copyfile('original3/' + f, 'nouveau/' + f)

# 1. la tâche détachée : aucun descripteur hérité de la requête web (sinon le navigateur attend la fin de l'analyse)
f = 'src/Depot/EtatAnalyse.php'
remplacer(f, "        $cmd = 'nohup /usr/local/bin/php ' . escapeshellarg($script) . ' --compte=' . $compte . ' --par=' . escapeshellarg($par)\n            . ' >> ' . escapeshellarg(Registre::dossierDeTravail() . '/analyse-claude.log') . ' 2>&1 &';\n",
r"""        // ⚠️ DÉTACHÉE : nouvelle session, entrée vide, et TOUS les descripteurs hérités fermés (dont la connexion du navigateur : sinon la page attend la fin de l'analyse)
        $interne = 'for f in /proc/$$/fd/*; do n=${f##*/}; case $n in 0|1|2) ;; *) eval "exec $n>&-";; esac; done; exec /usr/local/bin/php '
            . escapeshellarg($script) . ' --compte=' . $compte . ' --par=' . escapeshellarg($par);
        $cmd = 'setsid sh -c ' . escapeshellarg($interne) . ' < /dev/null >> ' . escapeshellarg(Registre::dossierDeTravail() . '/analyse-claude.log') . ' 2>&1 &';
""")

# 3. le repérage mémorisé : mêmes fichiers + pièces déjà couvertes = aucun appel, donc rien à payer
f = 'src/Depot/AnalyseClaude.php'
remplacer(f, "        $dire('Claude repère les documents probables…');\n        $retenus = self::reperer($pieces, $liste, $modele, $bilan);   // index du fichier => [codes de pièces]\n",
r"""        $cle = static fn (array $x): string => $x['famille'] . ':' . $x['id'] . ':' . $x['cle'];
        $codeDe = [];
        foreach ($pieces as $code => $x) {
            $codeDe[$cle($x)] = $code;
        }
        $signature = md5(implode("\n", array_map(static fn (array $x): string => $x['id'] . '|' . $x['taille'] . '|' . $x['modifie'], $liste)));
        $memo = self::memo($compte);
        $retenus = [];
        if ($memo !== null && $memo['fichiers'] === $signature && array_diff(array_keys($codeDe), $memo['pieces']) === []) {
            // ⚠️ GRATUIT : mêmes fichiers, mêmes pièces déjà examinées — le repérage payé la première fois est réutilisé, aucun appel
            $dire('Repérage déjà fait : réutilisé, rien à repayer…');
            $place = [];
            foreach ($liste as $i => $f) {
                $place[(string) $f['id']] = $i;
            }
            foreach ($memo['retenus'] as $id => $cles) {
                $codes = array_values(array_filter(array_map(static fn (string $k): ?string => $codeDe[$k] ?? null, (array) $cles)));
                if (isset($place[(string) $id]) && $codes !== []) {
                    $retenus[$place[(string) $id]] = $codes;
                }
            }
            $bilan['reperage_memorise'] = true;
        } else {
            $dire('Claude repère les documents probables…');
            $retenus = self::reperer($pieces, $liste, $modele, $bilan);   // index du fichier => [codes de pièces]
            $aGarder = [];
            foreach ($retenus as $i => $codes) {
                $aGarder[(string) $liste[$i]['id']] = array_values(array_map(static fn (string $c): string => $cle($pieces[$c]), $codes));
            }
            self::memoriser($compte, ['fichiers' => $signature, 'pieces' => array_keys($codeDe), 'retenus' => $aGarder]);
        }
""")
remplacer(f, "    /**\n     * @param array<string,array<string,mixed>> $pieces @param list<array<string,mixed>> $liste @param array<string,mixed> $bilan\n     * @return array<int,list<string>> index du fichier",
r"""    private static function fichierMemo(int $compte): string
    {
        return Registre::dossierDeTravail() . '/analyses/' . $compte . '.reperage.json';
    }

    /** @return array{fichiers:string,pieces:list<string>,retenus:array<string,list<string>>}|null */
    private static function memo(int $compte): ?array
    {
        $f = self::fichierMemo($compte);
        $m = is_file($f) ? json_decode((string) file_get_contents($f), true) : null;

        return is_array($m) && isset($m['fichiers'], $m['pieces'], $m['retenus']) && is_array($m['pieces']) && is_array($m['retenus']) ? $m : null;
    }

    /** @param array<string,mixed> $m */
    private static function memoriser(int $compte, array $m): void
    {
        $f = self::fichierMemo($compte);
        if (@file_put_contents($f . '.tmp', (string) json_encode($m, JSON_UNESCAPED_UNICODE)) !== false) {
            @rename($f . '.tmp', $f);
        }
    }

    /**
     * @param array<string,array<string,mixed>> $pieces @param list<array<string,mixed>> $liste @param array<string,mixed> $bilan
     * @return array<int,list<string>> index du fichier""")

# 2. le chrono et le texte de l'analyse
f = 'src/Depot/Page.php'
remplacer(f, "            . '<span class=\"dp-an-etat\" role=\"status\" aria-live=\"polite\">' . self::h(self::texteAnalyse($e ?? [])) . '</span></div>';",
 "            . '<span class=\"dp-an-etat\" role=\"status\" aria-live=\"polite\">' . self::h(self::texteAnalyse($e ?? [])) . '</span>'\n"
 "            . '<span class=\"dp-an-chrono\" title=\"Temps écoulé, à titre indicatif\" data-ecoule=\"' . ($en ? max(0, time() - (int) ($e['debut'] ?? time())) : -1) . '\"></span></div>';")
remplacer(f, "    /** Ce que la page dit de l'analyse. @param array<string,mixed> $e */\n    public static function texteAnalyse(array $e): string\n    {\n",
r"""    /** 75 → « 1 min 15 s » */
    public static function duree(int $s): string
    {
        return $s < 60 ? $s . ' s' : intdiv($s, 60) . ' min ' . str_pad((string) ($s % 60), 2, '0', STR_PAD_LEFT) . ' s';
    }

    /** Ce que la page dit de l'analyse. @param array<string,mixed> $e */
    public static function texteAnalyse(array $e): string
    {
""")
remplacer(f, "                $prop = (int) ($e['confirmes'] ?? 0) + (int) ($e['a_verifier'] ?? 0);\n\n                return 'Dernière analyse le ' . $le('fin') . (isset($e['par']) ? ' par ' . $e['par'] : '') . ' : ' . $nb((int) ($e['lus'] ?? 0), 'document') . ' lu' . ((int) ($e['lus'] ?? 0) > 1 ? 's' : '') . ', '\n                    . $nb($prop, 'proposition') . ', ' . $nb((int) ($e['dates'] ?? 0), 'date') . ' relevée' . ((int) ($e['dates'] ?? 0) > 1 ? 's' : '')\n                    . (isset($e['cout']) ? ', ' . number_format((float) $e['cout'], 2, ',', ' ') . ' $' : '')\n",
r"""                $lus = (int) ($e['lus'] ?? 0);
                $deja = (int) ($e['deja'] ?? 0);
                $cout = (float) ($e['cout'] ?? 0);

                return 'Dernière analyse le ' . $le('fin') . (isset($e['par']) ? ' par ' . $e['par'] : '') . ' : ' . $lus . ' nouveau' . ($lus > 1 ? 'x' : '') . ' document' . ($lus > 1 ? 's' : '') . ' lu' . ($lus > 1 ? 's' : '')
                    . ($deja > 0 ? ', ' . $deja . ' déjà lu' . ($deja > 1 ? 's' : '') . ' (non repayé' . ($deja > 1 ? 's' : '') . ')' : '')
                    . ($cout < 0.005 ? ' · gratuite : rien de nouveau à payer' : ' · coût ' . number_format($cout, 2, ',', ' ') . ' $')
                    . ' · durée ' . self::duree((int) ($e['duree'] ?? max(0, (int) ($e['fin'] ?? 0) - (int) ($e['debut'] ?? 0)))) . ' (indicative)'
""")
remplacer(f, ".dp-an-etat{font-size:12px;color:#44525e;flex:1;min-width:180px}", ".dp-an-etat{font-size:12px;color:#44525e;flex:1;min-width:180px}.dp-an-chrono{font-size:12px;font-weight:650;color:#44525e;font-variant-numeric:tabular-nums}.dp-an-chrono:empty{display:none}")

f = 'src/Depot/Controleur.php'
remplacer(f, "        return ['etat' => (string) ($e['etat'] ?? 'jamais'), 'texte' => Page::texteAnalyse($e)];",
 "        return ['etat' => (string) ($e['etat'] ?? 'jamais'), 'texte' => Page::texteAnalyse($e),\n            'ecoule' => ($e['etat'] ?? '') === 'en_cours' ? max(0, time() - (int) ($e['debut'] ?? time())) : -1];")

f = 'src/Depot/depot.js'
remplacer(f, "    function dire(j) { etat.textContent = j.texte || ''; etat.classList.remove('ko'); }\n",
r"""    var chrono = bloc.querySelector('.dp-an-chrono'), base = 0, depart = 0, tic = null;
    function formater(s) { return s < 60 ? s + ' s' : Math.floor(s / 60) + ' min ' + ('0' + (s % 60)).slice(-2) + ' s'; }
    function afficher() { chrono.textContent = '⏱ ' + formater(base + Math.floor((Date.now() - depart) / 1000)); }
    function chronometrer(ecoule) {   /* à titre indicatif : le temps écoulé vient du serveur, la seconde est comptée ici */
      if (ecoule < 0) { if (tic) { clearInterval(tic); tic = null; } chrono.textContent = ''; return; }
      base = ecoule; depart = Date.now(); afficher();
      if (!tic) { tic = setInterval(afficher, 1000); }
    }
    function dire(j) { etat.textContent = j.texte || ''; etat.classList.remove('ko'); chronometrer(typeof j.ecoule === 'number' ? j.ecoule : -1); }
""")
remplacer(f, "    if (bloc.getAttribute('data-etat') === 'en_cours') { go.disabled = true; vu = true; minuteur = setTimeout(suivre, 2000); }",
 "    if (bloc.getAttribute('data-etat') === 'en_cours') { go.disabled = true; vu = true; chronometrer(parseInt(chrono.getAttribute('data-ecoule'), 10)); minuteur = setTimeout(suivre, 2000); }")
print('ok')
