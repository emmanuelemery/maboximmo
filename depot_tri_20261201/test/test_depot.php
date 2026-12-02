<?php
// Usage : php test/test_depot.php   — la porte et les contrôles du dépôt, avec les doublures. Aucune base, aucun serveur.
declare(strict_types=1);
ob_start();
putenv('MBI_DEPOT_REGISTRE=' . sys_get_temp_dir() . '/depot_essai_' . bin2hex(random_bytes(4)));
require __DIR__ . '/doublures.php';
putenv('MBI_DEPOT_FERMETURE');
$sansActivation = \Mbi\Depot\Porte::filtrer('/ged', 'GET', 'mbi.maboximmo.com', session_essai('noa'));
putenv('MBI_DEPOT_FERMETURE=1');

use Mbi\Depot\Controleur;
use Mbi\Depot\Porte;
use Mbi\Depot\Registre;

$res = [];
$ok = static function (string $lib, bool $v) use (&$res): void { $res[] = [$v, $lib]; };
/** @return array{0:int,1:string,2:array<string,mixed>} */
$appel = static function (string $qui, string $methode, string $chemin, array $get = [], array $post = [], array $fic = []): array {
    ob_start();
    http_response_code(200);
    if ($methode === 'POST') { $post += ['csrf' => 'jeton-essai']; }
    Controleur::traiter($chemin, $methode, session_essai($qui), $get, $post, $fic);
    $corps = (string) ob_get_clean();
    return [(int) http_response_code(), $corps, (array) json_decode($corps, true)];
};
$porte = static fn (?string $qui, string $chemin, string $m = 'GET', string $hote = 'mbi.maboximmo.com'): ?int
    => Porte::filtrer($chemin, $m, $hote, $qui === null ? null : session_essai($qui))['code'] ?? null;

// ── LA PORTE
$ok('tant que la fermeture n’est pas activée, aucun accès n’est retiré', $sansActivation === null);
foreach (['/ged', '/ged/pieces', '/ged/pieces/deposer', '/ged/doc/fichier', '/ged/doc/supprimer', '/rh', '/syndic', '/tiers', '/mail', '/shell/recherche', '/admin/bdd', '/ma-journee/mails',
          '/depot/autre', '/depot/', '/depot/../ged', '/DEPOT', '/depot/dossier/confirmer', '/depot/signalement/traiter'] as $c) {
    $ok('compte restreint refusé : ' . $c, $porte('noa', $c) === 403 && $porte('noa', $c, 'POST') === 403);
}
$ok('compte restreint : /ma-journee ramène au dépôt', $porte('noa', '/ma-journee') === 303);
$ok('compte restreint : la page, les documents, le dépôt passent', $porte('noa', '/depot') === null && $porte('noa', '/depot/document') === null && $porte('noa', '/depot/deposer', 'POST') === null);
$ok('compte restreint : mauvaise méthode refusée', $porte('noa', '/depot/deposer') === 403 && $porte('noa', '/depot', 'POST') === 403);
$ok('restreint reconnu par son adresse seule', Porte::filtrer('/ged', 'GET', 'mbi.maboximmo.com', ['id_local' => 999, 'email' => 'NOA@emery.immo']) !== null);
$ok('restreint reconnu par son identifiant seul', Porte::filtrer('/ged', 'GET', 'mbi.maboximmo.com', ['id_local' => 171, 'email' => 'x@y.test']) !== null);
$ok('Mélissa garde ses accès habituels', $porte('melissa', '/ged') === null && $porte('melissa', '/ma-journee') === null);
$ok('le superadmin garde ses accès et ouvre le dépôt', $porte('superadmin', '/ged') === null && $porte('superadmin', '/depot', 'GET', 'gestion.maboximmo.com') === null);
$ok('le second superadmin aussi, sans restriction', (\Mbi\Depot\Reglages::membre(['id_local' => 177, 'email' => 'lyon.gestion@agence-emery.com'])['restreint'] ?? null) === false);
$ok('les e-mails de signalement restent pour Mélissa', \Mbi\Depot\Reglages::referent()['email'] === 'melissa@emery.immo');
$ok('un autre collaborateur n’est pas gêné ailleurs', $porte('autre', '/ged') === null);
$ok('sur gestion., l’équipe n’est gênée nulle part', $porte('autre', '/', 'GET', 'gestion.maboximmo.com') === null && $porte('autre', '/locataires', 'GET', 'gestion.maboximmo.com') === null
    && $porte('autre', '/mails/agir', 'POST', 'gestion.maboximmo.com') === null);
$ok('sur gestion., le compte restreint reste enfermé', $porte('noa', '/locataires', 'GET', 'gestion.maboximmo.com') === 403 && $porte('noa', '/travail', 'GET', 'gestion.maboximmo.com') === 403
    && $porte('noa', '/depot', 'GET', 'gestion.maboximmo.com') === null);
$ok('un compte restreint renvoyé vers le dépôt sur gestion.', (Porte::filtrer('/', 'GET', 'gestion.maboximmo.com', session_essai('noa'))['entetes']['Location'] ?? '') === 'https://gestion.maboximmo.com/depot');

