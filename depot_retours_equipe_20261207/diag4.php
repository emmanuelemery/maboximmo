<?php
declare(strict_types=1);
spl_autoload_register(static function (string $c): void {
    if (str_starts_with($c, 'Mbi\\')) { $p = '/var/www/html/src/' . str_replace('\\', '/', substr($c, 4)) . '.php'; if (is_file($p)) require_once $p; }
});
$codes = ['mandat_gestion', 'rib', 'acte_propriete', 'taxe_fonciere', 'taxe_fonciere_avis_detail', 'crg', 'bail', 'photo', 'cni'];
$compte = (int) ($argv[2] ?? 6442);
foreach ([113, (int) ($argv[1] ?? 167)] as $u) {
    if ($u !== 113) { \Mbi\Acces\Portee::preter($u, [5, 6], \Mbi\Depot\Reglages::METIERS_PRETES); }
    $moi = new \Mbi\Acces\Identite($u);
    $out = [];
    foreach ($codes as $c) {
        $l = \Mbi\Ged\Liste::parmi($moi, 'documents', 'type_code', [$c]);
        $out[] = $c . '=' . count($l);
    }
    echo "user $u : ", implode(' ', $out), "\n";
    $p = \Mbi\Depot\Controleur::proprietaire($moi, $compte);
    if ($p) { foreach ($p['donnees']['proprietaire']['pieces'] as $x) echo "   ", $x['cle'], ' ', $x['etat'], ' ', count($x['documents']), "\n"; }
    if ($u !== 113) { \Mbi\Acces\Portee::preter($u, []); }
}
