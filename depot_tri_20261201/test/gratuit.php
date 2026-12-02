<?php
// Deux analyses de suite du même propriétaire : la seconde doit être GRATUITE (aucun appel à l'IA). COMPTE=6380
declare(strict_types=1);
$R = dirname(__DIR__) . '/nouveau';
spl_autoload_register(static function (string $c) use ($R): void { if (str_starts_with($c, 'Mbi' . chr(92))) { $p = $R . '/src/' . str_replace(chr(92), '/', substr($c, 4)) . '.php'; if (is_file($p)) { require_once $p; } } });
use Mbi\Acces\Identite; use Mbi\Depot\{AnalyseClaude, Controleur, Page};
set_time_limit(0);
$moi = new Identite(113); $compte = (int) getenv('COMPTE');
$p = Controleur::proprietaire($moi, $compte); $d = Controleur::dossierDe($moi, $compte);
foreach ([1, 2, 3] as $n) {
    $b = AnalyseClaude::proprietaire($compte, $p['donnees'], $d['id'], AnalyseClaude::MODELE, 1.0, static fn (): bool => true);
    echo "analyse $n : lus {$b['lus']}, déjà lus {$b['deja']}, repérage mémorisé : ", empty($b['reperage_memorise']) ? 'non' : 'oui', ', coût ', round($b['cout'], 4), " $, durée {$b['duree']} s\n";
    echo '   texte : ', Page::texteAnalyse(['etat' => 'fini', 'fin' => time(), 'debut' => time() - $b['duree']] + $b), "\n";
}
echo '   chrono : ', Page::duree(7), ' | ', Page::duree(75), ' | ', Page::duree(600), "\n";