// ── LE PÉRIMÈTRE
[$c, $h] = $appel('noa', 'GET', '/depot');
$ok('liste : Riom et Chamalières', $c === 200 && str_contains($h, 'DURAND Paul') && str_contains($h, 'MARTIN Sophie'));
$ok('liste : jamais Lyon, même si la personne le lit', !str_contains($h, 'PROPRIETAIRE DE LYON'));
$ok('une agence d’une autre société est écartée, même avec un code de Riom', array_column(Controleur::agences(new \Mbi\Acces\Identite(186)), 'id') === [1, 2]);
[$c, $h] = $appel('noa', 'GET', '/depot', ['compte' => 90]);
$ok('propriétaire de Lyon demandé par l’adresse : introuvable', $c === 404 && !str_contains($h, 'PROPRIETAIRE DE LYON'));
[$c, $h] = $appel('autre', 'GET', '/depot');
$ok('non-membre : refusé par la page elle-même', $c === 403);
$recherches = \Mbi\Ged\DriveGestion::$recherches;
[, $h0] = $appel('noa', 'GET', '/depot', ['compte' => 10]);
$ok('page : aucun appel à OneDrive avant l’affichage', \Mbi\Ged\DriveGestion::$recherches === $recherches && str_contains($h0, 'Recherche du dossier') && str_contains($h0, 'id="pgd"'));
[, , $j] = $appel('noa', 'GET', '/depot/drive', ['compte' => 10, 'a' => 'dossier']);
$ok('le panneau trouve ensuite le dossier et dit d’où il vient', ($j['racine'] ?? '') === 'DUR' && ($j['auto'] ?? false) === true && ($j['depot'] ?? false) === true && \Mbi\Ged\DriveGestion::$recherches === $recherches + 1);
[$c, $h] = $appel('noa', 'GET', '/depot', ['compte' => 10]);
$corpsHtml = (string) preg_replace('#<(script|style)>.*?</\1>#s', '', $h);
preg_match_all('/href="([^"]+)"/', $corpsHtml, $m);
$hors = array_filter($m[1], static fn (string $u): bool => !str_starts_with($u, '/depot'));
$ok('page : aucun lien hors du dépôt', $c === 200 && $hors === []);
$ok('page : ni suppression ni « nouvel onglet »', !str_contains($corpsHtml, 'pg-sup') && !str_contains($corpsHtml, 'target='));
$ok('page : « Signaler une erreur » présent', str_contains($corpsHtml, 'dp-signaler'));
$ok('page : le dossier reconnu au nom s’ouvre tout de suite', str_contains($corpsHtml, 'id="pgd"') && str_contains($corpsHtml, 'd’après le nom') && !str_contains($corpsHtml, 'dp-choisir'));
[, $h11] = $appel('noa', 'GET', '/depot', ['compte' => 11]);
$h11 = (string) preg_replace('#<(script|style)>.*?</\1>#s', '', $h11);
$ok('page : nom non reconnu, aucun choix pour une utilisatrice', !str_contains($h11, 'dp-choix') && str_contains($h11, 'dp-introuvable" hidden'));
[$c, , $j] = $appel('noa', 'GET', '/depot/drive', ['compte' => 11, 'a' => 'dossier']);
$ok('recherche sans résultat : « introuvable », aucune racine donnée', $c === 200 && ($j['introuvable'] ?? false) === true && !isset($j['racine']));
[, $h11] = $appel('melissa', 'GET', '/depot', ['compte' => 11]);
$ok('page : nom non reconnu, le choix du référent est prêt dans le panneau', str_contains($h11, 'class="dp-choix" data-compte="11" hidden'));
$neuf = static function (): void { @unlink(getenv('MBI_DEPOT_REGISTRE') . '/registre.json'); };
foreach (['deux dossiers de même score' => ['id' => 'DUR', 'nom' => 'DURAND Paul', 'chemin' => [], 'autres' => 1], 'la rubrique commune' => ['id' => 'RUB', 'nom' => '00 - PROPRIETAIRES', 'chemin' => [], 'autres' => 0],
          'la racine' => ['id' => 'RACINE', 'nom' => 'Gestion', 'chemin' => [], 'autres' => 0]] as $lib => $force) {
    $neuf();
    \Mbi\Ged\DriveGestion::$force = $force;
    [$c, , $j] = $appel('noa', 'GET', '/depot/drive', ['compte' => 10, 'a' => 'liste']);
    $ok('jamais ouvert d’office : ' . $lib, $c === 400 && !isset($j['lignes']));
}
\Mbi\Ged\DriveGestion::$force = null;
$neuf();
\Mbi\Ged\Liste::$mandants[] = ['id' => 12, 'libelle' => 'DURAND Jeanne', 'date_fin' => null];
[$c] = $appel('noa', 'GET', '/depot/drive', ['compte' => 10, 'a' => 'liste']);
$ok('deux propriétaires pour un même dossier : jamais ouvert d’office', $c === 400);
array_pop(\Mbi\Ged\Liste::$mandants);
$neuf();

