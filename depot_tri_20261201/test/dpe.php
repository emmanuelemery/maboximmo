<?php
// Analyse réelle avec le code corrigé, dans la copie temporaire (rien en GED, rien sur la page), puis rendu de la fiche pour vérifier la place des propositions.
declare(strict_types=1);
$R = dirname(__DIR__) . '/nouveau';
spl_autoload_register(static function (string $c) use ($R): void {
    if (str_starts_with($c, 'Mbi' . chr(92))) { $p = $R . '/src/' . str_replace(chr(92), '/', substr($c, 4)) . '.php'; if (is_file($p)) { require_once $p; } }
});
use Mbi\Acces\Identite;
use Mbi\Depot\{Analyseur, Analyses, Candidats, Confirmation, Controleur, Page, Groupe};
use Mbi\Ui\PiecesGestionVue;
$moi = new Identite(113);
foreach ([6380] as $compte) {
    $p = Controleur::proprietaire($moi, $compte);
    $d = Controleur::dossierDe($moi, $compte);
    if ($p === null || $d === null) { echo "$compte : fiche ou dossier non trouvé\n"; continue; }
    $b = Analyseur::proprietaire($compte, $p['donnees'], $d['id'], ['emery'], false, static fn (): bool => true);
    $l = array_filter(Analyses::lire($compte), static fn (array $x): bool => $x['statut'] === 'a_valider' && Confirmation::refusLigne($x) === null && Candidats::encoreAttendue($p['donnees'], $x));
    echo "\n## $compte ", $p['donnees']['proprietaire']['nom'], ' : ', $b['fichiers'], ' fichiers, ', count($l), " propositions affichées\n";
    foreach ($l as $x) { echo '   ', $x['verdict'], ' | ', $x['famille'], '.', $x['piece_cle'], ' -> ', $x['cible'], ' | ', $x['nom'], "\n"; }
    foreach (Analyses::lire($compte) as $y) { if (str_contains($y['nom'], 'DPE')) { echo json_encode(array_diff_key($y, ['le' => 1]), JSON_UNESCAPED_UNICODE), PHP_EOL; } }
    $m = new ReflectionMethod(Page::class, 'propositions'); $m->setAccessible(true);
    $html = PiecesGestionVue::entitesParBien($p['donnees'], [], Groupe::offres($p['donnees']), $m->invoke(null, $compte, $l));
    $dom = new DOMDocument(); @$dom->loadHTML('<?xml encoding="utf-8"?><div>' . $html . '</div>'); $x = new DOMXPath($dom);
    $dans = $x->query('//*[contains(concat(" ",@class," ")," pg-ent ")]//*[contains(concat(" ",@class," ")," dp-pl ")]')->length;
    echo '   cartes à l’écran : ', $x->query('//*[@class="dp-pl"]')->length, ' dont dans une fiche : ', $dans, "\n";
}
