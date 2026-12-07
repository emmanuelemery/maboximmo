<?php
declare(strict_types=1);

namespace Mbi\Depot;

/**
 * LE SUIVI DE L'ÉQUIPE (30/11/2026) : par jour et par personne, de quelle heure à quelle heure, combien de mises à jour, lesquelles.
 * ⚠️ UNE PLAGE = des gestes séparés de moins de 30 minutes SUR CETTE PAGE. Elle ne mesure pas le temps de travail (téléphone, courrier, autres logiciels n'y sont pas) : l'écran le dit.
 */
final class Suivi
{
    public const COUPURE = 1800;

    private const FAMILLES = [
        'Documents' => ['document', 'courrier', 'aussi', 'proposition', 'deplacement'],
        'Préavis et lots' => ['preavis', 'preavis_retire', 'vacant', 'occupe', 'vendu', 'perte', 'lot_annule'],
        'Fins de gestion' => ['fin', 'fin_annulee'],
        'Pièces et locataires' => ['statut', 'statut_annule', 'locataire_retire', 'locataire_annule', 'locataire_ajoute', 'locataire_ajout_retire'],
        'Autres' => ['commentaire', 'signalement', 'signalement_traite', 'dossier'],
    ];

    private static function h(string $s): string
    {
        return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
    }

    /** Les plages d'une suite d'instants triés. @param list<\DateTimeImmutable> $instants @return list<array{0:\DateTimeImmutable,1:\DateTimeImmutable}> */
    public static function plages(array $instants): array
    {
        $out = [];
        foreach ($instants as $t) {
            $n = count($out);
            if ($n > 0 && $t->getTimestamp() - $out[$n - 1][1]->getTimestamp() < self::COUPURE) {
                $out[$n - 1][1] = $t;
            } else {
                $out[] = [$t, $t];
            }
        }

        return $out;
    }

    private static function duree(int $secondes): string
    {
        $m = (int) round($secondes / 60);

        return $m < 60 ? $m . ' min' : intdiv($m, 60) . ' h ' . sprintf('%02d', $m % 60);
    }

    /** @param list<array<string,mixed>> $lignes @return array{maj:int,refus:int,vues:int,familles:array<string,int>,plages:list<array{0:\DateTimeImmutable,1:\DateTimeImmutable}>,secondes:int} */
    public static function bilan(array $lignes): array
    {
        $familles = array_fill_keys(array_keys(self::FAMILLES), 0);
        $maj = $refus = $vues = 0;
        $instants = [];
        foreach ($lignes as $l) {
            // un code demandé ne prouve pas une présence sur la page : il n'ouvre pas de plage
            if (!in_array($l['geste'], ['code', 'code_echec'], true)) {
                $instants[] = $l['quand'];
            }
            if (!($l['reussi'] ?? true)) {
                $refus++;
                continue;
            }
            if (in_array($l['geste'], Journal::CONSULTATIONS, true)) {
                $vues += in_array($l['geste'], ['liste', 'fiche', 'document_vu'], true) ? 1 : 0;
                continue;
            }
            foreach (self::FAMILLES as $nom => $gestes) {
                if (in_array($l['geste'], $gestes, true)) {
                    $familles[$nom]++;
                    $maj++;
                }
            }
        }
        $plages = self::plages($instants);

        return ['maj' => $maj, 'refus' => $refus, 'vues' => $vues, 'familles' => $familles, 'plages' => $plages,
                'secondes' => array_sum(array_map(static fn (array $p): int => $p[1]->getTimestamp() - $p[0]->getTimestamp(), $plages))];
    }

