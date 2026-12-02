<?php
// DOUBLURES pour essayer la page hors serveur : de FAUX propriétaires, un FAUX OneDrive, aucune base. Le code essayé (Depot\*, PiecesGestionVue) est le vrai.
namespace Mbi\Acces {
    final class Identite {
        public function __construct(public int $idLocal = 0) {}
        public static function deSession(array $s): self { return new self((int) ($s['id_local'] ?? 0)); }
    }
    final class Portee {
        public static array $prets = []; public static array $journal = [];
        public static function preter(int $id, array $a): void { self::$journal[] = [$id, $a]; if ($a === []) { unset(self::$prets[$id]); } else { self::$prets[$id] = $a; } }
    }
    final class Lecture {
        public static function ligne(Identite $m, string $table, array $c): ?array {
            $d = [
                'agences' => [1 => ['id' => 1, 'id_societe' => 2, 'code_agence' => '63-1', 'nom' => 'Agence Riom'], 2 => ['id' => 2, 'id_societe' => 2, 'code_agence' => '63-2', 'nom' => 'Agence Chamalières'], 9 => ['id' => 9, 'id_societe' => 1, 'code_agence' => '69-2', 'nom' => 'Agence Lyon'], 8 => ['id' => 8, 'id_societe' => 1, 'code_agence' => '63-1', 'nom' => 'Autre société']],
                'mandants' => [10 => ['id' => 10, 'id_agence' => 1, 'libelle' => 'DURAND Paul'], 11 => ['id' => 11, 'id_agence' => 2, 'libelle' => 'MARTIN Sophie'], 90 => ['id' => 90, 'id_agence' => 9, 'libelle' => 'PROPRIETAIRE DE LYON']],
            ];
            return $d[$table][(int) $c['id']] ?? null;
        }
    }
}

namespace Mbi\Ui {
    final class Jeton {
        public static function poser(): string { return 'jeton-essai'; }
        public static function verifier(?string $j): bool { return $j === 'jeton-essai'; }
    }
    final class GedDepot {
        // une personne trop largement habilitée : elle lit AUSSI Lyon — la page ne doit pas en tenir compte
        public static function perimetres($i): array { return [['id' => 1, 'nom' => 'Agence Riom'], ['id' => 2, 'nom' => 'Agence Chamalières'], ['id' => 9, 'nom' => 'Agence Lyon'], ['id' => 8, 'nom' => 'Autre société']]; }
        public static function refusEnvoi(?array $f, int $n): ?string { return $f === null || ($f['error'] ?? 1) !== 0 ? 'Aucun fichier reçu.' : null; }
        public static function journalLecture($i, array $d, string $a): void {}
        public static array $classes = [];
        public static bool $refuse = false;
        public static function deposer(...$a): array { if (self::$refuse) { throw new \DomainException('Ce fichier est déjà dans la GED sur cet élément.'); } self::$classes[] = $a; return ['id' => 900 + count(self::$classes), 'nom_fichier' => 'x.pdf', 'liens' => 1]; }
    }
}

