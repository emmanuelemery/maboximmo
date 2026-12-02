<?php
// Les documents trouvés mais écartés, dans la fiche. COMPTE=6380 (copie temporaire, appel à l'IA : aucun)
declare(strict_types=1);
$R = dirname(__DIR__) . '/nouveau';
spl_autoload_register(static function (string $c) use ($R): void { if (str_starts_with($c, 'Mbi' . chr(92))) { $p = $R . '/src/' . str_replace(chr(92), '/', substr($c, 4)) . '.php'; if (is_file($p)) { require_once $p; } } });
use Mbi\Acces\Identite; use Mbi\Depot\{AnalyseClaude, Analyses, Controleur};
$moi = new Identite(113); $compte = (int) getenv('COMPTE');
$d = Controleur::proprietaire($moi, $compte)['donnees'];
$pi = AnalyseClaude::pieces($d, []);
$code = array_keys(array_filter($pi, static fn (array $x): bool => $x['cle'] === 'dpe'))[0];
$f = ['id' => 'E1', 'name' => 'DPE PETIT 2024.pdf', 'taille' => 5001, 'modifie' => 'x', 'genre' => 'pdf', 'chemin' => 'DIAG'];
Analyses::noter($compte, 'E1', AnalyseClaude::ligne($f, ['type_document' => 'diagnostic_dpe', 'piece' => $code, 'certitude' => 'sure', 'adresse_lue' => '62 avenue Champs d Ojardias Riom', 'date' => '2014-04-28', 'raison' => 'DPE établi en 2014.'], $pi, [$code], 'm'));
$f2 = ['id' => 'E2', 'name' => 'PAGE DE GARDE.pdf', 'taille' => 5002, 'modifie' => 'x', 'genre' => 'pdf', 'chemin' => 'X'];
Analyses::noter($compte, 'E2', AnalyseClaude::ligne($f2, ['type_document' => 'dpe', 'piece' => $code, 'certitude' => 'non'], $pi, [$code], 'm'));
$m = new ReflectionMethod(Controleur::class, 'ecartesDe'); $m->setAccessible(true);
$e = $m->invoke(null, $d, $compte);
echo 'écartés : ', count($e), ' -> ', implode(' | ', array_map(static fn (array $x): string => $x['nom'] . ' : ' . $x['pourquoi'], $e)), "\n";
$_SESSION = []; $membre = ['id' => 113, 'nom' => 'M', 'referent' => true];
$mp = new ReflectionMethod(Controleur::class, 'page'); $mp->setAccessible(true);
ob_start(); $av = error_reporting(E_ALL & ~E_WARNING); $mp->invoke(null, ['id' => 113, 'impersonating' => false, 'depot_code' => null], $membre, $moi, $compte); error_reporting($av); $h = ob_get_clean();
$dom = new DOMDocument(); @$dom->loadHTML('<?xml encoding="utf-8"?>' . $h); $x = new DOMXPath($dom);
echo 'cartes « écarté » à l\'écran : ', $x->query('//*[contains(@class,"dp-ec")]')->length, ' dont dans une fiche : ', $x->query('//*[contains(@class,"pg-ent")]//*[contains(@class,"dp-ec")]')->length, "\n";
echo 'boutons Valider sur ces cartes : ', $x->query('//*[contains(@class,"dp-ec")]//button')->length, "\n";
echo 'titre du cadre : ', trim($x->query('//*[contains(@class,"dp-ec")]/ancestor::div[contains(@class,"dp-prop")]/strong')->item(0)?->textContent ?? '-'), "\n";
echo 'page entière rendue : ', strlen($h) > 50000 ? 'oui' : 'non', "\n";
