# 02/12 : un document PÉRIMÉ se charge quand même ; il est signalé « périmé » (dans la proposition et sur la pièce). Part de original5/ (= code en ligne).
import io, shutil
def remplacer(f, ancien, nouveau):
    s = io.open('nouveau/' + f, encoding='utf-8', newline='').read()
    assert s.count(ancien) == 1, (f, ancien[:70], s.count(ancien))
    io.open('nouveau/' + f, 'w', encoding='utf-8', newline='').write(s.replace(ancien, nouveau))
for f in ['src/Depot/Confirmation.php', 'src/Depot/Analyses.php', 'src/Depot/Controleur.php', 'src/Depot/Page.php', 'src/Depot/AnalyseClaude.php', 'src/Ui/PiecesGestionVue.php']:
    shutil.copyfile('original5/' + f, 'nouveau/' + f)

f = 'src/Depot/Confirmation.php'
remplacer(f, "        if (isset(self::VALIDITE[$type]) && $date !== null && $date !== '' && $date < date('Y-m-d', (int) strtotime(self::VALIDITE[$type]))) {\n            return 'document trop ancien pour cette pièce';\n        }\n\n", "")
remplacer(f, "    /** Pourquoi cette lecture ne doit PAS être proposée",
r"""    /** PÉRIMÉ : trop ancien pour la pièce (DPE de plus de 10 ans, état des risques de plus de 6 mois). Il se charge quand même : la pièce reste « à revoir » et la page l'écrit. */
    public static function perime(string $type, ?string $date): bool
    {
        return isset(self::VALIDITE[$type]) && $date !== null && $date !== '' && $date < date('Y-m-d', (int) strtotime(self::VALIDITE[$type]));
    }

    /** Pourquoi cette lecture ne doit PAS être proposée""")

f = 'src/Depot/Analyses.php'
remplacer(f, "    /** Les comptes qui ont au moins une proposition en attente.",
r"""    /**
     * Cette ligne est-elle une proposition à valider ? Oui si l'analyse la propose. Un document PÉRIMÉ se charge aussi (02/12/2026, Emmanuel : « même quand c'est
     * périmé je veux les charger ») : les lectures faites avant, classées « non confirmées » pour ce seul motif, redeviennent des propositions — sans rien relire.
     * @param array<string,mixed> $l
     */
    public static function proposable(array $l): bool
    {
        $s = $l['statut'] ?? '';

        return $s === 'a_valider' || ($s === 'non_confirme' && !empty($l['ia']) && ($l['verdict'] ?? 'non') !== 'non' && !empty($l['famille'])
            && Confirmation::perime((string) ($l['type'] ?? ''), $l['date'] ?? null));
    }

    /** Les comptes qui ont au moins une proposition en attente.""")
remplacer(f, "is_array($l) && ($l['statut'] ?? '') === 'a_valider'", "is_array($l) && self::proposable($l)")

f = 'src/Depot/Controleur.php'
remplacer(f, "$x['statut'] === 'a_valider'\n                && Confirmation::refusLigne($x) === null && Candidats::encoreAttendue", "Analyses::proposable($x)\n                && Confirmation::refusLigne($x) === null && Candidats::encoreAttendue")
remplacer(f, "            $statut = (string) ($x['statut'] ?? '');\n", "            if (Analyses::proposable($x) && Confirmation::refusLigne($x) === null) {\n                continue;   // déjà dans les propositions\n            }\n            $statut = (string) ($x['statut'] ?? '');\n")

f = 'src/Depot/AnalyseClaude.php'
remplacer(f, "        $propose = $p !== null && $verdict !== 'non' && $refus === null;\n",
 "        if ($p !== null && $verdict !== 'non' && Confirmation::perime($type, $date)) {\n            $raisons[] = 'PÉRIMÉ : à remplacer par un document plus récent';\n        }\n        $propose = $p !== null && $verdict !== 'non' && $refus === null;\n")

f = 'src/Depot/Page.php'
remplacer(f, "            $ok = $x['verdict'] === 'confirme';\n", "            $ok = $x['verdict'] === 'confirme';\n            $per = Confirmation::perime((string) ($x['type'] ?? ''), $x['date'] ?? null);\n")
remplacer(f, "($ok ? 'Lecture concordante' : 'À vérifier') . '</span> <b>'", "($ok ? 'Lecture concordante' : 'À vérifier') . '</span>' . ($per ? ' <span class=\"dp-v perime\">Périmé : à mettre à jour</span>' : '') . ' <b>'")
remplacer(f, ".dp-abs{display:flex", ".dp-v.perime{background:#f6d9d3;color:#8a2f1a}.dp-abs{display:flex")

f = 'src/Ui/PiecesGestionVue.php'
remplacer(f, "        $id = 'pgp' . (++self::$n);\n", "        $texte .= self::perimee($p);\n        $id = 'pgp' . (++self::$n);\n")
remplacer(f, "    /**\n     * La zone de DÉPÔT d'une pièce",
r"""    /** « périmée » : la pièce est en place, chaque document porte une date, et c'est la date qui la rend « à revoir ». @param array<string,mixed> $p */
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
     * La zone de DÉPÔT d'une pièce""")
print('ok')
