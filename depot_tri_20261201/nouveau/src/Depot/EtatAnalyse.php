<?php
declare(strict_types=1);

namespace Mbi\Depot;

/**
 * L'ÉTAT DE L'ANALYSE CLAUDE D'UN PROPRIÉTAIRE : une tâche de fond que la page lance (bouton) et dont elle lit l'avancement. Un fichier JSON par propriétaire.
 * ⚠️ UNE SEULE à la fois par propriétaire ; une analyse « en cours » sans nouvelle depuis 10 minutes est tenue pour morte.
 */
final class EtatAnalyse
{
    private const MORTE = 600;

    private static function fichier(int $compte): string
    {
        $d = Registre::dossierDeTravail() . '/analyses';
        if (!is_dir($d) && !@mkdir($d, 0750, true) && !is_dir($d)) {
            throw new \RuntimeException('Le dossier des analyses n’est pas accessible.');
        }

        return $d . '/' . $compte . '.etat.json';
    }

    /** @return array<string,mixed> */
    public static function lire(int $compte): array
    {
        $f = self::fichier($compte);
        $e = is_file($f) ? json_decode((string) file_get_contents($f), true) : null;
        $e = is_array($e) ? $e : ['etat' => 'jamais'];
        if (($e['etat'] ?? '') === 'en_cours' && time() - (int) ($e['maj'] ?? 0) > self::MORTE) {
            $e['etat'] = 'interrompue';
        }

        return $e;
    }

    /** @param array<string,mixed> $e */
    public static function ecrire(int $compte, array $e): void
    {
        $f = self::fichier($compte);
        $tmp = $f . '.tmp';
        if (file_put_contents($tmp, (string) json_encode($e + ['maj' => time()], JSON_UNESCAPED_UNICODE)) !== false) {
            @rename($tmp, $f);
        }
    }

    /**
     * Lance l'analyse en tâche de fond (le script `bin/depot_analyser_claude.php`) et rend l'état. Déjà en cours : rien n'est relancé.
     * @return array<string,mixed>
     */
    public static function lancer(int $compte, string $par): array
    {
        $e = self::lire($compte);
        if (($e['etat'] ?? '') === 'en_cours') {
            return $e;
        }
        $e = ['etat' => 'en_cours', 'par' => $par, 'debut' => time(), 'phase' => 'Démarrage…'];
        self::ecrire($compte, $e);
        $script = dirname(__DIR__, 2) . '/bin/depot_analyser_claude.php';
        // ⚠️ DÉTACHÉE : nouvelle session, entrée vide, et TOUS les descripteurs hérités fermés (dont la connexion du navigateur : sinon la page attend la fin de l'analyse)
        $interne = 'for f in /proc/$$/fd/*; do n=${f##*/}; case $n in 0|1|2) ;; *) eval "exec $n>&-";; esac; done; exec /usr/local/bin/php '
            . escapeshellarg($script) . ' --compte=' . $compte . ' --par=' . escapeshellarg($par);
        $cmd = 'setsid sh -c ' . escapeshellarg($interne) . ' < /dev/null >> ' . escapeshellarg(Registre::dossierDeTravail() . '/analyse-claude.log') . ' 2>&1 &';
        exec($cmd);

        return $e + ['maj' => time()];
    }
}
