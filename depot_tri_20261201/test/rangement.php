<?php
// Le rangement réel de 25 dossiers de propriétaires : NOMS seulement (aucun contenu lu).
declare(strict_types=1);
$R = dirname(__DIR__) . '/nouveau';
spl_autoload_register(static function (string $c) use ($R): void {
    if (str_starts_with($c, 'Mbi' . chr(92))) { $p = $R . '/src/' . str_replace(chr(92), '/', substr($c, 4)) . '.php'; if (is_file($p)) { require_once $p; } }
});
use Mbi\Acces\Identite;
use Mbi\Depot\{Analyseur, Candidats, Controleur};
use Mbi\Ged\PiecesAuto;
$moi = new Identite(113);
$agences = array_column(Controleur::agences($moi), 'id');
$comptes = [];
foreach (\Mbi\Ged\Liste::parmi($moi, 'mandants', 'id_agence', $agences) as $m) { if (($m['date_fin'] ?? null) === null) { $comptes[] = (int) $m['id']; } }
sort($comptes);
$pas = max(1, intdiv(count($comptes), 32));
$vus = []; $n = ['essayes' => 0, 'sans_dossier' => 0, 'etudies' => 0]; $niv1 = []; $traits = []; $tot = [];
$t0 = time();
for ($i = 0; $i < count($comptes) && $n['etudies'] < 25 && time() - $t0 < 420; $i += $pas) {
    $p = Controleur::proprietaire($moi, $comptes[$i]);
    if ($p === null || isset($vus[$id = (int) $p['donnees']['compte']['id']])) { continue; }
    $vus[$id] = 1; $n['essayes']++;
    $d = Controleur::dossierDe($moi, $id);
    if ($d === null) { $n['sans_dossier']++; continue; }
    $t = Analyseur::fichiers($d['id']);
    $n['etudies']++;
    $locs = []; foreach ($p['donnees']['biens'] as $b) { foreach ($b['locataires'] as $l) { $locs[] = $l['nom']; } }
    $premiers = []; $ancien = $encours = false; $dossierLoc = []; $cand = 0; $nb = count($t['liste']);
    foreach ($t['liste'] as $f) {
        $ch = (string) $f['chemin'];
        $premiers[$ch === '' ? '(racine)' : PiecesAuto::normaliser(explode('/', $ch)[0])] = 1;
        $ancien = $ancien || Candidats::dossierAncien($ch);
        $encours = $encours || preg_match('/en cours|actuel/', PiecesAuto::normaliser($ch)) === 1;
        foreach ($locs as $nom) { if (\Mbi\Depot\Confirmation::citee(['libelle' => $nom, 'lieu' => false], PiecesAuto::normaliser($ch), ['emery'])) { $dossierLoc[$nom] = 1; } }
        if (Candidats::pour($p['donnees'], (string) $f['name'], $ch) !== null) { $cand++; }
    }
    foreach (array_keys($premiers) as $k) { $niv1[$k] = ($niv1[$k] ?? 0) + 1; }
    $tot['fichiers'] = ($tot['fichiers'] ?? 0) + $nb; $tot['candidats'] = ($tot['candidats'] ?? 0) + $cand;
    $tot['locataires'] = ($tot['locataires'] ?? 0) + count($locs); $tot['locataires_avec_dossier'] = ($tot['locataires_avec_dossier'] ?? 0) + count($dossierLoc);
    $traits['avec dossier d’archives'] = ($traits['avec dossier d’archives'] ?? 0) + (int) $ancien;
    $traits['avec dossier « en cours »'] = ($traits['avec dossier « en cours »'] ?? 0) + (int) $encours;
    $traits['liste tronquée'] = ($traits['liste tronquée'] ?? 0) + (int) $t['tronque'];
    echo sprintf("%-6d fichiers %4d · candidats %3d · locataires en place %d, avec un dossier à leur nom %d · %s\n", $id, $nb, $cand, count($locs), count($dossierLoc), implode(', ', array_slice(array_keys($premiers), 0, 9)));
}
arsort($niv1);
echo 'comptes en gestion : ', count($comptes), "\n"; print_r($n); print_r(array_slice($niv1, 0, 16, true)); print_r($traits); print_r($tot); echo time() - $t0, " s\n";