// ── LE ONEDRIVE
[$c, , $j] = $appel('noa', 'GET', '/depot/drive', ['compte' => 11, 'a' => 'liste']);
$ok('drive non reconnu : rien', $c === 400 && !isset($j['lignes']));
[$c] = $appel('noa', 'GET', '/depot/drive', ['compte' => 10, 'a' => 'choisir']);
$ok('seul le référent choisit un dossier', $c === 403);
[$c] = $appel('noa', 'POST', '/depot/dossier/confirmer', [], ['compte' => 10, 'dossier' => 'DUR']);
$ok('seul le référent confirme', $c === 403);
foreach (['RACINE' => 'la racine de l’agence', 'RUB' => 'la rubrique de tous les propriétaires', 'DURF2' => 'un fichier'] as $id => $lib) {
    [$c] = $appel('melissa', 'POST', '/depot/dossier/confirmer', [], ['compte' => 10, 'dossier' => $id]);
    $ok('confirmation refusée : ' . $lib, $c === 400 && Registre::dossier(10) === null);
}
[$c] = $appel('melissa', 'POST', '/depot/dossier/confirmer', [], ['compte' => 10, 'dossier' => 'DUR']);
$ok('Mélissa confirme le bon dossier', $c === 200 && (Registre::dossier(10)['id'] ?? '') === 'DUR');
[, , $j] = $appel('noa', 'GET', '/depot/drive', ['compte' => 10, 'a' => 'dossier']);
$ok('la racine vue est le dossier du propriétaire', ($j['racine'] ?? '') === 'DUR' && ($j['chemin'] ?? null) === []);
[$c, , $j] = $appel('noa', 'GET', '/depot/drive', ['compte' => 10, 'a' => 'liste', 'd' => 'DURSUB']);
$ok('un sous-dossier se lit', $c === 200 && count($j['lignes']) === 1);
foreach (['RACINE', 'RUB', 'MAR'] as $id) {
    [$c] = $appel('noa', 'GET', '/depot/drive', ['compte' => 10, 'a' => 'liste', 'd' => $id]);
    $ok('remonter ou aller ailleurs refusé : ' . $id, $c === 403);
}
[$c, $h] = $appel('noa', 'GET', '/depot/drive', ['compte' => 10, 'a' => 'fichier', 'f' => 'MARF1']);
$ok('fichier d’un AUTRE propriétaire refusé', $c === 403 && !str_contains($h, 'FICHIER:'));
[, $h] = $appel('noa', 'GET', '/depot/drive', ['compte' => 10, 'a' => 'fichier', 'f' => 'DURF1']);
$ok('fichier de son dossier servi', str_contains($h, 'FICHIER:DURF1'));
[$c] = $appel('noa', 'GET', '/depot/drive', ['compte' => 10, 'a' => 'chercher']);
$ok('pas de recherche dans tout le drive', $c === 400);

// ── DÉPOSER
$base = ['compte' => 10, 'famille' => 'proprietaire', 'cle' => 'rib', 'id' => 10, 'type_code' => 'rib'];
$fichier = ['fichier' => ['name' => 'rib.pdf', 'tmp_name' => '/nul', 'error' => 0, 'size' => 1]];
[$c] = $appel('noa', 'POST', '/depot/deposer', [], $base + ['perimetre' => 9], $fichier);
$ok('dépôt accepté, rangé dans l’agence du propriétaire (pas celle demandée)', $c === 200 && end(\Mbi\Ged\PiecesGestion::$depots)[3] === 1);
$n = count(\Mbi\Ged\PiecesGestion::$depots);
[$c] = $appel('noa', 'POST', '/depot/deposer', [], ['id' => 11] + $base, $fichier);
$ok('dépôt sur l’élément d’un autre propriétaire refusé', $c === 400 && count(\Mbi\Ged\PiecesGestion::$depots) === $n);
[$c] = $appel('noa', 'POST', '/depot/deposer', [], $base + ['drive_item' => 'MARF1']);
$ok('copie d’un fichier hors dossier refusée', $c === 400 && count(\Mbi\Ged\PiecesGestion::$depots) === $n);
[$c] = $appel('noa', 'POST', '/depot/deposer', [], $base + ['drive_item' => 'DURF2']);
$ok('copie d’un fichier du dossier acceptée', $c === 200 && count(\Mbi\Ged\PiecesGestion::$depots) === $n + 1);
[$c] = $appel('noa', 'POST', '/depot/deposer', [], ['csrf' => 'faux'] + $base, $fichier);
$ok('jeton faux refusé', $c === 403);

// ── VOIR ET SIGNALER
[$c] = $appel('noa', 'GET', '/depot/document', ['compte' => 10, 'id' => 1001]);
$ok('document de la page lisible', $c === 200);
foreach ([1101 => 'd’un autre propriétaire', 4242 => 'au hasard'] as $id => $lib) {
    [$c] = $appel('noa', 'GET', '/depot/document', ['compte' => 10, 'id' => $id]);
    [$c2] = $appel('noa', 'GET', '/depot/document/apercu', ['compte' => 10, 'id' => $id]);
    $ok('document ' . $lib . ' refusé (fiche et aperçu)', $c === 400 && $c2 === 400);
}
[$c] = $appel('noa', 'POST', '/depot/signaler', [], ['compte' => 10, 'id' => 1001, 'message' => '  ']);
$ok('signalement vide refusé', $c === 400 && Registre::ouverts() === []);
[$c, , $j] = $appel('noa', 'POST', '/depot/signaler', [], ['compte' => 10, 'id' => 1001, 'message' => 'Mauvais propriétaire']);
$ok('signalement enregistré et envoyé à Mélissa seule', $c === 200 && count(Registre::ouverts()) === 1 && \Mbi\Mail\EnvoiAvecGed::$envois[0][0] === ['melissa@emery.immo']);
\Mbi\Mail\EnvoiAvecGed::$panne = true;
[$c, , $j] = $appel('noa', 'POST', '/depot/signaler', [], ['compte' => 10, 'id' => 1001, 'message' => 'Deuxième']);
$ok('e-mail en panne : enregistré, et la page le dit', $c === 200 && count(Registre::ouverts()) === 2 && str_contains((string) $j['message'], 'pas parti'));
[, $h] = $appel('noa', 'GET', '/depot', ['compte' => 10]);
$ok('document marqué « Signalé », liste réservée au référent', str_contains($h, 'class="dp-signale"') && !str_contains($h, 'à traiter</button>'));
[, $h] = $appel('melissa', 'GET', '/depot');
$ok('Mélissa voit les signalements à traiter', str_contains($h, '2 signalements à traiter'));
$premier = Registre::ouverts()[0]['id'];
[$c] = $appel('noa', 'POST', '/depot/signalement/traiter', [], ['signalement' => $premier]);
$ok('une autre ne peut pas marquer « Traité »', $c === 403 && count(Registre::ouverts()) === 2);
$appel('melissa', 'POST', '/depot/signalement/traiter', [], ['signalement' => $premier]);
$ok('Mélissa marque « Traité »', count(Registre::ouverts()) === 1);

