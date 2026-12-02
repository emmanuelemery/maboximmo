<?php
// Rend la VRAIE page de dépôt d'un propriétaire (HTML complet) avec des propositions de Claude simulées, pour la regarder à l'écran. COMPTE=6380 php rendu.php > page.html
declare(strict_types=1);
$R = dirname(__DIR__) . '/nouveau';
spl_autoload_register(static function (string $c) use ($R): void {
    if (str_starts_with($c, 'Mbi' . chr(92))) { $p = $R . '/src/' . str_replace(chr(92), '/', substr($c, 4)) . '.php'; if (is_file($p)) { require_once $p; } }
});
use Mbi\Acces\Identite;
use Mbi\Depot\{Absences, AnalyseClaude, Analyses, Controleur, EtatAnalyse};
$moi = new Identite(113);
$compte = (int) getenv('COMPTE');
$p = Controleur::proprietaire($moi, $compte);
$d = $p['donnees'];
$pi = AnalyseClaude::pieces($d, []);
$par = static function (string $cle, string $entite) use ($pi): array { foreach ($pi as $c => $x) { if ($x['cle'] === $cle && str_contains($x['entite'], $entite)) { return [$c, $x]; } } throw new \RuntimeException("$cle $entite"); };
$rep = [
    ['MANDAT PETIT MARIE.pdf', 'mandat', 'PETIT', ['type_document' => 'mandat_gestion', 'certitude' => 'sure', 'noms_lus' => ['Madame PETIT Marie'], 'date' => '2017-08-07', 'nature_date' => 'signature', 'ou_date' => 'page 8, « A RIOM le 07/08/2017 »', 'raison' => 'Mandat de gérance signé par Madame PETIT Marie et le mandataire.']],
    ['BAIL CANONNE.pdf', 'bail', 'CANONNE', ['type_document' => 'bail', 'certitude' => 'sure', 'noms_lus' => ['CANONNE Thierry'], 'date' => '2017-08-23', 'nature_date' => 'signature', 'ou_date' => 'page 6', 'raison' => 'Bail signé pour le 62 avenue des Champs d’Ojardias.']],
    ['ATTEST ASSURANCE LOC CANONNE_PETIT.pdf', 'assurance', 'CANONNE', ['type_document' => 'attestation_assurance', 'certitude' => 'sure', 'noms_lus' => ['Cannone Philippe'], 'date' => '2021-03-08', 'nature_date' => 'etablissement', 'ou_date' => 'page 1', 'raison' => 'Attestation AXA, l’assuré désigné est « Cannone Philippe » (prénom différent).']],
];
foreach ($rep as $i => [$nom, $cle, $qui, $o]) {
    [$code, $x] = $par($cle, $qui);
    $f = ['id' => 'ESSAI' . $i, 'name' => $nom, 'taille' => 100000 + $i, 'modifie' => '2025-01-01T00:00:00Z', 'genre' => 'pdf', 'chemin' => $x['famille'] === 'locataire' ? 'LOCATAIRES/CANONNE' : 'PROPRIETAIRE'];
    Analyses::noter($compte, $f['id'], AnalyseClaude::ligne($f, $o + ['piece' => $code], $pi, [$code], 'claude-sonnet-5-5'));
}
[$c2, $x2] = $par('rib', 'PETIT');
Absences::marquer($compte, Absences::cle($x2['famille'], $x2['id'], $x2['cle']), 'Mélissa');
EtatAnalyse::ecrire($compte, ['etat' => 'fini', 'par' => 'Mélissa', 'debut' => time() - 50, 'fin' => time() - 4, 'lus' => 6, 'confirmes' => 3, 'a_verifier' => 2, 'dates' => 5, 'cout' => 0.17, 'plafond_atteint' => false, 'echecs' => 0]);
$_SESSION = [];
$membre = ['id' => 113, 'nom' => 'Mélissa', 'referent' => true];
$m = new ReflectionMethod(Controleur::class, 'page'); $m->setAccessible(true);
ob_start();
$avant = error_reporting(E_ALL & ~E_WARNING);
$m->invoke(null, ['id' => 113, 'impersonating' => false, 'depot_code' => null], $membre, $moi, $compte);
error_reporting($avant);
echo ob_get_clean();
