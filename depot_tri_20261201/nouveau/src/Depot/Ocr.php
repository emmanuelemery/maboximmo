<?php
declare(strict_types=1);

namespace Mbi\Depot;

/**
 * LIRE UN SCAN : le texte du PDF s'il en a un, sinon l'OCR de ses premières pages (tesseract, en français, sur le serveur).
 * ⚠️ AUCUN DOCUMENT NE SORT DU SERVEUR. Aucun shell : les outils reçoivent un tableau. Les fichiers de travail sont effacés quoi qu'il arrive.
 * ⚠️ UN SEUL CŒUR (`OMP_THREAD_LIMIT=1`) : la machine en a deux, la page reste servie pendant l'analyse.
 */
final class Ocr
{
    public const PAGES_MAX = 2;
    public const POINTS = 200;
    private const DELAI = 90;

    /** @return array{texte:string,methode:string,pages:int} ; texte vide = illisible, jamais deviné */
    public static function lire(string $chemin, string $nom, int $pagesMax = self::PAGES_MAX, bool $redresser = false): array
    {
        $ext = strtolower(pathinfo($nom, PATHINFO_EXTENSION));
        $dossier = sys_get_temp_dir() . '/depot_ocr_' . bin2hex(random_bytes(6));
        if (!mkdir($dossier, 0700)) {
            throw new \RuntimeException('Impossible de préparer la lecture.');
        }
        try {
            if ($ext === 'pdf') {
                $texte = self::outil(['pdftotext', '-layout', '-f', '1', '-l', (string) $pagesMax, $chemin, '-']);
                if (mb_strlen(trim($texte)) >= 200) {
                    return ['texte' => $texte, 'methode' => 'texte du PDF', 'pages' => $pagesMax];
                }
                self::outil(['pdftoppm', '-r', (string) self::POINTS, '-gray', '-png', '-f', '1', '-l', (string) $pagesMax, $chemin, $dossier . '/p']);
                $images = glob($dossier . '/p*.png') ?: [];
            } elseif (in_array($ext, ['jpg', 'jpeg', 'png', 'tif', 'tiff', 'bmp', 'webp'], true)) {
                $images = [$chemin];
            } else {
                return ['texte' => '', 'methode' => 'format non lu', 'pages' => 0];
            }
            sort($images);
            $texte = '';
            foreach (array_slice($images, 0, $pagesMax) as $image) {
                $texte .= self::outil(array_merge(['tesseract', $image, 'stdout', '-l', 'fra'], $redresser ? ['--psm', '1'] : [])) . "\n";
            }

            return ['texte' => $texte, 'methode' => 'OCR', 'pages' => min(count($images), $pagesMax)];
        } finally {
            array_map('unlink', glob($dossier . '/*') ?: []);
            @rmdir($dossier);
        }
    }

    /** @param list<string> $commande */
    private static function outil(array $commande): string
    {
        $env = ['OMP_THREAD_LIMIT' => '1', 'PATH' => (string) (getenv('PATH') ?: '/usr/bin:/bin'), 'LANG' => 'C.UTF-8'];
        $p = proc_open(array_merge(['timeout', (string) self::DELAI], $commande), [1 => ['pipe', 'w'], 2 => ['file', '/dev/null', 'w']], $tubes, null, $env);
        if (!is_resource($p)) {
            return '';
        }
        $sortie = (string) stream_get_contents($tubes[1]);
        fclose($tubes[1]);
        proc_close($p);

        return $sortie;
    }
}
