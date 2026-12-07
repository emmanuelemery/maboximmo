<?php
declare(strict_types=1);
spl_autoload_register(static function (string $c): void {
    if (str_starts_with($c, 'Mbi\\')) { $p = '/var/www/html/src/' . str_replace('\\', '/', substr($c, 4)) . '.php'; if (is_file($p)) require_once $p; }
});
$c = (int) $argv[1];
$moi = new \Mbi\Acces\Identite(113);
$p = \Mbi\Depot\Controleur::proprietaire($moi, $c);
$h = \Mbi\Ui\PiecesGestionVue::entitesParBien($p['donnees'], [], [], [], []);
preg_match_all('#<button type="button" class="(pg-p [^"]*)"[^>]*>([^<]*)#u', $h, $m, PREG_SET_ORDER);
foreach ($m as $x) echo $x[1], " | ", trim($x[2]), "\n";
echo strlen($h), "\n";
echo substr($h, 0, 600), "\n";
