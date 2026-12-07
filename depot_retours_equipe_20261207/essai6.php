<?php
declare(strict_types=1);
putenv('MBI_DEPOT_REGISTRE=/tmp/regessai');
spl_autoload_register(static function (string $c): void {
    if (str_starts_with($c, 'Mbi\\')) { $p = '/tmp/srcnew/' . str_replace('\\', '/', substr($c, 4)) . '.php'; if (is_file($p)) require_once $p; }
});
use Mbi\Depot\{Controleur, Locataires, Statuts};
$u = 167;
\Mbi\Acces\Portee::preter($u, [5, 6], \Mbi\Depot\Reglages::METIERS_PRETES);
$moi = new \Mbi\Acces\Identite($u);
$f = static function (string $t) use ($moi) {
    $d = Controleur::proprietaire($moi, 6442)['donnees'];
    echo "--- $t : ", $d['valides'], "/", $d['attendues'], " ", $d['pct'], "%\n";
    foreach ($d['personnes'] as $p) echo "   pers ", $p['nom'], ' ', $p['famille'], ' ', $p['valides'], '/', $p['attendues'], ' ', $p['sous_titre'], "\n";
    foreach ($d['biens'] as $b) echo "   lot ", $b['nom'], ' locations=', count($b['locations']), ' retires=', count($b['retires'] ?? []), ' ajoutes=', $b['ajoutes'] ?? 0, ' a_confirmer=', $b['a_confirmer'] ?? '-', "\n";
    return $d;
};
$d = $f('avant');
// retirer BUSSIERE
$bu = null;
foreach ($d['biens'] as $b) foreach ($b['locataires'] as $l) if (str_contains($l['nom'], 'BUSSIERE')) $bu = [$l, $b];
Locataires::retirer((int) $bu[0]['ancres']['OCCUPATION'], (int) $bu[0]['ancres']['TIERS'], (int) $bu[1]['ancres']['BIEN'], 6442, $bu[0]['nom'], 'essai');
$d = $f('BUSSIERE retirée');
$id = Locataires::ajouter((int) $bu[1]['ancres']['BIEN'], 6442, 'DUPONT Alice', 'nouveau', 0, 'essai');
$d = $f('Alice ajoutée');
// statut pas à jour sur le dossier de FLATTOT, pas nécessaire sur RIB propriétaire
$mand = 6442;
Statuts::poser(6442, Statuts::cle('proprietaire', 6442, 'rib'), 'inutile', 'essai');
Statuts::poser(6442, Statuts::cle('proprietaire', 6442, 'identite'), 'possession', 'essai');
$d = $f('statuts rib inutile + identité possession');
foreach ($d['proprietaire']['pieces'] as $x) echo "   prop ", $x['cle'], ' ', $x['etat'], ' compte=', var_export($x['compte'], true), "\n";
$h = \Mbi\Ui\PiecesGestionVue::entitesParBien($d, [], [], [], [], true);
echo "html ", strlen($h), ' retire=', substr_count($h, 'dp-retire'), ' locataire_ajoute=', substr_count($h, 'locataire_ajoute'), ' ajout=', substr_count($h, 'data-ajout'), "\n";
echo "objetDuProprietaire ajout: ", var_export(Controleur::objetDuProprietaire($d, 'locataire_ajoute', 'dossier', $id), true), "\n";
\Mbi\Acces\Portee::preter($u, []);
