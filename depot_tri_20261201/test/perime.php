<?php
// Un DPE périmé est proposé avec « Périmé : à mettre à jour », dans sa fiche. COMPTE=6380
declare(strict_types=1);
$R = dirname(__DIR__) . '/nouveau';
spl_autoload_register(static function (string $c) use ($R): void { if (str_starts_with($c, 'Mbi' . chr(92))) { $p = $R . '/src/' . str_replace(chr(92), '/', substr($c, 4)) . '.php'; if (is_file($p)) { require_once $p; } } });
use Mbi\Acces\Identite; use Mbi\Depot\{AnalyseClaude, Analyses, Controleur};
$moi = new Identite(113); $compte = (int) getenv('COMPTE');
$d = Controleur::proprietaire($moi, $compte)['donnees'];
$pi = AnalyseClaude::pieces($d, []);
$code = array_keys(array_filter($pi, static fn (array $x): bool => $x['cle'] === 'dpe'))[0];
$f = ['id' => 'P1', 'name' => 'DPE PETIT 2024.pdf', 'taille' => 5001, 'modifie' => 'x', 'genre' => 'pdf', 'chemin' => 'DIAG'];
$l = AnalyseClaude::ligne($f, ['type_document' => 'diagnostic_dpe', 'piece' => $code, 'certitude' => 'sure', 'adresse_lue' => '62 avenue Champs d Ojardias Riom', 'date' => '2014-04-28'], $pi, [$code], 'm');
Analyses::noter($compte, 'P1', $l);
// et une lecture d'AVANT (même fichier vu comme refusé)
$l2 = $l; $l2['statut'] = 'non_confirme'; $l2['nom'] = 'DPE BIS.pdf';
Analyses::noter($compte, 'P2', ['taille' => 5002] + $l2);
$pr = new ReflectionMethod(Controleur::class, 'propositionsDe'); $pr->setAccessible(true);
$props = $pr->invoke(null, $d, $compte);
echo 'propositions : ', count($props), ' (', implode(' | ', array_map(static fn (array $x): string => $x['nom'], $props)), ")\n";
$ec = new ReflectionMethod(Controleur::class, 'ecartesDe'); $ec->setAccessible(true);
echo 'non proposés : ', count($ec->invoke(null, $d, $compte)), "\n";
$_SESSION = []; $membre = ['id' => 113, 'nom' => 'M', 'referent' => true];
$mp = new ReflectionMethod(Controleur::class, 'page'); $mp->setAccessible(true);
ob_start(); $av = error_reporting(E_ALL & ~E_WARNING); $mp->invoke(null, ['id' => 113, 'impersonating' => false, 'depot_code' => null], $membre, $moi, $compte); error_reporting($av); $h = ob_get_clean();
$dom = new DOMDocument(); @$dom->loadHTML('<?xml encoding="utf-8"?>' . $h); $x = new DOMXPath($dom);
echo 'badges « Périmé » dans une fiche : ', $x->query('//*[contains(@class,"pg-ent")]//*[contains(@class,"perime")]')->length, ' · boutons Valider : ', $x->query('//*[contains(@class,"pg-ent")]//*[contains(@class,"dp-valider")]')->length, "\n";
echo 'titre : ', trim($x->query('//*[contains(@class,"dp-prop")]/strong')->item(0)?->textContent ?? '-'), "\n";
