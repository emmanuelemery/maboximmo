<?php
declare(strict_types=1);
$R = dirname(__DIR__) . '/nouveau';
spl_autoload_register(static function (string $c) use ($R): void { if (str_starts_with($c, 'Mbi' . chr(92))) { $p = $R . '/src/' . str_replace(chr(92), '/', substr($c, 4)) . '.php'; if (is_file($p)) { require_once $p; } } });
use Mbi\Depot\{Analyses, EtatAnalyse};
Analyses::noter(6380, 'Z', ['nom' => 'a', 'taille' => 1, 'modifie' => 'x', 'verdict' => 'confirme', 'statut' => 'a_valider', 'type' => 'bail', 'date' => null, 'famille' => 'proprietaire', 'au_chemin' => true, 'relu' => true]);
EtatAnalyse::ecrire(6380, ['etat' => 'fini', 'par' => 'X', 'lus' => 3]);
$c = Analyses::compteurs();
echo ($c === [6380 => 1] ? '  ok  ' : '  KO  '), 'la liste des propriétaires ignore les fichiers d’état : ', json_encode($c), "\n";
