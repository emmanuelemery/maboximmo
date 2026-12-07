<?php
declare(strict_types=1);
spl_autoload_register(static function (string $c): void {
    if (str_starts_with($c, 'Mbi\\')) { $p = '/var/www/html/src/' . str_replace('\\', '/', substr($c, 4)) . '.php'; if (is_file($p)) require_once $p; }
});
$ids = array_map('intval', array_slice($argv, 1));
$moi = new \Mbi\Acces\Identite(113);
foreach ($ids as $c) {
    $p = \Mbi\Depot\Controleur::proprietaire($moi, $c);
    if ($p === null) { echo "$c: null\n"; continue; }
    $d = $p['donnees'];
    echo "== $c ", $d['proprietaire']['nom'], " ", $d['valides'], "/", $d['attendues'], "\n";
    foreach ($d['proprietaire']['pieces'] as $x) echo "  prop ", $x['cle'], " ", $x['etat'], " docs=", count($x['documents']), "\n";
    foreach ($d['immeubles'] as $i) foreach ($i['pieces'] as $x) echo "  imm ", $i['nom'], " ", $x['cle'], " ", $x['etat'], " docs=", count($x['documents']), "\n";
    foreach ($d['biens'] as $b) foreach ($b['pieces'] as $x) if ($x['cle']==='tf') echo "  lot ", $b['nom'], " ", $x['cle'], " ", $x['etat'], " docs=", count($x['documents']), "\n";
}