    /** @param list<array<string,mixed>> $lignes de `Journal::lire` */
    public static function rendre(array $lignes, int $jours): string
    {
        $noms = [];
        foreach (ConnexionCode::PERSONNES as $id) {
            $noms[$id] = (string) Reglages::MEMBRES[$id]['nom'];
        }
        $parJour = [];
        $parPersonne = array_fill_keys(array_keys($noms), []);
        foreach ($lignes as $l) {
            $qui = (int) $l['qui'];
            if (!isset($noms[$qui])) {
                continue;
            }
            $parJour[$l['quand']->format('Y-m-d')][$qui][] = $l;
            $parPersonne[$qui][] = $l;
        }
        krsort($parJour);

        $entete = '<tr><th>Personne</th><th>Mises à jour</th>' . implode('', array_map(static fn (string $f): string => '<th>' . $f . '</th>', array_keys(self::FAMILLES))) . '<th>Consultations</th><th>Refus</th>';

        $total = '';
        foreach ($noms as $id => $nom) {
            $b = self::bilan($parPersonne[$id]);
            $joursVus = count(array_filter($parJour, static fn (array $j): bool => isset($j[$id])));
            $total .= '<tr><td><b>' . self::h($nom) . '</b></td><td class="n"><b>' . $b['maj'] . '</b></td>' . implode('', array_map(static fn (int $n): string => '<td class="n">' . $n . '</td>', $b['familles']))
                . '<td class="n">' . $b['vues'] . '</td><td class="n">' . $b['refus'] . '</td><td class="n">' . $joursVus . '</td></tr>';
        }

        $blocs = '';
        foreach ($parJour as $jour => $personnes) {
            $blocs .= '<h2>' . date('d/m/Y', (int) strtotime($jour)) . '</h2>';
            foreach ($noms as $id => $nom) {
                if (!isset($personnes[$id])) {
                    $blocs .= '<p class="rien">' . self::h($nom) . ' : aucune activité sur la page.</p>';
                    continue;
                }
                $b = self::bilan($personnes[$id]);
                $plages = implode(' · ', array_map(static fn (array $p): string => $p[0]->format('H:i') . ' → ' . $p[1]->format('H:i'), $b['plages']));
                $de = $b['plages'] === [] ? '' : 'de ' . $b['plages'][0][0]->format('H:i') . ' à ' . $b['plages'][count($b['plages']) - 1][1]->format('H:i');
                $detail = '';
                foreach ($personnes[$id] as $l) {
                    $detail .= '<tr class="' . (($l['reussi'] ?? true) ? '' : 'refus') . '"><td>' . $l['quand']->format('H:i:s') . '</td><td>' . self::h(Journal::LIBELLES[$l['geste']] ?? (string) $l['geste'])
                        . (($l['reussi'] ?? true) ? '' : ' (refusé)') . '</td><td>' . self::h((string) ($l['proprietaire'] ?? '')) . '</td><td>' . self::h((string) ($l['detail'] ?? '')) . (($l['motif'] ?? '') !== '' ? '<br><b>Motif :</b> ' . self::h((string) $l['motif']) : '') . '</td><td>' . self::h((string) ($l['comment'] ?? '')) . '</td></tr>';
                }
                $familles = [];
                foreach ($b['familles'] as $f => $n) {
                    if ($n > 0) {
                        $familles[] = $f . ' ' . $n;
                    }
                }
                $blocs .= '<details><summary><b>' . self::h($nom) . '</b><span>' . ($de === '' ? 'code demandé, pas de connexion' : $de) . '</span><span><b>' . $b['maj'] . '</b> mise' . ($b['maj'] > 1 ? 's' : '') . ' à jour'
                    . ($familles === [] ? '' : ' (' . implode(', ', $familles) . ')') . '</span>' . ($plages === '' ? '' : '<span class="plages">Plages : ' . $plages . ' — ' . self::duree($b['secondes']) . '</span>') . '</summary>'
                    . '<div class="defile"><table><tr><th>Heure</th><th>Action</th><th>Propriétaire</th><th>Détail</th><th>Comment</th></tr>' . $detail . '</table></div></details>';
            }
        }

        $choix = '';
        foreach ([1 => 'Aujourd’hui', 7 => '7 jours', 14 => '14 jours', 31 => '31 jours'] as $n => $titre) {
            $choix .= '<a class="' . ($n === $jours ? 'on' : '') . '" href="/depot/suivi?jours=' . $n . '">' . $titre . '</a>';
        }

        $peaufiner = self::peaufiner();

        return '<!doctype html><html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex"><title>Suivi de l’équipe — Dépôt de documents</title>'
            . '<style>body{margin:0;padding:18px 22px 40px;font:14px/1.45 system-ui,sans-serif;color:#1d2433;background:#eef2f5}h1{font-size:20px;margin:6px 0 12px}h2{font-size:15px;margin:22px 0 8px}'
            . 'nav a{display:inline-block;margin:0 6px 6px 0;padding:5px 13px;border:1px solid #c9d3dc;border-radius:999px;background:#fff;text-decoration:none;color:inherit}nav a.on{background:#435867;color:#fff;border-color:#435867}'
            . '.carte{background:#fff;border:1px solid #dde4ea;border-radius:12px;padding:4px 12px 10px}.defile{overflow-x:auto}table{border-collapse:collapse;width:100%;font-size:13px}th,td{text-align:left;padding:6px 9px;border-top:1px solid #e8edf1;vertical-align:top}th{font-size:12px;color:#5c6878}td.n{text-align:right}'
            . 'details{background:#fff;border:1px solid #dde4ea;border-radius:10px;margin:6px 0;padding:0 12px}summary{cursor:pointer;display:flex;flex-wrap:wrap;gap:4px 18px;padding:9px 0}summary b:first-child{min-width:150px}.plages{flex-basis:100%;font-size:12.5px;color:#5c6878}'
            . 'tr.refus td{color:#9a3324}.rien{margin:4px 0;color:#7b8594;font-size:13px}.legende{font-size:12.5px;color:#5c6878}</style></head><body>'
            . '<p><a href="/depot">← Retour au dépôt</a></p><h1>Suivi de l’équipe · dépôt de documents</h1><nav>' . $choix . '</nav>'
            . '<p class="legende">Heures de Paris. Une plage réunit des gestes séparés de moins de 30 minutes <b>sur cette page</b> : ce n’est pas un temps de travail (téléphone, courrier et autres logiciels n’y figurent pas). Cliquez sur une personne pour voir chaque action.</p>'
            . '<div class="carte defile"><table>' . $entete . '<th>Jours avec activité</th></tr>' . $total . '</table></div>'
            . ($blocs === '' ? '<p class="rien">Aucune activité enregistrée sur la période. Le journal démarre à la mise en ligne de ce suivi.</p>' : $blocs) . $peaufiner . '</body></html>';
    }

