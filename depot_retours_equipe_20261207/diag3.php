<?php
declare(strict_types=1);
spl_autoload_register(static function (string $c): void {
    if (str_starts_with($c, 'Mbi\\')) { $p = '/var/www/html/src/' . str_replace('\\', '/', substr($c, 4)) . '.php'; if (is_file($p)) require_once $p; }
});
$moi = new \Mbi\Acces\Identite(113);
$types = ['mandat' => ['mandat_gestion'], 'rib' => ['rib'], 'titre' => ['acte_propriete'], 'tf' => ['taxe_fonciere', 'taxe_fonciere_avis_detail', 'taxe_fonciere_avis_sans_detail', 'taxe_fonciere_feuillet']];
$vus = []; $n = 0;
$stat = [];
foreach (\Mbi\Depot\Controleur::agences($moi) as $a) {
    foreach (\Mbi\Ged\Remplissage::liste($moi, 'proprietaire', (int) $a['id']) as $l) {
        if (preg_match('/compte=(\d+)/', (string) $l['url'], $m) !== 1) continue;
        $c = (int) $m[1];
        if (isset($vus[$c]) || isset(\Mbi\Depot\Reglages::RETIRES[$c])) continue;
        $p = \Mbi\Depot\Controleur::proprietaire($moi, $c);
        if ($p === null) continue;
        $d = $p['donnees'];
        foreach ($d['comptes'] as $id) $vus[$id] = true;
        if (!empty($d['fin'])) continue;
        $n++;
        $comptes = array_map('intval', $d['comptes']);
        $imms = array_map(static fn ($i) => (int) $i['ancres']['IMMEUBLE'], $d['immeubles']);
        $biens = array_map(static fn ($i) => (int) $i['ancres']['BIEN'], $d['biens']);
        // documents des types, sur ces objets, quelle que soit la forme
        foreach ($types as $k => $codes) {
            $docsM = \Mbi\Ged\Liste::parmi($moi, 'documents', 'id_mandant', $comptes, static fn ($cr) => $cr->dans('type_code', $codes));
            $docsI = $imms ? \Mbi\Ged\Liste::parmi($moi, 'documents', 'id_immeuble', $imms, static fn ($cr) => $cr->dans('type_code', $codes)) : [];
            $docsB = $biens ? \Mbi\Ged\Liste::parmi($moi, 'documents', 'id_bien', $biens, static fn ($cr) => $cr->dans('type_code', $codes)) : [];
            $nb = count($docsM) + count($docsI) + count($docsB);
            // état affiché
            $etats = [];
            $blocs = $k === 'mandat' || $k === 'rib' ? [$d['proprietaire']] : ($k === 'titre' ? $d['immeubles'] : $d['biens']);
            foreach ($blocs as $b) foreach ($b['pieces'] as $x) if ($x['cle'] === ($k === 'mandat' ? 'mandat' : ($k === 'rib' ? 'rib' : ($k === 'titre' ? 'titre' : 'tf')))) $etats[] = $x['etat'];
            $vert = count(array_filter($etats, fn ($e) => $e === 'valides'));
            $stat[$k]['owners'] = ($stat[$k]['owners'] ?? 0) + 1;
            if ($nb > 0) $stat[$k]['avec_docs'] = ($stat[$k]['avec_docs'] ?? 0) + 1;
            if ($vert > 0) $stat[$k]['avec_vert'] = ($stat[$k]['avec_vert'] ?? 0) + 1;
            if ($nb > 0 && $vert === 0) { $stat[$k]['docs_sans_vert'] = ($stat[$k]['docs_sans_vert'] ?? 0) + 1; echo "$k $c ", $d['proprietaire']['nom'], " docs=$nb (M" . count($docsM) . " I" . count($docsI) . " B" . count($docsB) . ") etats=", implode(',', $etats), "\n"; }
        }
    }
}
echo "owners $n\n"; print_r($stat);