// ── LA VITESSE (25/11)
$neuf();
Registre::confirmerDossier(10, 'DUR', 'DURAND Paul', 'essai');
$fiches = \Mbi\Ged\PiecesGestion::$fiches;
[$c] = $appel('noa', 'GET', '/depot/drive', ['compte' => 10, 'a' => 'liste']);
[$c2] = $appel('noa', 'GET', '/depot/drive', ['compte' => 10, 'a' => 'dossier']);
$ok('parcourir OneDrive ne recalcule plus la fiche', $c === 200 && $c2 === 200 && \Mbi\Ged\PiecesGestion::$fiches === $fiches);
[$c] = $appel('noa', 'GET', '/depot/drive', ['compte' => 90, 'a' => 'liste']);
$ok('contrôle léger : un propriétaire de Lyon reste refusé', $c === 400);
$garde = \Mbi\Ged\Liste::$mandats[10];
foreach (['sans mandat' => [], 'mandat d’un autre type' => [['type_code' => 'syndic', 'date_debut' => null, 'date_fin' => null]],
          'gestion terminée' => [['type_code' => 'gestion', 'date_debut' => null, 'date_fin' => '2020-01-01']],
          'gestion pas commencée' => [['type_code' => 'gestion', 'date_debut' => '2999-01-01', 'date_fin' => null]]] as $lib => $mandats) {
    \Mbi\Ged\Liste::$mandats[10] = $mandats;
    [$c] = $appel('noa', 'GET', '/depot/drive', ['compte' => 10, 'a' => 'liste']);
    $ok('contrôle léger refuse : ' . $lib, $c === 400);
}
\Mbi\Ged\Liste::$mandats[10] = $garde;
array_map('unlink', glob(getenv('MBI_DEPOT_REGISTRE') . '/vus/*.json') ?: []);
$appel('noa', 'GET', '/depot/drive', ['compte' => 10, 'a' => 'liste']);   // la racine est listée : ses sous-dossiers sont vus
$n = \Mbi\Ged\DriveSyndic::$controles;
[$c] = $appel('noa', 'GET', '/depot/drive', ['compte' => 10, 'a' => 'liste', 'd' => 'DURSUB']);
$ok('un sous-dossier qui vient d’être vu : plus de contrôle redemandé', $c === 200 && \Mbi\Ged\DriveSyndic::$controles === $n);
$appel('noa', 'GET', '/depot/drive', ['compte' => 10, 'a' => 'fichier', 'f' => 'DURF1']);
$ok('voir un fichier : sa place est redemandée', \Mbi\Ged\DriveSyndic::$controles === $n + 1);
$appel('noa', 'POST', '/depot/deposer', [], $base + ['drive_item' => 'DURF2']);
$ok('copier un fichier : sa place est redemandée', \Mbi\Ged\DriveSyndic::$controles === $n + 2);
foreach (['MAR', 'RUB', 'RACINE'] as $id) {
    [$c] = $appel('noa', 'GET', '/depot/drive', ['compte' => 10, 'a' => 'liste', 'd' => $id]);
    $ok('après mémorisation, toujours refusé : ' . $id, $c === 403);
}
// la mémoire des dossiers vus : échéance héritée, expiration, cache abîmé
$fv = getenv('MBI_DEPOT_REGISTRE') . '/vus/' . sha1('R') . '.json';
file_put_contents($fv, json_encode(['AA' => time() + 30]));
\Mbi\Depot\Vus::retenir('R', 'AA', [['id' => 'BB', 'dossier' => true], ['id' => 'FF', 'dossier' => false]]);
$v = json_decode((string) file_get_contents($fv), true);
$ok('un enfant n’expire jamais après son parent, et un fichier n’est pas retenu', $v['BB'] === $v['AA'] && !isset($v['FF']));
file_put_contents($fv, json_encode(['ZZ' => time() - 1]));
$ok('un souvenir expiré ne vaut plus rien', !\Mbi\Depot\Vus::sous('ZZ', 'R'));
file_put_contents($fv, '{abîmé');
$ok('un cache abîmé ne donne aucun droit', !\Mbi\Depot\Vus::sous('BB', 'R'));
// le dossier reconnu : gardé tant que les propriétaires ne changent pas, sept jours au plus
$neuf();
$appel('noa', 'GET', '/depot/drive', ['compte' => 10, 'a' => 'dossier']);
$r = \Mbi\Ged\DriveGestion::$recherches;
$appel('noa', 'GET', '/depot/drive', ['compte' => 10, 'a' => 'liste']);
$ok('dossier reconnu : plus de recherche ensuite', \Mbi\Ged\DriveGestion::$recherches === $r);
$fr = getenv('MBI_DEPOT_REGISTRE') . '/registre.json';
$vieillir = static function (int $s) use ($fr): void { $d = json_decode((string) file_get_contents($fr), true); $d['trouves']['10']['a'] = time() - $s; file_put_contents($fr, json_encode($d)); };
$vieillir(6 * 86400);
$appel('noa', 'GET', '/depot/drive', ['compte' => 10, 'a' => 'liste']);
$ok('encore gardé au sixième jour', \Mbi\Ged\DriveGestion::$recherches === $r);
$vieillir(7 * 86400 + 5);
$appel('noa', 'GET', '/depot/drive', ['compte' => 10, 'a' => 'liste']);
$ok('recherché de nouveau après sept jours', \Mbi\Ged\DriveGestion::$recherches === $r + 1);
\Mbi\Ged\Liste::$mandants[] = ['id' => 12, 'libelle' => 'DURAND Jeanne', 'date_fin' => null];
[$c] = $appel('noa', 'GET', '/depot/drive', ['compte' => 10, 'a' => 'liste']);
$ok('un nouvel homonyme annule aussitôt le dossier gardé', $c === 400);
array_pop(\Mbi\Ged\Liste::$mandants);
// le chronométrage : des durées, rien d'autre
$lignes = file(\Mbi\Depot\Chrono::fichier(), FILE_IGNORE_NEW_LINES) ?: [];
$journal = implode("\n", $lignes);
$cles = [];
foreach ($lignes as $l) { $cles += (array) json_decode($l, true); }
$ok('chronométrage écrit', count($lignes) > 20 && array_keys($cles) === ['le', 'geste', 'code', 'total', 'avant', 'etapes']);
$ok('chronométrage : ni nom, ni identifiant, ni personne', !preg_match('/DURAND|MARTIN|Noa|melissa|DURSUB|DURF|compte|rib\.pdf/i', $journal));

