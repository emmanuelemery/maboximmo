<?php
declare(strict_types=1);
// Le repérage corrigé : ce qui doit être proposé, et surtout ce qui ne doit PAS l'être. php test/test_tri.php (aucune base, aucun réseau)
$base = dirname(__DIR__);
spl_autoload_register(static function (string $c) use ($base): void {
    $rel = '/src/' . str_replace(chr(92), '/', substr($c, 4)) . '.php';
    foreach ([$base . '/nouveau' . $rel, $base . '/original' . $rel] as $p) {
        if (is_file($p)) { require_once $p; return; }
    }
});

use Mbi\Depot\Candidats;
use Mbi\Depot\Confirmation;
use Mbi\Ged\PiecesAuto;

$ok = $ko = 0;
$verifier = static function (string $nom, bool $v) use (&$ok, &$ko): void { $v ? $ok++ : $ko++; echo ($v ? '  ok  ' : '  KO  ') . $nom . "\n"; };
$p = static fn (string $cle, string $etat = 'manquantes'): array => ['cle' => $cle, 'libelle' => $cle, 'compte' => true, 'etat' => $etat];
$fiche = [
    'proprietaire' => ['famille' => 'proprietaire', 'nom' => 'Monsieur DUBOISSET Etienne', 'sous_titre' => 'Propriétaire', 'ancres' => ['MANDANT' => 1], 'pieces' => [$p('mandat'), $p('identite')]],
    'immeubles' => [],
    'biens' => [['famille' => 'lot', 'local' => true, 'nom' => 'Appart. T2', 'sous_titre' => '6 LEPETIT', 'ancres' => ['BIEN' => 2], 'pieces' => [$p('photos'), $p('dpe')],
        'locataires' => [['famille' => 'locataire', 'nom' => 'ONEGINA Viktoriya', 'sous_titre' => 'Locataire', 'ancres' => ['TIERS' => 3, 'OCCUPATION' => 4], 'pieces' => [$p('bail'), $p('edl'), $p('identite')]]]]],
];
$piece = static fn (?array $c): string => $c === null ? '-' : implode(',', array_map(static fn (array $x): string => $x['famille'] . '.' . $x['piece_cle'], $c['cibles']));
$ici = 'LOCATAIRES/EN COURS/ONEGINA';
$ancien = 'LOCATAIRES/ARCHIVE/BOHAC BAIL';

echo "— les 5 pièces —\n";
$verifier('mandat', $piece(Candidats::pour($fiche, 'MANDAT DUBOISSET.pdf', 'PROPRIETAIRE')) === 'proprietaire.mandat');
$verifier('bail du locataire en place', $piece(Candidats::pour($fiche, 'BAIL.pdf', $ici)) === 'locataire.bail');
$verifier('EDLE reconnu', $piece(Candidats::pour($fiche, 'EDLE.pdf', $ici)) === 'locataire.edl');
$verifier('passeport : propriétaire ET locataire', $piece(Candidats::pour($fiche, 'Victoriya_Onegina_passeport_.jpg', $ici . '/DOSSIER')) === 'proprietaire.identite,locataire.identite');
$ph = Candidats::pour($fiche, 'IMG_4569.JPG', 'PHOTOS');
$verifier('photo du dossier PHOTOS, sans lecture', $piece($ph) === 'lot.photos' && !empty($ph['sans_lecture']));

echo "— ce qui ne doit pas être proposé —\n";
$verifier('copie de photo', Candidats::pour($fiche, 'IMG_4569 (Copier).JPG', 'PHOTOS') === null);
$verifier('photo hors du dossier PHOTOS', Candidats::pour($fiche, 'SDC12037.JPG', 'PROPRIETAIRE/photos etat appart') === null);
$deux = $fiche; $deux['biens'][] = ['famille' => 'lot', 'local' => true, 'nom' => 'Studio', 'sous_titre' => '', 'ancres' => ['BIEN' => 9], 'pieces' => [$p('photos')], 'locataires' => []];
$verifier('photos avec deux logements', Candidats::pour($deux, 'IMG_4569.JPG', 'PHOTOS') === null);
$verifier('bail d’un ancien locataire', Candidats::pour($fiche, 'bail bohac.pdf', $ancien) === null);
$verifier('caution d’un ancien', Candidats::pour($fiche, 'EDL BOHAC.pdf', $ancien) === null);
$verifier('diagnostic dans un dossier d’archives : le lot reste proposé', $piece(Candidats::pour($fiche, 'DPE.pdf', 'ARCHIVE')) === 'lot.dpe');
foreach (['EDLS GUILLAUMONT.pdf', 'EDL S LACHENAL.pdf', 'Etat des lieux de sortie.pdf'] as $n) {
    $verifier("sortie : $n", PiecesAuto::deviner($n) === null);
}
$verifier('sortie ET entrée dans le nom : gardé', PiecesAuto::deviner('EDL sortie Bohac entree Cvetek.pdf') !== null);
foreach (['EDL ENTREE.pdf', 'edl.pdf', 'Etat des lieux.pdf'] as $n) {
    $verifier("entrée : $n", (PiecesAuto::deviner($n)[1] ?? null) === 'edl');
}

echo "— la lecture —\n";
$texte = 'contrat de location bail d habitation entre le bailleur et Monsieur BOHAC Daniel pour le logement situé à Clermont Ferrand';
$j = Confirmation::juger('bail', $texte, Candidats::pour($fiche, 'BAIL.pdf', 'DIVERS')['cibles'], ['emery']);
$verifier('bail sans le nom attendu, ni dedans ni sur le dossier : refusé', $j['verdict'] === 'non');
$j = Confirmation::juger('bail', $texte, Candidats::pour($fiche, 'BAIL.pdf', $ici)['cibles'], ['emery']);
$verifier('dossier au nom du locataire : à vérifier', $j['verdict'] === 'a_verifier' && $j['cible'] === 'locataire:4' || $j['verdict'] === 'a_verifier' && str_starts_with((string) $j['cible'], 'locataire:'));
$j = Confirmation::juger('bail', 'contrat de location consenti à Madame ONEGINA Viktoriya pour un logement meublé à Clermont', Candidats::pour($fiche, 'BAIL.pdf', 'DIVERS')['cibles'], ['emery']);
$verifier('nom dans le document : confirmé', $j['verdict'] === 'confirme');
$cni = Candidats::pour($fiche, 'passeport.jpg', 'DIVERS')['cibles'];
$j = Confirmation::juger('cni', 'PASSPORT UKRAINE surname ONEGINA given names VIKTORIYA nationality ukrainian', $cni, ['emery']);
$verifier('passeport : attribué au locataire nommé', $j['verdict'] === 'confirme' && str_starts_with((string) $j['cible'], 'locataire:'));
$j = Confirmation::juger('cni', 'PASSPORT UKRAINE surname BOHAC given names DANIEL nationality ukrainian', $cni, ['emery']);
$verifier('passeport d’un inconnu : refusé', $j['verdict'] === 'non');

echo "\n$ok ok, $ko KO\n";
exit($ko === 0 ? 0 : 1);
