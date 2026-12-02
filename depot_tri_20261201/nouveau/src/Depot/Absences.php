<?php
declare(strict_types=1);

namespace Mbi\Depot;

/**
 * « PAS DANS LE ONEDRIVE » : une personne a regardé, la pièce n'y est pas. L'analyse ne la cherche plus ; la pièce reste MANQUANTE (elle compte toujours).
 * ⚠️ Annulable (un nouveau dépôt, ou un clic sur « Annuler »). Un fichier JSON par propriétaire ; qui, quand ; clé = famille:id:pièce.
 */
final class Absences
{
    private static function fichier(int $compte): string
    {
        $d = Registre::dossierDeTravail() . '/absences';
        if (!is_dir($d) && !@mkdir($d, 0750, true) && !is_dir($d)) {
            throw new \RuntimeException('Le dossier des absences n’est pas accessible.');
        }

        return $d . '/' . $compte . '.json';
    }

    public static function cle(string $famille, int $id, string $piece): string
    {
        return $famille . ':' . $id . ':' . $piece;
    }

    /** @return array<string,array{par:string,le:string}> */
    public static function lire(int $compte): array
    {
        $f = self::fichier($compte);
        if (!is_file($f)) {
            return [];
        }
        $d = json_decode((string) file_get_contents($f), true);

        return is_array($d) ? $d : [];
    }

    /** @param list<int> $comptes @return array<string,array{par:string,le:string}> */
    public static function deLaFiche(array $comptes): array
    {
        $out = [];
        foreach ($comptes as $c) {
            $out += self::lire((int) $c);
        }

        return $out;
    }

    /** @param callable(array<string,array<string,mixed>>):array<string,array<string,mixed>> $geste */
    private static function modifier(int $compte, callable $geste): void
    {
        $f = self::fichier($compte);
        $verrou = fopen($f . '.verrou', 'c');
        if ($verrou === false || !flock($verrou, LOCK_EX)) {
            throw new \RuntimeException('Les absences sont occupées : réessayez.');
        }
        try {
            $d = $geste(self::lire($compte));
            $tmp = $f . '.tmp';
            if (file_put_contents($tmp, (string) json_encode($d, JSON_UNESCAPED_UNICODE)) === false || !rename($tmp, $f)) {
                throw new \RuntimeException('L’absence n’a pas pu être enregistrée.');
            }
        } finally {
            flock($verrou, LOCK_UN);
            fclose($verrou);
        }
    }

    public static function marquer(int $compte, string $cle, string $par): void
    {
        self::modifier($compte, static function (array $d) use ($cle, $par): array {
            $d[$cle] = ['par' => $par, 'le' => date('c')];

            return $d;
        });
    }

    /** Annule sur TOUS les comptes de la fiche : la marque peut avoir été posée depuis un autre compte du même propriétaire. @param list<int> $comptes */
    public static function annuler(array $comptes, string $cle): void
    {
        foreach ($comptes as $c) {
            if (isset(self::lire((int) $c)[$cle])) {
                self::modifier((int) $c, static function (array $d) use ($cle): array {
                    unset($d[$cle]);

                    return $d;
                });
            }
        }
    }
}
