<?php
declare(strict_types=1);
// L'analyse par Claude, SANS appel à l'IA : ce que le code décide de la réponse (le code contrôle, Claude propose), les pièces demandées, « Pas dans le OneDrive ».
$base = dirname(__DIR__);
$R = getenv('NOUVEAU_DIR') ?: $base . '/nouveau';
spl_autoload_register(static function (string $c) use ($R, $base): void {
    $rel = '/src/' . str_replace(chr(92), '/', substr($c, 4)) . '.php';
    foreach ([$R . $rel, $base . '/original' . $rel] as $p) { if (is_file($p)) { require_once $p; return; } }
});
use Mbi\Depot\AnalyseClaude;
use Mbi\Depot\Absences;
$ok = $ko = 0;
$v = static function (string $nom, bool $b) use (&$ok, &$ko): void { $b ? $ok++ : $ko++; echo ($b ? '  ok  ' : '  KO  ') . $nom . "\n"; };
$p = static fn (string $cle, string $etat = 'manquantes', bool $compte = true): array => ['cle' => $cle, 'libelle' => $cle, 'compte' => $compte, 'etat' => $etat];
$fiche = [
    'proprietaire' => ['famille' => 'proprietaire', 'nom' => 'Monsieur DUBOISSET Etienne', 'sous_titre' => '', 'ancres' => ['MANDANT' => 1], 'pieces' => [$p('mandat'), $p('identite', 'valides'), $p('rib', 'manquantes', false)]],
    'immeubles' => [],
    'biens' => [['famille' => 'lot', 'local' => true, 'nom' => 'Appart. T2', 'sous_titre' => '6 LEPETIT', 'ancres' => ['BIEN' => 2], 'pieces' => [$p('photos'), $p('dpe'), $p('erp')],
        'locataires' => [['famille' => 'locataire', 'nom' => 'ONEGINA Viktoriya', 'sous_titre' => '', 'ancres' => ['TIERS' => 3, 'OCCUPATION' => 4], 'pieces' => [$p('bail'), $p('edl')]]]]],
];
echo "— les pièces demandées —\n";
$pi = AnalyseClaude::pieces($fiche, []);
$v('mandat, dpe, erp, bail, edl : 5 pièces (ni photos, ni validée, ni non comptée)', array_column($pi, 'cle') === ['mandat', 'dpe', 'erp', 'bail', 'edl']);
$abs = [Absences::cle('locataire', 4, 'bail') => ['par' => 'X', 'le' => date('c')]];
$v('« Pas dans le OneDrive » : le bail n’est plus demandé', !in_array('bail', array_column(AnalyseClaude::pieces($fiche, $abs), 'cle'), true));
$abs = [Absences::cle('lot', 2, 'diagnostics') => ['par' => 'X', 'le' => date('c')]];
$v('absence posée sur le groupe « diagnostics » : dpe et erp ne sont plus demandés', array_column(AnalyseClaude::pieces($fiche, $abs), 'cle') === ['mandat', 'bail', 'edl']);