    /** LA TRACE DES PIÈCES À PEAUFINER : « pas en notre possession » et « pas à jour » encore posés (comptées effectuées, mais pas dans le dossier). */
    private static function peaufiner(): string
    {
        try {
            $l = Statuts::peaufiner();
        } catch (\Throwable $e) {
            return '';
        }
        $noms = [];
        foreach ($l as $x) {
            $noms[(int) $x['compte']] ??= '';
        }
        $lignes = '';
        foreach ($l as $x) {
            [$famille, $id, $piece] = explode(':', (string) $x['cle']) + [1 => '', 2 => ''];
            $lignes .= '<tr><td><a href="/depot?compte=' . (int) $x['compte'] . '">compte ' . (int) $x['compte'] . '</a></td><td>' . self::h($famille . ' · ' . $piece) . '</td><td>' . self::h(Statuts::LIBELLES[$x['statut']] ?? (string) $x['statut'])
                . '</td><td>' . self::h((string) $x['par']) . '</td><td>' . date('d/m/Y', (int) strtotime((string) $x['le'])) . '</td></tr>';
        }

        return '<h2>Pièces à peaufiner (' . count($l) . ')</h2><p class="legende">Posées par l’équipe : comptées comme effectuées, mais le document n’est pas (ou plus) à jour dans le dossier.</p>'
            . ($lignes === '' ? '<p class="rien">Aucune pièce à peaufiner pour l’instant.</p>' : '<div class="carte defile"><table><tr><th>Propriétaire</th><th>Pièce</th><th>Statut</th><th>Par</th><th>Le</th></tr>' . $lignes . '</table></div>');
    }
}
