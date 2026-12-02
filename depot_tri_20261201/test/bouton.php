<?php
// Le bouton « Lancer l'analyse du dossier » et « Pas dans le OneDrive », de bout en bout sur la copie temporaire : COMPTE=6380 php bouton.php
// (rien en GED ; la tâche de fond lance VRAIMENT l'analyse Claude dans la copie : un appel payant, plafonné)
declare(strict_types=1);
$R = dirname(__DIR__) . '/nouveau';
spl_autoload_register(static function (string $c) use ($R): void {
    if (str_starts_with($c, 'Mbi' . chr(92))) { $p = $R . '/src/' . str_replace(chr(92), '/', substr($c, 4)) . '.php'; if (is_file($p)) { require_once $p; } }
});
use Mbi\Acces\Identite;
use Mbi\Depot\{Absences, AnalyseClaude, Controleur, EtatAnalyse, Groupe, Page};
use Mbi\Ui\PiecesGestionVue;
$ok = $ko = 0;
$v = static function (string $nom, bool $b) use (&$ok, &$ko): void { $b ? $ok++ : $ko++; echo ($b ? '  ok  ' : '  KO  ') . $nom . "\n"; };
$appel = static function (string $m, array $args): array {
    ob_start(); $err = null; $avant = error_reporting(E_ALL & ~E_WARNING);   // les en-têtes HTTP n'existent pas en ligne de commande
    try { $r = new ReflectionMethod(Controleur::class, $m); $r->setAccessible(true); $r->invoke(null, ...$args); } catch (\Throwable $e) { $err = $e->getMessage(); }
    $o = (string) ob_get_clean(); error_reporting($avant);
    if ($err !== null || json_decode($o, true) === null) { echo '   [appel ', $m, '] erreur=', $err ?? '-', ' sortie=', substr($o, 0, 300), "
"; }
    return [json_decode($o, true), $err];
};
$moi = new Identite(113);
$membre = ['id' => 113, 'nom' => 'Essai Claude', 'referent' => true];
$compte = (int) getenv('COMPTE');
$p = Controleur::proprietaire($moi, $compte);
$d = $p['donnees'];
$pi = AnalyseClaude::pieces($d, []);
$x = $pi['P2'] ?? reset($pi);
echo "— « Pas dans le OneDrive » sur : {$x['famille']} {$x['entite']} · {$x['libelle']} —\n";
$rendre = static function (array $abs) use ($d): DOMXPath {
    $html = PiecesGestionVue::entitesParBien($d, [], Groupe::offres($d), [], $abs);
    $dom = new DOMDocument(); @$dom->loadHTML('<?xml encoding="utf-8"?><div>' . $html . '</div>');
    return new DOMXPath($dom);
};
$n0 = $rendre([])->query('//*[contains(@class,"dp-abs-go")]')->length;
$v("un bouton par pièce manquante comptée ($n0), aucun « Annuler »", $n0 > 0 && $rendre([])->query('//*[contains(@class,"dp-abs-non")]')->length === 0);
[$j, $e] = $appel('absent', [$membre, $moi, ['compte' => (string) $compte, 'famille' => $x['famille'], 'cle' => $x['cle'], 'id' => (string) $x['id'], 'action' => 'marquer']]);
$v('marquer : accepté', ($j['ok'] ?? false) === true && $e === null);
$abs = Absences::deLaFiche(array_map('intval', $d['comptes'] ?? [$compte]));
$v('enregistré avec qui et quand', isset($abs[Absences::cle($x['famille'], $x['id'], $x['cle'])]['par']) && $abs[Absences::cle($x['famille'], $x['id'], $x['cle'])]['par'] === 'Essai Claude');
$xp = $rendre($abs);
$v('la fiche montre « Annuler » et le bouton en pointillé', $xp->query('//*[contains(@class,"dp-abs-non")]')->length === 1 && $xp->query('//button[contains(@class,"absente")]')->length >= 1 && $xp->query('//*[contains(@class,"dp-abs-go")]')->length === $n0 - 1);
$v('l\'analyse ne demande plus cette pièce', !array_key_exists('P' . array_search($x, $pi, true), AnalyseClaude::pieces($d, $abs)) && count(AnalyseClaude::pieces($d, $abs)) === count($pi) - 1);
[$j, $e] = $appel('absent', [$membre, $moi, ['compte' => (string) $compte, 'famille' => $x['famille'], 'cle' => $x['cle'], 'id' => '999999999', 'action' => 'marquer']]);
$v('un objet qui n\'est pas à ce propriétaire : refusé', $e !== null && strpos($e, 'n’appartient pas') !== false);
[$j, $e] = $appel('absent', [$membre, $moi, ['compte' => (string) $compte, 'famille' => $x['famille'], 'cle' => $x['cle'], 'id' => (string) $x['id'], 'action' => 'annuler']]);
$v('annuler : la pièce est de nouveau demandée', ($j['ok'] ?? false) === true && Absences::deLaFiche(array_map('intval', $d['comptes'] ?? [$compte])) === [] && $rendre([])->query('//*[contains(@class,"dp-abs-go")]')->length === $n0);

echo "— le bouton d'analyse —\n";
$m = new ReflectionMethod(Page::class, 'blocAnalyse'); $m->setAccessible(true);
$h = $m->invoke(null, $compte, null);
$v('le bloc est en tête de la carte : un bouton et une zone d\'état', str_contains($h, 'class="dp-ok dp-an-go"') && str_contains($h, 'dp-an-etat') && !str_contains($h, 'disabled'));
$v('en cours : le bouton est grisé', str_contains($m->invoke(null, $compte, ['etat' => 'en_cours', 'phase' => 'x']), 'disabled'));
echo '   textes : ', Page::texteAnalyse(['etat' => 'fini', 'fin' => time(), 'par' => 'Essai', 'lus' => 6, 'confirmes' => 3, 'a_verifier' => 2, 'dates' => 5, 'cout' => 0.17, 'plafond_atteint' => false, 'echecs' => 0]), "\n";
echo '            ', Page::texteAnalyse(['etat' => 'en_cours', 'par' => 'Essai', 'phase' => 'Lecture de 2 / 6 : BAIL.pdf']), "\n";
[$j, $e] = $appel('analyser', [$membre, $moi, ['compte' => (string) $compte]]);
$v('lancer : accepté, état « en cours »', $e === null && ($j['etat'] ?? '') === 'en_cours');
[$j2, $e2] = $appel('analyser', [$membre, $moi, ['compte' => (string) $compte]]);
$v('un second clic ne relance rien (déjà en cours)', $e2 === null && ($j2['etat'] ?? '') === 'en_cours');
$vus = [];
$fin = time() + 420;
do {
    sleep(5);
    [$j, ] = $appel('analyseEtat', [$moi, ['compte' => (string) $compte]]);
    if (!in_array($j['texte'] ?? '', $vus, true)) { $vus[] = $j['texte'] ?? ''; echo '   · ', $j['texte'] ?? '', "\n"; }
} while (($j['etat'] ?? '') === 'en_cours' && time() < $fin);
$v('l\'analyse s\'est terminée', ($j['etat'] ?? '') === 'fini');
$e = EtatAnalyse::lire($compte);
$v('le bilan est conservé (documents lus, coût)', ($e['lus'] ?? 0) > 0 && ($e['cout'] ?? 0) > 0 && ($e['par'] ?? '') === 'Essai Claude');
$prop = new ReflectionMethod(Controleur::class, 'propositionsDe'); $prop->setAccessible(true);
$l = $prop->invoke(null, $d, $compte);
echo '   propositions affichées : ', count($l), "\n";
foreach ($l as $it) { echo sprintf("      %-9s %s -> %s | %s | %s\n", $it['verdict'], $it['piece'], $it['cible'], $it['nom'], $it['date'] ?? '—'); }
echo "\n$ok ok, $ko KO\n";
