<?php
// Les propositions ENREGISTRÉES aujourd'hui (lecture seule du coffre réel), face aux locataires en place de chaque propriétaire.
declare(strict_types=1);
$R = dirname(__DIR__) . '/nouveau';
spl_autoload_register(static function (string $c) use ($R): void {
    if (str_starts_with($c, 'Mbi' . chr(92))) { $p = $R . '/src/' . str_replace(chr(92), '/', substr($c, 4)) . '.php'; if (is_file($p)) { require_once $p; } }
});
use Mbi\Acces\Identite;
use Mbi\Depot\{Candidats, Confirmation, Controleur};
$moi = new Identite(113);
foreach (glob('/var/ged/_depot_seul/analyses/*.json') as $f) {
    $compte = (int) basename($f, '.json');
    $p = Controleur::proprietaire($moi, $compte);
    if ($p === null) { echo "$compte : hors page\n"; continue; }
    $loc = [];
    foreach ($p['donnees']['biens'] as $b) { foreach ($b['locataires'] as $l) { $loc[] = $l['nom'] . ' [' . $b['nom'] . ']'; } }
    echo "\n## $compte ", $p['donnees']['proprietaire']['nom'], ' — locataires en place : ', implode(' ; ', $loc), "\n";
    foreach (json_decode(file_get_contents($f), true) as $x) {
        if ($x['statut'] === 'non_confirme') { continue; }
        $affichee = $x['statut'] === 'a_valider' && Confirmation::refus($x['type'], $x['verdict'], $x['date'] ?? null) === null && Candidats::encoreAttendue($p['donnees'], $x);
        echo $x['statut'], $affichee ? ' (affichée)' : '', ' | ', $x['verdict'], ' | ', $x['famille'], '.', $x['piece_cle'], ' -> ', $x['cible'], ' | ', $x['nom'], "\n";
    }
}
