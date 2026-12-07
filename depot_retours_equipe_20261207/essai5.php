<?php
declare(strict_types=1);
spl_autoload_register(static function (string $c): void {
    if (str_starts_with($c, 'Mbi\\')) { $p = '/tmp/srcnew/' . str_replace('\\', '/', substr($c, 4)) . '.php'; if (is_file($p)) require_once $p; }
});
$u = 167;
\Mbi\Acces\Portee::preter($u, [5, 6], \Mbi\Depot\Reglages::METIERS_PRETES);
$moi = new \Mbi\Acces\Identite($u);
foreach (array_slice($argv, 1) as $c) {
    $p = \Mbi\Depot\Controleur::proprietaire($moi, (int) $c);
    if ($p === null) { echo "$c null\n"; continue; }
    $d = $p['donnees'];
    echo "== $c ", $d['proprietaire']['nom'], " ", $d['valides'], "/", $d['attendues'], " ", $d['pct'], "%\n";
    foreach ($d['proprietaire']['pieces'] as $x) echo "  prop ", $x['cle'], " ", $x['etat'], " docs=", count($x['documents']), " cache=", count(array_filter($x['documents'], fn ($y) => !empty($y['cache']))), "\n";
    foreach ($d['immeubles'] as $i) foreach ($i['pieces'] as $x) if ($x['cle'] === 'titre') echo "  imm ", $i['nom'], " titre ", $x['etat'], " docs=", count($x['documents']), "\n";
    foreach ($d['biens'] as $b) foreach ($b['pieces'] as $x) if ($x['cle'] === 'tf') echo "  lot ", $b['nom'], " tf ", $x['etat'], " docs=", count($x['documents']), "\n";
    foreach ($d['personnes'] as $pp) { echo "  loc ", $pp['nom'], " ", $pp['valides'], "/", $pp['attendues'], " pieces=", implode(',', array_map(fn ($x) => $x['cle'] . ':' . $x['etat'], $pp['pieces'])), "\n"; }
    $h = \Mbi\Ui\PiecesGestionVue::entitesParBien($d, [], [], [], [], true);
    echo "  html ", strlen($h), " dp-st=", substr_count($h, 'dp-st-go'), " dp-loc=", substr_count($h, 'dp-loc-retirer'), "\n";
}
\Mbi\Acces\Portee::preter($u, []);