// ── LE COMMENTAIRE PAR PROPRIÉTAIRE
$com = static fn (string $qui, int $compte, string $texte, int $version, array $plus = []): array
    => $appel($qui, 'POST', '/depot/commentaire', [], $plus + ['compte' => $compte, 'texte' => $texte, 'version' => $version]);
[, $h] = $appel('noa', 'GET', '/depot', ['compte' => 10]);
$ok('commentaire : le champ est sur la page, hors de la colonne reconstruite après un dépôt', preg_match('#<div class="work-body">(.*?)<div class="dp-com" data-version="0">#s', $h) === 1 && str_contains($h, 'Commentaire sur DURAND Paul') && str_contains($h, 'Aucun commentaire'));
[, $h] = $appel('noa', 'GET', '/depot');
$ok('commentaire : pas de champ sur la liste', !str_contains($h, 'class="dp-com"'));
[$c, , $j] = $com('noa', 10, "Bail à vérifier.\r\n<script>alert(1)</script>", 0);
$ok('une utilisatrice enregistre', $c === 200 && $j['version'] === 1 && str_contains($j['mention'], 'Noa'));
[, $h] = $appel('melissa', 'GET', '/depot', ['compte' => 10]);
$ok('les autres le voient, sans que le texte devienne du code', str_contains($h, "Bail à vérifier.\n&lt;script&gt;alert(1)&lt;/script&gt;</textarea>"));
[, $h] = $appel('noa', 'GET', '/depot', ['compte' => 11]);
$ok('un champ PAR propriétaire', !str_contains($h, 'Bail à vérifier') && Registre::commentaire(11) === null);
[$c, , $j] = $com('melissa', 10, 'Texte écrit sur une version dépassée', 0);
$ok('écriture sur une version dépassée : refusée, le texte enregistré est rendu', $c === 409 && ($j['conflit'] ?? false) === true && str_starts_with($j['texte'], 'Bail à vérifier') && str_starts_with(Registre::commentaire(10)['texte'], 'Bail'));
[$c] = $com('melissa', 10, 'Vérifié.', 1);
$ok('à la bonne version : remplacé', $c === 200 && Registre::commentaire(10)['version'] === 2);
[, , $j] = $com('melissa', 10, 'Vérifié.', 2);
$ok('même texte : aucune version de plus', $j['version'] === 2);
[$c, , $j] = $com('noa', 10, '', 2);
$ok('vidé : l’écran dit qui l’a effacé', $c === 200 && str_starts_with($j['mention'], 'Effacé par'));
$hist = json_decode((string) file_get_contents($fr), true)['historique_commentaires'];
$ok('chaque version reste dans l’historique', array_column($hist, 'version') === [1, 2, 3] && $hist[1]['texte'] === 'Vérifié.');
[$c] = $com('noa', 10, str_repeat('é', 2001), 3);
$ok('trop long : refusé, jamais coupé', $c === 400 && Registre::commentaire(10)['version'] === 3);
[$c] = $com('noa', 10, str_repeat('é', 2000), 3);
$ok('2000 caractères accentués acceptés', $c === 200);
[$c] = $com('noa', 90, 'Lyon', 0);
$ok('propriétaire hors périmètre refusé', $c === 400 && Registre::commentaire(90) === null);
[$c] = $com('autre', 10, 'intrus', 4);
$ok('non-membre refusé', $c === 403);
[$c] = $com('noa', 10, 'faux jeton', 4, ['csrf' => 'faux']);
$ok('jeton faux refusé', $c === 403 && Registre::commentaire(10)['version'] === 4);
$ok('la porte laisse passer l’enregistrement, et lui seul', $porte('noa', '/depot/commentaire', 'POST') === null && $porte('noa', '/depot/commentaire') === 403);