namespace Mbi\Ged {
    final class PiecesGestion {
        public const DIAG_CLES = ['dpe', 'erp'];
        public const DIAGNOSTICS = ['diagnostic_dpe' => ['DPE', ['dpe']], 'diagnostic_erp' => ['État des risques', ['erp']]];
        public static array $depots = [];
        public static int $fiches = 0;
        public static array $bailSigne = [];
        public static function depot(string $famille, string $cle): ?array {
            $t = ['proprietaire/mandat' => ['MANDANT', ['mandat_gestion' => 'Mandat de gestion']], 'proprietaire/rib' => ['MANDANT', ['rib' => 'RIB']],
                  'lot/tf' => ['BIEN', ['taxe_fonciere' => 'Avis de taxe foncière']], 'locataire/bail' => ['OCCUPATION', ['bail' => 'Bail']], 'locataire/preavis' => ['OCCUPATION', ['conge' => 'Préavis de départ']], 'locataire/identite' => ['TIERS', ['cni' => 'Pièce d’identité']]];
            return $t[$famille . '/' . $cle] ?? null;
        }
        public static function pour($moi, int $compte): ?array {
            self::$fiches++;
            $noms = [10 => 'DURAND Paul', 11 => 'MARTIN Sophie', 90 => 'PROPRIETAIRE DE LYON'];
            if (!isset($noms[$compte])) { return null; }
            $p = static fn (string $cle, string $lib, array $docs = []): array => ['cle' => $cle, 'libelle' => $lib, 'compte' => true, 'multiple' => false, 'datee' => false, 'cause' => null, 'etat' => $docs === [] ? 'manquantes' : 'valides', 'documents' => $docs];
            $doc = static fn (int $id, string $nom): array => ['id' => $id, 'nom' => $nom, 'date' => '2026-01-12', 'depot' => '2026-11-20'];
            $bloc = static fn (string $f, string $nom, string $st, array $ancres, array $pieces): array => ['famille' => $f, 'nom' => $nom, 'sous_titre' => $st, 'url' => '/tiers/360?id=1', 'ancres' => $ancres, 'pieces' => $pieces,
                'attendues' => count($pieces), 'valides' => count(array_filter($pieces, static fn (array $x): bool => $x['etat'] === 'valides'))];
            $prop = $bloc('proprietaire', $noms[$compte], 'Propriétaire', ['MANDANT' => $compte], [$p('mandat', 'Mandat de gestion', [$doc($compte * 100 + 1, 'Mandat de gestion signé')]), $p('rib', 'RIB')]);
            $loc = $bloc('locataire', 'Locataire d’essai', 'Locataire', ['TIERS' => 700, 'OCCUPATION' => $compte * 100 + 7], [$p('bail', 'Bail', in_array($compte, self::$bailSigne, true) ? [$doc(777, 'Bail d’essai')] : []), $p('identite', 'Pièce d’identité')]);
            $lot = $bloc('lot', 'Appartement T3', 'Résidence d’essai', ['BIEN' => $compte * 100 + 5], [$p('tf', 'Taxe foncière')]) + ['local' => false, 'locataires' => [$loc]];
            return ['compte' => ['id' => $compte], 'proprietaire' => $prop, 'immeubles' => [], 'biens' => [$lot], 'attendues' => 4, 'valides' => 1, 'pct' => 25.0];
        }
        public static function deposer($m, string $f, string $c, int $id, string $t, ?string $d, array $fic, int $ag = 0): array {
            self::$depots[] = [$f, $c, $id, $ag];
            return ['id' => 5000, 'nom_fichier' => 'ESSAI_' . ($fic['name'] ?? 'fichier'), 'liens' => 2];
        }
    }
    final class Remplissage {
        public static function liste($m, string $f, ?int $agence = null): array {
            $l = [1 => [['nom' => 'DURAND Paul', 'url' => '/bailleurs/360?compte=10', 'pct' => 25.0, 'attendues' => 4, 'valides' => 1]],
                  2 => [['nom' => 'MARTIN Sophie', 'url' => '/bailleurs/360?compte=11', 'pct' => 25.0, 'attendues' => 4, 'valides' => 1]],
                  9 => [['nom' => 'PROPRIETAIRE DE LYON', 'url' => '/bailleurs/360?compte=90', 'pct' => 0.0, 'attendues' => 4, 'valides' => 0]]];
            $l = array_map(static fn (array $g): array => array_map(static fn (array $x): array => $x + ['pieces' => [['libelle' => 'Mandat de gestion', 'etat' => 'valides'], ['libelle' => 'RIB', 'etat' => 'manquantes']]], $g), $l);
            return $l[$agence] ?? array_merge(...array_values($l));
        }
    }
    final class PiecesAuto {
        public static function normaliser(string $s): string { $s = strtr(mb_strtolower($s, 'UTF-8'), ['à' => 'a', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ù' => 'u', 'ô' => 'o', 'î' => 'i', 'ç' => 'c', '’' => ' ', '\'' => ' ']); return trim((string) preg_replace('/[^a-z0-9]+/', ' ', $s)); }
        public static function mots(string $s): array { return array_values(array_unique(array_filter(explode(' ', self::normaliser($s)), static fn (string $m): bool => strlen($m) >= 2 && !ctype_digit($m)))); }
        public static function date(string $n): ?string { return null; }
        public static function deviner(string $n): ?array { $x = self::normaliser($n); foreach (['rib' => ['proprietaire', 'rib', 'rib'], 'fonciere' => ['lot', 'tf', 'taxe_fonciere'], 'bail' => ['locataire', 'bail', 'bail']] as $m => $r) { if (str_contains($x, $m)) { return $r; } } return null; }
        public static function dossiersDuProprietaire(string $nom, array $enfants): array { return array_values(array_filter($enfants, static fn (array $e): bool => strtok(strtolower($nom), ' ') === strtok(strtolower($e['name']), ' '))); }
    }
    final class Liste {
        public static array $mandants = [['id' => 10, 'id_agence' => 1, 'libelle' => 'DURAND Paul', 'date_fin' => null], ['id' => 11, 'id_agence' => 2, 'libelle' => 'MARTIN Sophie', 'date_fin' => null]];
        public static array $mandats = [10 => [['type_code' => 'gestion', 'date_debut' => '2020-01-01', 'date_fin' => null]], 11 => [['type_code' => 'gestion', 'date_debut' => null, 'date_fin' => null]], 90 => [['type_code' => 'gestion', 'date_debut' => null, 'date_fin' => null]]];
        public static array $baux = [];   // essais : bien => lignes de bail
        public static function parmi($m, string $t, string $c, array $v): array {
            $occ = static fn (int $b): array => ['id' => $b + 2, 'id_bien' => $b, 'id_occupation' => $b + 2, 'date_debut' => '2020-01-01', 'date_fin' => null, 'loyer_hc' => '620.00', 'charges' => '30.00', 'periodicite' => 'mensuelle', 'loyer_au' => '2026-09-30'];
            if ($t === 'baux') { $o = []; foreach ($v as $b) { foreach (self::$baux[$b] ?? [$occ((int) $b)] as $l) { $o[] = $l; } } return $o; }
            if ($t === 'biens' && $c === 'id_mandant') { return array_map(static fn (int $i): array => ['id' => $i * 100 + 5, 'id_mandant' => $i, 'id_immeuble' => 1, 'designation' => 'Appartement T3', 'nature_code' => 'appartement', 'date_fin' => null, 'vendu' => 0], $v); }
            if ($t === 'occupation_occupants') { return array_map(static fn (int $i): array => ['id_occupation' => $i, 'id_tiers' => 700, 'date_debut' => null, 'date_fin' => null], $v); }
            return match ($t) { 'mandats' => self::$mandats[$v[0]] ?? [], 'mandants' => self::$mandants, 'biens' => array_map(static fn (int $b): array => ['id' => $b, 'id_immeuble' => $b + 1], $v), default => [] }; }
    }
    final class LienLocation {
        public static array $faits = [];
        public static function lier($m, int $doc, int $occupation): int { self::$faits[] = [$doc, $occupation]; return 3; }
    }
    final class DriveSyndic {
        /** id => [nom, parent, dossier?] */
        public const ARBRE = ['RACINE' => ['Gestion', null, true], 'RUB' => ['00 - PROPRIETAIRES', 'RACINE', true], 'DUR' => ['DURAND Paul', 'RUB', true], 'MAR' => ['MARTIN Sophie', 'RUB', true],
            'DURSUB' => ['Bail et états des lieux', 'DUR', true], 'DURF1' => ['bail_signe.pdf', 'DURSUB', false], 'DURF2' => ['taxe fonciere 2026.pdf', 'DUR', false], 'MARF1' => ['rib_martin.pdf', 'MAR', false]];
        public static function idValide(string $i): bool { return (bool) preg_match('/^[A-Z0-9]{2,}$/', $i); }
        public static int $controles = 0;
        public static function appartient(string $i, array $racines): bool { self::$controles++; for (; $i !== null && isset(self::ARBRE[$i]); $i = self::ARBRE[$i][1]) { if (in_array($i, $racines, true)) { return true; } } return false; }
        public static function enfants(string $p): array { $o = []; foreach (self::ARBRE as $id => [$n, $par, $d]) { if ($par === $p) { $o[] = ['id' => $id, 'name' => $n, 'dossier' => $d, 'taille' => $d ? 0 : 20480, 'modifie' => '', 'genre' => $d ? 'dossier' : 'pdf']; } } return $o; }
        public static function element(string $i): ?array { $e = self::ARBRE[$i] ?? null; return $e === null ? null : ['id' => $i, 'name' => $e[0], 'genre' => $e[2] ? 'dossier' : 'pdf', 'taille' => 20480, 'webUrl' => '']; }
        public static function envoyer(string $i, string $n, bool $pdf, ?string $r): void { echo 'FICHIER:' . $i; }
    }
    final class DriveGestion {
        public const TAILLE_MAX = 62914560;
        public static function sourceDuCompte($m, int $c): ?array { return ['libelle' => 'Gestion Riom', 'chemin' => 'x', 'agence' => 'Agence Riom']; }
        public static function racineId(string $c): string { return 'RACINE'; }
        public static ?array $force = null;
        public static int $recherches = 0;
        public static function dossierDuProprietaire(string $n, string $r): ?array { self::$recherches++; if (self::$force !== null) { return self::$force; } return str_starts_with($n, 'DURAND') ? ['id' => 'DUR', 'nom' => 'DURAND Paul', 'chemin' => [], 'autres' => 0] : null; }
        public static array $candidats = [];
        public static function dossiersAuNom(string $n, string $r): array { return self::$candidats; }
        public static function telecharger(string $i): array { return ['name' => DriveSyndic::ARBRE[$i][0], 'tmp_name' => '/nul', 'error' => 0, 'size' => 1, 'type' => 'application/pdf']; }
    }
    final class Fiche { public static function ligne($m, int $id): ?array { return ['id' => $id, 'nom_fichier' => 'mandat.pdf', 'nom_origine' => 'mandat.pdf']; } }
    final class Apercu { public static function voie(string $n): array { return ['voie' => 'autre']; } public static function fichier(array $d): array { return ['voie' => 'refus', 'chemin' => null, 'pourquoi' => 'Pas d’aperçu dans l’essai.']; } }
    final class Diffusion {}
}

