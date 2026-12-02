<?php
declare(strict_types=1);

/**
 * L'ANALYSE D'UN DOSSIER ONEDRIVE PAR CLAUDE, pour UN propriétaire (le bouton de la page de dépôt la lance ainsi, en tâche de fond).
 *   php bin/depot_analyser_claude.php --compte=12 [--modele=claude-sonnet-5-5] [--plafond=1] [--par="Nom"] [--sec]
 *   --sec : essai à blanc (aucun appel à l'IA) : rend ce qui serait demandé.
 * ⚠️ ELLE PROPOSE : rien n'entre en GED. Au nom d'Emmanuel (113), comme les autres traitements de fond ; le propriétaire repasse les contrôles de la page.
 */
if (PHP_SAPI !== 'cli') {
    exit(1);
}
spl_autoload_register(static function (string $c): void {
    if (str_starts_with($c, 'Mbi' . chr(92))) {
        $p = __DIR__ . '/../src/' . str_replace(chr(92), '/', substr($c, 4)) . '.php';
        if (is_file($p)) {
            require_once $p;
        }
    }
});

use Mbi\Acces\Identite;
use Mbi\Depot\AnalyseClaude;
use Mbi\Depot\Absences;
use Mbi\Depot\Controleur;
use Mbi\Depot\EtatAnalyse;
use Mbi\Depot\Registre;

$opt = static function (string $nom, string $defaut = '') use ($argv): string {
    foreach ($argv as $a) {
        if (str_starts_with($a, '--' . $nom . '=')) {
            return substr($a, strlen($nom) + 3);
        }
    }
    return $defaut;
};
$compte = (int) $opt('compte');
$par = $opt('par', 'Analyse manuelle');
if ($compte <= 0) {
    echo "Indiquer --compte=N\n";
    exit(1);
}
set_time_limit(0);
$verrou = fopen(Registre::dossierDeTravail() . '/analyse-claude-' . $compte . '.verrou', 'c');
if ($verrou === false || !flock($verrou, LOCK_EX | LOCK_NB)) {
    echo "Une analyse de ce propriétaire tourne déjà.\n";
    exit(2);
}
$debut = time();
try {
    $moi = new Identite(113);
    $p = Controleur::proprietaire($moi, $compte);
    if ($p === null) {
        throw new \RuntimeException('Ce propriétaire n’est pas dans la page de dépôt.');
    }
    $principal = (int) $p['donnees']['compte']['id'];
    $dossier = Controleur::dossierDe($moi, $principal);
    if ($dossier === null) {
        throw new \RuntimeException('Le dossier OneDrive de ce propriétaire n’est pas reconnu avec certitude : choisissez-le d’abord.');
    }
    $modele = $opt('modele', AnalyseClaude::MODELE);
    $plafond = $opt('plafond') !== '' ? (float) $opt('plafond') : AnalyseClaude::plafond();
    $absentes = Absences::deLaFiche(array_map('intval', $p['donnees']['comptes'] ?? [$principal]));
    $arret = Registre::dossierDeTravail() . '/arret-analyse';
    $bilan = AnalyseClaude::proprietaire($principal, $p['donnees'], $dossier['id'], $modele, $plafond,
        static fn (): bool => !is_file($arret),
        static function (array $e) use ($principal, $par, $debut): void {
            EtatAnalyse::ecrire($principal, ['etat' => 'en_cours', 'par' => $par, 'debut' => $debut] + $e);
        }, $absentes, $par);
    EtatAnalyse::ecrire($principal, ['etat' => 'fini', 'par' => $par, 'debut' => $debut, 'fin' => time(), 'phase' => 'Terminée.'] + $bilan);
    echo json_encode($bilan, JSON_UNESCAPED_UNICODE) . "\n";
} catch (\Throwable $e) {
    error_log('[depot/analyse-claude] ' . $e::class . ' ' . $e->getMessage());
    EtatAnalyse::ecrire($compte, ['etat' => 'echec', 'par' => $par, 'debut' => $debut, 'fin' => time(), 'erreur' => mb_substr($e->getMessage(), 0, 300)]);
    echo 'ÉCHEC : ' . $e->getMessage() . "\n";
    exit(1);
}