// ── LA CONFIRMATION PAR LA LECTURE
use_confirmation: {
    $C = \Mbi\Depot\Confirmation::class;
    $pers = static fn (string $cle, string $nom): array => ['cle' => $cle, 'libelle' => $nom, 'lieu' => false];
    $texte = 'CONTRAT DE LOCATION — logement nu. Entre le bailleur EMERY Immobilier et Monsieur BERNARD Luc, locataire. Fait à Riom, le 04/03/2025.';
    $j = $C::juger('bail', $texte, [$pers('a', 'BERNARD Luc'), $pers('b', 'PETIT Anne')], ['emery']);
    $ok('lecture : bail confirmé pour le bon locataire parmi deux, date du « fait à »', $j['verdict'] === 'confirme' && $j['cible'] === 'a' && $j['date'] === '2025-03-04');
    $ok('lecture : une signature reste à vérifier', in_array('signature à vérifier à l’écran', $j['raisons'], true));
    $j = $C::juger('bail', $texte, [$pers('b', 'PETIT Anne')], ['emery']);
    $ok('lecture : type écrit mais nom absent = à vérifier, jamais confirmé', $j['verdict'] === 'a_verifier' && $j['cible'] === 'b');
    $j = $C::juger('bail', $texte, [$pers('b', 'PETIT Anne'), $pers('c', 'ROUX Paul')], ['emery']);
    $ok('lecture : plusieurs destinations sans indice = aucune choisie', $j['cible'] === null);
    $j = $C::juger('bail', $texte, [$pers('x', 'EMERY Jean')], ['emery']);
    $ok('lecture : le nom de l’agence ne désigne personne', $j['verdict'] === 'a_verifier');
    $j = $C::juger('diagnostic_dpe', $texte, [$pers('a', 'BERNARD Luc')]);
    $ok('lecture : un nom trompeur n’est pas confirmé', $j['verdict'] === 'non');
    $ok('lecture : illisible = rien', $C::juger('bail', '  ', [$pers('a', 'BERNARD Luc')])['verdict'] === 'non');
    $lieu = ['cle' => 'l', 'libelle' => '12 rue des Lilas', 'lieu' => true];
    $ok('lecture : une adresse demande son numéro avec son seul mot distinctif', $C::citee($lieu, \Mbi\Ged\PiecesAuto::normaliser('Bien situé 12 rue des Lilas à Riom')) && !$C::citee($lieu, \Mbi\Ged\PiecesAuto::normaliser('Bien situé 3 rue des Lilas')));
    // le RIB d'un locataire rangé dans le dossier du propriétaire
    $sci = [$pers('p', 'SCI EXEMPLE LANORE')];
    $j = $C::juger('rib', 'RELEVE D IDENTITE BANCAIRE Titulaire : Mme TERNAT Cecile IBAN FR76 0000 0000 0000 0000', $sci, ['emery']);
    $ok('RIB d’une autre personne : jamais proposé sur le propriétaire', $j['verdict'] === 'non' && $j['cible'] === null);
    $j = $C::juger('rib', 'RELEVE D IDENTITE BANCAIRE Titulaire : SCI EXEMPLE LANORE IBAN FR76 0000 0000 0000 0000', $sci, ['emery']);
    $ok('RIB au nom du propriétaire : proposé', $j['verdict'] === 'confirme' && $j['cible'] === 'p');
    foreach (['cni' => 'CARTE NATIONALE D IDENTITE', 'kbis' => 'EXTRAIT KBIS', 'statuts_societe' => 'STATUTS de la societe'] as $type => $titre) {
        $ok('sans le nom du propriétaire, non proposé : ' . $type, $C::juger($type, $titre . ' au nom de Monsieur AUTRE Personne, document de quarante signes', $sci)['verdict'] === 'non');
    }
    $ok('état des risques de plus de 6 mois : non proposé', $C::juger('diagnostic_erp', 'ETAT DES RISQUES et pollutions. Fait à Riom, le 30/08/2022. Bien situé ailleurs.', [['cle' => 'l', 'libelle' => '29 rue Gomot', 'lieu' => true]])['verdict'] === 'non');
    $ok('état des risques récent : proposé', $C::refus('diagnostic_erp', 'a_verifier', date('Y-m-d', strtotime('-2 months'))) === null);
    $ok('une autre pièce douteuse reste « à vérifier »', $C::juger('bail', $texte, [$pers('b', 'PETIT Anne')], ['emery'])['verdict'] === 'a_verifier');
    $ok('date : une date quelconque du texte n’est pas prise', $C::date('Né le 02/05/1980. Loyer à compter du 01/01/2024.') === null);
}

// ── LES PROPOSITIONS
$neuf();
Registre::confirmerDossier(10, 'DUR', 'DURAND Paul', 'essai');
$A = \Mbi\Depot\Analyses::class;
@unlink(getenv('MBI_DEPOT_REGISTRE') . '/analyses/10.json');
$ligne = ['nom' => 'taxe fonciere 2026.pdf', 'taille' => 20480, 'modifie' => '', 'genre' => 'pdf', 'type' => 'taxe_fonciere', 'verdict' => 'confirme', 'raisons' => ['type retrouvé <b>'], 'date' => null,
    'statut' => 'a_valider', 'famille' => 'lot', 'piece_cle' => 'tf', 'id' => 1005, 'cible' => 'Appartement T3', 'piece' => 'Taxe foncière'];