namespace Mbi\Mail {
    final class Smtp { public static function envoyer(array $a, string $s, string $c): string { throw new \LogicException('les essais branchent leur propre envoi'); } }
    final class EnvoiAvecGed { public static array $envois = []; public static bool $panne = false;
        public static function envoyer($m, array $a, array $cc, string $s, string $c, array $docs): string { if (self::$panne) { throw new \DomainException('boîte non reliée'); } self::$envois[] = [$a, $s]; return 'ok'; } }
}

namespace {
    $nouveau = dirname(__DIR__) . '/nouveau/src';
    require $nouveau . '/Ui/PiecesGestionVue.php';
    foreach (['Journal', 'Suivi', 'Reglages', 'Noms', 'Etats', 'Loyers', 'Vacances', 'Porte', 'Registre', 'Chrono', 'Vus', 'Ocr', 'Confirmation', 'Analyses', 'Candidats', 'Analyseur', 'Groupe', 'ConnexionCode', 'PageConnexionCode', 'Avis', 'Page', 'Controleur'] as $c) { require $nouveau . '/Depot/' . $c . '.php'; }
    /** Les sessions d'essai. */
    function session_essai(string $qui): array {
        $s = ['superadmin' => [113, 'emmanuel.emery@regie-emery.com'], 'noa' => [186, 'noa@emery.immo'], 'melissa' => [167, 'melissa@emery.immo'], 'autre' => [5, 'quelquun@exemple.test']][$qui];
        return ['id_local' => $s[0], 'email' => $s[1], 'impersonating' => false];
    }
}
