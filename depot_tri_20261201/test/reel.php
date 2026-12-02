<?php
// Essai réel sur UN propriétaire, dans la copie temporaire : lit OneDrive depuis le serveur ; les propositions restent dans /tmp (rien en GED, rien sur la page).
declare(strict_types=1);
$R = dirname(__DIR__) . '/nouveau';
spl_autoload_register(static function (string $c) use ($R): void {
    if (str_starts_with($c, 'Mbi' . chr(92))) { $p = $R . '/src/' . str_replace(chr(92), '/', substr($c, 4)) . '.php'; if (is_file($p)) { require_once $p; } }
});
use Mbi\Acces\Identite;
use Mbi\Depot\{Analyseur, Analyses, Controleur};
$moi = new Identite(113);
$p = Controleur::proprietaire($moi, 6388);
if ($p === null) { exit("compte introuvable\n"); }
$d = Controleur::dossierDe($moi, 6388);
if ($d === null) { exit("dossier OneDrive non reconnu avec certitude\n"); }
echo 'dossier : ', $d['nom'] ?? $d['name'] ?? '?', "\n";
$t0 = microtime(true);
$b = Analyseur::proprietaire(6388, $p['donnees'], $d['id'], ['emery'], false, static fn (): bool => true);
echo 'bilan : ', json_encode($b), ' en ', round(microtime(true) - $t0), " s\n";
foreach (Analyses::lire(6388) as $l) {
    echo $l['statut'], ' | ', $l['verdict'], ' | ', $l['famille'] ?? '-', '.', $l['piece_cle'] ?? '-', ' | ', $l['nom'], ' | ', implode(' ; ', $l['raisons']), "\n";
}