echo "— la réponse de Claude, contrôlée —\n";
$f = ['name' => 'BAIL.pdf', 'taille' => 100000, 'modifie' => 'x', 'genre' => 'pdf', 'chemin' => 'LOCATAIRES/ONEGINA'];
$codes = array_keys($pi);   // P1 mandat, P2 dpe, P3 erp, P4 bail, P5 edl
$l = AnalyseClaude::ligne($f, ['type_document' => 'bail', 'piece' => 'P4', 'certitude' => 'sure', 'noms_lus' => ['Madame ONEGINA Viktoriya'], 'date' => '2022-03-05', 'nature_date' => 'signature', 'ou_date' => 'page 6', 'raison' => 'ok'], $pi, $codes, 'm');
$v('bail sûr, nom lu : confirmé, date reprise', $l['verdict'] === 'confirme' && $l['statut'] === 'a_valider' && $l['date'] === '2022-03-05' && $l['famille'] === 'locataire' && $l['id'] === 4 && $l['piece_cle'] === 'bail');
$l = AnalyseClaude::ligne($f, ['type_document' => 'bail', 'piece' => 'P4', 'certitude' => 'sure', 'noms_lus' => ['Monsieur BOHAC Daniel'], 'date' => null], $pi, $codes, 'm');
$v('nom du locataire absent du document : jamais « confirmé »', $l['verdict'] === 'a_verifier');
$v('… et le dossier au nom du locataire (au_chemin) le garde visible', $l['au_chemin'] === true);
$f2 = $f; $f2['chemin'] = 'DIVERS';
$l = AnalyseClaude::ligne($f2, ['type_document' => 'bail', 'piece' => 'P4', 'certitude' => 'probable', 'noms_lus' => [], 'date' => null], $pi, $codes, 'm');
$v('probable, sans nom ni dossier : à vérifier mais refusé à l’affichage (le locataire doit être nommé)', $l['verdict'] === 'a_verifier' && \Mbi\Depot\Confirmation::refusLigne($l) !== null);
$l = AnalyseClaude::ligne($f, ['type_document' => 'avenant_bail', 'piece' => 'P4', 'certitude' => 'sure', 'noms_lus' => ['ONEGINA'], 'date' => null], $pi, $codes, 'm');
$v('un avenant n’est pas le bail', $l['verdict'] === 'non' && $l['statut'] === 'non_confirme' && $l['piece_cle'] === null);
$l = AnalyseClaude::ligne($f, ['type_document' => 'bail', 'piece' => 'P99', 'certitude' => 'sure', 'noms_lus' => ['ONEGINA'], 'date' => null], $pi, $codes, 'm');
$v('une pièce qui n’est pas candidate est ignorée', $l['verdict'] === 'non' && $l['piece_cle'] === null);
$l = AnalyseClaude::ligne($f, ['type_document' => 'bail', 'piece' => 'P4', 'certitude' => 'non', 'noms_lus' => ['ONEGINA'], 'date' => null], $pi, $codes, 'm');
$v('certitude « non » : pas de proposition', $l['verdict'] === 'non' && $l['statut'] === 'non_confirme');
foreach (['2999-01-01' => 'dans le futur', '2022-02-31' => 'inexistante', '1850-01-01' => 'trop ancienne', 'mars 2022' => 'en lettres', '' => 'vide'] as $d => $why) {
    $l = AnalyseClaude::ligne($f, ['type_document' => 'bail', 'piece' => 'P4', 'certitude' => 'sure', 'noms_lus' => ['ONEGINA'], 'date' => $d], $pi, $codes, 'm');
    $v("date $why : vide", $l['date'] === null);
}
$l = AnalyseClaude::ligne(['name' => 'DPE.pdf', 'taille' => 1, 'modifie' => 'x', 'genre' => 'pdf', 'chemin' => 'DIAG'], ['type_document' => 'diagnostic_dpe', 'piece' => 'P2', 'certitude' => 'sure', 'noms_lus' => ['6 LEPETIT'], 'adresse_lue' => '6 rue Lepetit', 'date' => '2014-01-10'], $pi, $codes, 'm');
$v('DPE de 2014 : périmé mais PROPOSÉ (chargeable), signalé', $l['statut'] === 'a_valider' && \Mbi\Depot\Confirmation::perime('diagnostic_dpe', '2014-01-10') && in_array('PÉRIMÉ : à remplacer par un document plus récent', $l['raisons'], true));
$ancienne = ['statut' => 'non_confirme', 'ia' => true, 'verdict' => 'a_verifier', 'famille' => 'lot', 'type' => 'diagnostic_dpe', 'date' => '2008-09-23'];
$v('une lecture d’avant, refusée pour ce seul motif, redevient une proposition', \Mbi\Depot\Analyses::proposable($ancienne));
$v('… mais pas si le document n’est pas périmé et reste non confirmé', !\Mbi\Depot\Analyses::proposable(['date' => date('Y-m-d')] + $ancienne));
$v('… ni quand Claude a dit « non »', !\Mbi\Depot\Analyses::proposable(['verdict' => 'non'] + $ancienne));
$l = AnalyseClaude::ligne(['name' => 'DPE.pdf', 'taille' => 1, 'modifie' => 'x', 'genre' => 'pdf', 'chemin' => 'DIAG'], ['type_document' => 'diagnostic_dpe', 'piece' => 'P2', 'certitude' => 'sure', 'noms_lus' => [], 'adresse_lue' => '6 rue Lepetit', 'date' => date('Y-m-d', strtotime('-2 years'))], $pi, $codes, 'm');
$v('DPE récent, adresse du logement retrouvée : proposé, date reprise', $l['statut'] === 'a_valider' && $l['date'] !== null);
$l = AnalyseClaude::ligne($f, ['type_document' => 'bail', 'piece' => 'P4', 'certitude' => 'sure', 'noms_lus' => 'pas une liste', 'date' => ['x']], $pi, $codes, 'm');
$v('réponse mal formée : aucune erreur, rien de proposé de travers', $l['date'] === null);
echo "\n$ok ok, $ko KO\n";
exit($ko === 0 ? 0 : 1);