$A::noter(10, 'DURF2', $ligne);
$A::noter(10, 'MARF1', ['nom' => 'rib_martin.pdf'] + $ligne);
[, $h] = $appel('noa', 'GET', '/depot', ['compte' => 10]);
$ok('propositions en haut de la fiche, texte échappé', str_contains($h, '2 propositions à valider') && strpos($h, 'class="dp-prop"') < strpos($h, 'class="pg-ent"') && !str_contains($h, 'retrouvé <b>'));
[, $h] = $appel('noa', 'GET', '/depot');
$ok('en tête de liste : qui a des propositions', str_contains($h, 'Propositions à valider') && str_contains($h, 'DURAND Paul <b>2</b>'));
$prop = static fn (string $qui, array $plus): array => $appel($qui, 'POST', '/depot/proposition', [], $plus + ['compte' => 10, 'action' => 'valider']);
$n = count(\Mbi\Ged\PiecesGestion::$depots);
[$c] = $prop('noa', ['item' => 'MARF1']);
$ok('valider : un fichier sorti du dossier n’est pas classé', $c === 400 && count(\Mbi\Ged\PiecesGestion::$depots) === $n);
[$c] = $prop('noa', ['item' => 'DURF1']);
$ok('valider : sans analyse enregistrée, rien', $c === 400 && count(\Mbi\Ged\PiecesGestion::$depots) === $n);
$A::noter(10, 'DURF1', ['nom' => 'bail_signe.pdf', 'taille' => 999] + $ligne);
[$c] = $prop('noa', ['item' => 'DURF1']);
$ok('valider : fichier modifié depuis la lecture refusé', $c === 400 && count(\Mbi\Ged\PiecesGestion::$depots) === $n);
[$c] = $prop('noa', ['item' => 'DURF2', 'famille' => 'proprietaire', 'id' => 99999]);
$ok('valider : classé à la destination de l’ANALYSE, pas de la demande', $c === 200 && count(\Mbi\Ged\PiecesGestion::$depots) === $n + 1 && array_slice(end(\Mbi\Ged\PiecesGestion::$depots), 0, 3) === ['lot', 'tf', 1005]);
[$c] = $prop('noa', ['item' => 'DURF2']);
$ok('valider deux fois : une seule copie', $c === 400 && count(\Mbi\Ged\PiecesGestion::$depots) === $n + 1 && $A::lire(10)['DURF2']['statut'] === 'valide');
$A::noter(10, 'DURF2', $ligne);
$ok('une nouvelle analyse ne défait pas une décision', $A::lire(10)['DURF2']['statut'] === 'valide');
[$c] = $prop('noa', ['item' => 'DURF1', 'action' => 'ecarter']);
$ok('écarter : retiré des propositions, rien déposé', $c === 200 && $A::lire(10)['DURF1']['statut'] === 'ecarte' && count(\Mbi\Ged\PiecesGestion::$depots) === $n + 1);
[$c] = $prop('autre', ['item' => 'MARF1']);
$ok('non-membre refusé', $c === 403);
// ce qui est DÉJÀ enregistré et douteux disparaît de l'écran sans être modifié
$A::noter(10, 'MARF1', ['nom' => 'RIB autre.pdf', 'type' => 'rib', 'verdict' => 'a_verifier', 'famille' => 'proprietaire', 'piece_cle' => 'rib', 'id' => 10, 'piece' => 'RIB du propriétaire', 'cible' => 'DURAND Paul'] + $ligne);
$avantRib = $A::lire(10);
[, $h] = $appel('noa', 'GET', '/depot', ['compte' => 10]);
$ok('un RIB douteux déjà enregistré n’est plus affiché', !str_contains($h, 'RIB autre.pdf') && $A::lire(10) === $avantRib);
[$c] = $prop('noa', ['item' => 'MARF1']);
$ok('et ne peut plus être validé', $c === 400);
$ok('ni compté en tête de liste', !isset($A::compteurs()[10]) || $A::compteurs()[10] === count(array_filter($A::lire(10), static fn (array $x): bool => $x['statut'] === 'a_valider' && $x['type'] !== 'rib')));
$ok('la porte laisse passer la validation', $porte('noa', '/depot/proposition', 'POST') === null);
// l'analyse elle-même, sur le faux drive : les candidats seulement, rien de lu en simulation
$fiche = \Mbi\Ged\PiecesGestion::pour(null, 10);
@unlink(getenv('MBI_DEPOT_REGISTRE') . '/analyses/10.json');
$b = \Mbi\Depot\Analyseur::proprietaire(10, $fiche, 'DUR', ['emery'], true, static fn (): bool => true);
$ok('simulation : compte les candidats, ne lit ni n’écrit rien', $b['fichiers'] === 2 && $b['candidats'] === 2 && $b['lus'] === 0 && $A::lire(10) === []);
$ok('candidat : une pièce déjà en place n’est pas relue', \Mbi\Depot\Candidats::pour($fiche, 'photo salon.jpg') === null && \Mbi\Depot\Candidats::pour($fiche, 'mbi_taxe fonciere.pdf') === null && \Mbi\Depot\Candidats::pour($fiche, 'taxe fonciere.pdf') !== null);

