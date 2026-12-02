<?php
// Essai réel de l'analyse par Claude : COMPTE=6379 MODELE=claude-sonnet-5-5 PLAFOND=1 php claude_essai.php  (copie temporaire : rien en GED, rien sur la page)
declare(strict_types=1);
$R = dirname(__DIR__) . '/nouveau';
spl_autoload_register(static function (string $c) use ($R): void {
    if (str_starts_with($c, 'Mbi' . chr(92))) { $p = $R . '/src/' . str_replace(chr(92), '/', substr($c, 4)) . '.php'; if (is_file($p)) { require_once $p; } }
});
use Mbi\Acces\Identite;
use Mbi\Depot\{AnalyseClaude, Analyses, Controleur};
set_time_limit(0);
$moi = new Identite(113);
$compte = (int) getenv('COMPTE');
$modele = getenv('MODELE') ?: AnalyseClaude::MODELE;
$plafond = (float) (getenv('PLAFOND') ?: 1.0);
$p = Controleur::proprietaire($moi, $compte);
$d = Controleur::dossierDe($moi, $compte);
if ($p === null || $d === null) { echo "fiche ou dossier non trouvé\n"; exit(1); }
echo '## ', $compte, ' ', $p['donnees']['proprietaire']['nom'], ' · ', $modele, "\n";
$pieces = AnalyseClaude::pieces($p['donnees'], []);
echo count($pieces), " pièces attendues manquantes :\n";
foreach ($pieces as $c => $x) { echo "   $c ", $x['famille'], ' ', $x['entite'], ' · ', $x['libelle'], "\n"; }
$t0 = microtime(true);
$b = AnalyseClaude::proprietaire($compte, $p['donnees'], $d['id'], $modele, $plafond, static fn (): bool => true, static function (array $e): void { fwrite(STDERR, '  … ' . $e['phase'] . "\n"); });
echo json_encode($b, JSON_UNESCAPED_UNICODE), "\n";
foreach (Analyses::lire($compte) as $id => $l) {
    if (empty($l['ia'])) { continue; }
    echo sprintf("   %-12s %-10s %s -> %s | %s | date %s | %s\n", $l['statut'], $l['verdict'], $l['piece'] ?? '-', $l['cible'] ?? '-', $l['nom'], $l['date'] ?? '—', implode(' ; ', $l['raisons']));
}
echo 'durée ', round(microtime(true) - $t0), " s\n";