// ── LA CONNEXION PAR CODE
$K = \Mbi\Depot\ConnexionCode::class;
$fk = getenv('MBI_DEPOT_REGISTRE') . '/connexion.json';
$vider = static function () use ($fk): void { @unlink($fk); };
$vider();
$t = 1000000; $courriers = []; $actifs = true; $code = '042137';
$K::$horloge = static function () use (&$t): int { return $t; };
$K::$actif = static function (string $m) use (&$actifs): bool { return $actifs; };
$K::$envoi = static function (string $a, string $s, string $c) use (&$courriers): void { $courriers[] = [$a, $s, $c]; };
$K::$tirage = static function () use (&$code): string { return $code; };
$r = $K::demander(' NOA@emery.immo ', '1.1.1.1');
$ok('code : envoyé à la seule adresse autorisée', $r['refus'] === null && count($courriers) === 1 && $courriers[0][0] === 'noa@emery.immo' && str_contains($courriers[0][2], '042137'));
$brut = (string) file_get_contents($fk);
$ok('code : ni le code, ni le jeton, ni l’adresse écrits en clair', !str_contains($brut, '042137') && !str_contains($brut, $r['jeton']) && !str_contains($brut, 'noa@'));
$inconnu = $K::demander('personne@exemple.test', '1.1.1.2');
$ok('adresse inconnue : même réponse, aucun mail', $inconnu['refus'] === null && strlen($inconnu['jeton']) === 64 && count($courriers) === 1);
foreach (['emmanuel.emery@regie-emery.com', 'lyon.gestion@agence-emery.com'] as $i => $dir) { $K::demander($dir, '2.2.2.' . $i); }
$ok('la direction ne reçoit jamais de code', count($courriers) === 1);
$ok('mauvais code refusé', $K::verifier($r['jeton'], '000000')['session'] === null);
$ok('bon code sur un AUTRE navigateur refusé', $K::verifier(str_repeat('a', 64), '042137')['session'] === null);
$s = $K::verifier($r['jeton'], ' 042 137 ')['session'];
$ok('bon code : connecté', is_string($s));
$ok('le code ne sert qu’une fois', $K::verifier($r['jeton'], '042137')['session'] === null);
$moi = $K::session((string) $s);
$ok('la session désigne Noa, et dit d’où elle vient', ($moi['id_local'] ?? 0) === 186 && $moi['depot_code'] === true);
$ok('jeton de session inventé ou vide refusé', $K::session(str_repeat('b', 64)) === null && $K::session('') === null);
$actifs = false;
$ok('compte désactivé : gardé au plus 5 minutes', $K::session($s) !== null);
$t += 301;
$ok('compte désactivé : fermé ensuite', $K::session($s) === null);
$actifs = true;
$ok('compte réactivé : la session en cours reprend', $K::session($s) !== null);
$t += 43200;
$ok('session finie après 12 heures', $K::session($s) === null);
$vider(); $courriers = [];
$actifs = false; $K::demander('noa@emery.immo', 'p'); $actifs = true;
$ok('compte inactif : aucun code', $courriers === []);
$vider(); $r = $K::demander('noa@emery.immo', 'p'); $t += 601;
$ok('code expiré après 10 minutes', $K::verifier($r['jeton'], '042137')['session'] === null);
$vider(); $t += 4000; $r = $K::demander('noa@emery.immo', 'p');
for ($i = 0; $i < 5; $i++) { $K::verifier($r['jeton'], '111111'); }
$ok('5 erreurs : le code est annulé, même le bon', $K::verifier($r['jeton'], '042137')['session'] === null);
$t += 31; $r = $K::demander('noa@emery.immo', 'p'); for ($i = 0; $i < 5; $i++) { $K::verifier($r['jeton'], '111111'); }
$t += 31; $r = $K::demander('noa@emery.immo', 'p');
$ok('10 erreurs dans l’heure : plus aucun code accepté pour l’adresse', $K::verifier($r['jeton'], '042137')['session'] === null);
$vider(); $courriers = [];
$a = $K::demander('noa@emery.immo', 'p'); $b = $K::demander('noa@emery.immo', 'p');
$ok('deux demandes en 30 secondes : une seule part', $b['refus'] !== null && count($courriers) === 1);
for ($i = 0; $i < 8; $i++) { $t += 31; $dernier = $K::demander('noa@emery.immo', 'p'); }
$ok('5 envois par heure et par adresse', count($courriers) === 5 && $dernier['refus'] !== null);
$vider(); for ($i = 0; $i < 31; $i++) { $dernier = $K::demander("x$i@exemple.test", 'meme-poste'); }
$ok('30 demandes par heure et par poste', $dernier['refus'] !== null);
$vider(); $code = '123456'; $a = $K::demander('noa@emery.immo', 'p'); $t += 31; $code = '654321'; $b = $K::demander('noa@emery.immo', 'p');
$ok('un nouveau code annule l’ancien', $K::verifier($a['jeton'], '123456')['session'] === null && is_string($K::verifier($b['jeton'], '654321')['session']));
file_put_contents($fk, '{abîmé');
$leve = false; try { $K::demander('noa@emery.immo', 'p'); } catch (\RuntimeException $e) { $leve = true; }
$ok('registre abîmé : la connexion se ferme, sans l’écraser', $leve && file_get_contents($fk) === '{abîmé');
$vider(); $courriers = [];
$K::$envoi = static function (): void { throw new \DomainException('serveur muet'); };
$ok('envoi en panne : même réponse, aucune connexion', $K::demander('noa@emery.immo', 'p')['refus'] === null);
// l'écran
$ecran = static function (string $chemin, string $m, array $post = [], array $cookies = []) use ($K): array { ob_start(); http_response_code(200); $K::traiter($chemin, $m, $post + ($m === 'POST' ? ['csrf' => 'jeton-essai'] : []), $cookies, ['REMOTE_ADDR' => '9.9.9.9']); return [(int) http_response_code(), (string) ob_get_clean()]; };
[$c, $h] = $ecran('/depot/connexion', 'GET');
$ok('écran : une adresse, AUCUN mot de passe, aucun script', $c === 200 && str_contains($h, 'type="email"') && !str_contains($h, 'type="password"') && !str_contains($h, '<script') && substr_count($h, 'class="dc-doc"') === 8);
$vider(); [$c, $h] = $ecran('/depot/connexion', 'POST', ['courriel' => 'inconnu@exemple.test']);
$ok('écran : le code se saisit sur la même page', $c === 200 && str_contains($h, 'name="code"') && str_contains($h, 'Recevoir un nouveau code'));
[$c] = $ecran('/depot/connexion', 'POST', ['csrf' => 'faux', 'courriel' => 'noa@emery.immo']);
$ok('écran : jeton faux refusé', $c === 403);
[, $h] = $ecran('/depot/connexion', 'POST', ['courriel' => '"><img src=x>@a.fr']);
$ok('écran : une saisie ne devient pas du code', !str_contains($h, '<img src=x'));
$ok('seules trois adresses sont libres', $K::routeLibre('/depot/connexion') && !$K::routeLibre('/depot') && !$K::routeLibre('/depot/deposer') && !$K::routeLibre('/depot/drive'));
[$c, $h] = $appel('noa', 'GET', '/depot');
ob_start(); \Mbi\Depot\Controleur::traiter('/depot', 'GET', ['id_local' => 186, 'email' => 'noa@emery.immo', 'impersonating' => false, 'depot_code' => true], [], [], []); $hk = (string) ob_get_clean();
$ok('« Se déconnecter » ferme la connexion utilisée', str_contains($hk, 'action="/depot/deconnexion"') && str_contains($h, 'action="/logout"'));

ob_end_clean();
$echecs = 0;
foreach ($res as [$v, $lib]) { if (!$v) { $echecs++; echo 'ECHEC  ' . $lib . PHP_EOL; } }
echo (count($res) - $echecs) . ' / ' . count($res) . ' contrôles réussis' . PHP_EOL;
exit($echecs === 0 ? 0 : 1);
