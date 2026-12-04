<?php

namespace Modules\Dashboards\Support;

/**
 * Losango oficial da meta em PNG. Os arquivos meta-N.png sÃ£o o desenho inteiro;
 * os traÃ§os brancos ficam sÃ³ como reserva.
 */
final class GoalDiamondPng
{
    /** @var array<string, string> */
    private static array $uris = [];

    private const MARK_FILES = [
        '1' => 'meta-1.png',
        '2' => 'meta-2.png',
        '3' => 'meta-3.png',
        '4' => 'meta-4.png',
        '5' => 'meta-5.png',
        '6.1' => 'meta-6-1.png',
        '6.2' => 'meta-6-2.png',
    ];

    private const ICON_FILES = [
        '1' => 'meta-1-identificacao-branco.png',
        '2' => 'meta-2-comunicacao-branco.png',
        '3' => 'meta-3-medicamentos-branco.png',
        '4' => 'meta-4-cirurgia-segura-branco.png',
        '5' => 'meta-5-higiene-maos-branco.png',
        '6.1' => 'meta-6-1-queda-branco.png',
        '6.2' => 'meta-6-2-lesao-pressao-branco.png',
    ];

    /** @return non-empty-string data URI */
    public static function dataUri(string $barHex, string $textHex, string $icon): string
    {
        $mark = self::MARK_FILES[$icon] ?? null;
        $markPath = $mark ? dirname(__DIR__).'/resources/goal-icons/'.$mark : null;
        if ($markPath && is_file($markPath)) {
            $key = 'mark:'.$icon;
            if (isset(self::$uris[$key])) {
                return self::$uris[$key];
            }

            if (!function_exists('imagecreatefrompng')) {
                $png = file_get_contents($markPath);
                if ($png === false) {
                    throw new \RuntimeException('Não foi possível carregar o ícone da meta.');
                }

                return self::$uris[$key] = 'data:image/png;base64,'.base64_encode($png);
            }

            return self::$uris[$key] = self::flattenPng($markPath);
        }

        if (!function_exists('imagecreatetruecolor')) {
            $fill = preg_match('/^#?[0-9a-fA-F]{6}$/', $barHex) === 1 ? '#'.ltrim($barHex, '#') : '#25335d';
            $label = htmlspecialchars($icon, ENT_QUOTES | ENT_XML1, 'UTF-8');
            $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="100" height="100" viewBox="0 0 100 100"><path fill="'.$fill.'" d="M50 4 96 50 50 96 4 50Z"/><text x="50" y="56" fill="#fff" font-family="sans-serif" font-size="15" font-weight="700" text-anchor="middle">'.$label.'</text></svg>';

            return 'data:image/svg+xml;base64,'.base64_encode($svg);
        }

        $key = $barHex."\0".$textHex."\0".$icon;
        if (isset(self::$uris[$key])) {
            return self::$uris[$key];
        }

        $size = 100;
        $im = imagecreatetruecolor($size, $size);
        // Fundo branco (Dompdf costuma pintar alpha como preto).
        $white = imagecolorallocate($im, 255, 255, 255);
        imagefill($im, 0, 0, $white);

        $bar = self::color($im, $barHex);

        // Losango arredondado â‰ˆ square rotacionado 45Â° (mesmo do app).
        $points = [50, 12, 88, 50, 50, 88, 12, 50];
        imagefilledpolygon($im, $points, $bar);
        imagesetthickness($im, 1);
        imagepolygon($im, $points, $bar);

        self::drawIcon($im, $icon, $textHex, 50, 50, 44);

        ob_start();
        imagepng($im);
        $png = ob_get_clean() ?: '';
        imagedestroy($im);

        return self::$uris[$key] = 'data:image/png;base64,'.base64_encode($png);
    }

    /** @param \GdImage $im */
    private static function color($im, string $hex): int
    {
        $hex = ltrim($hex, '#');
        if (strlen($hex) === 3) {
            $hex = $hex[0].$hex[0].$hex[1].$hex[1].$hex[2].$hex[2];
        }
        $r = hexdec(substr($hex, 0, 2));
        $g = hexdec(substr($hex, 2, 2));
        $b = hexdec(substr($hex, 4, 2));

        return imagecolorallocate($im, $r, $g, $b);
    }

    private static function flattenPng(string $path): string
    {
        $src = imagecreatefrompng($path);
        $box = 160;
        $out = imagecreatetruecolor($box, $box);
        $white = imagecolorallocate($out, 255, 255, 255);
        imagefill($out, 0, 0, $white);
        imagealphablending($out, true);
        imagecopyresampled($out, $src, 0, 0, 0, 0, $box, $box, imagesx($src), imagesy($src));
        ob_start();
        imagepng($out);
        $png = ob_get_clean() ?: '';
        imagedestroy($src);
        imagedestroy($out);

        return 'data:image/png;base64,'.base64_encode($png);
    }

    /** @param \GdImage $im */
    private static function drawIcon($im, string $icon, string $textHex, int $cx, int $cy, int $box): void
    {
        $file = self::ICON_FILES[$icon] ?? null;
        $path = $file ? dirname(__DIR__).'/resources/goal-icons/'.$file : null;
        if ($path && is_file($path)) {
            self::blitTintedPng($im, $path, $textHex, $cx, $cy, $box);

            return;
        }

        // Fallback simples se o asset sumir.
        $ink = self::color($im, $textHex);
        imageellipse($im, $cx, $cy, 28, 28, $ink);
        imageellipse($im, $cx, $cy, 16, 16, $ink);
        imagefilledellipse($im, $cx, $cy, 4, 4, $ink);
    }

    /**
     * Cola o PNG branco (traÃ§o branco + fundo transparente) no losango,
     * recolorindo o traÃ§o para $textHex e preservando o alpha.
     *
     * @param \GdImage $dest
     */
    private static function blitTintedPng($dest, string $path, string $textHex, int $cx, int $cy, int $box): void
    {
        $src = @imagecreatefrompng($path);
        if (! $src) {
            return;
        }

        imagealphablending($src, false);
        imagesavealpha($src, true);

        $sw = imagesx($src);
        $sh = imagesy($src);
        $scaled = imagecreatetruecolor($box, $box);
        imagealphablending($scaled, false);
        imagesavealpha($scaled, true);
        $clear = imagecolorallocatealpha($scaled, 0, 0, 0, 127);
        imagefilledrectangle($scaled, 0, 0, $box, $box, $clear);
        imagecopyresampled($scaled, $src, 0, 0, 0, 0, $box, $box, $sw, $sh);
        imagedestroy($src);

        $hex = ltrim($textHex, '#');
        if (strlen($hex) === 3) {
            $hex = $hex[0].$hex[0].$hex[1].$hex[1].$hex[2].$hex[2];
        }
        $tr = hexdec(substr($hex, 0, 2));
        $tg = hexdec(substr($hex, 2, 2));
        $tb = hexdec(substr($hex, 4, 2));

        $x0 = (int) round($cx - $box / 2);
        $y0 = (int) round($cy - $box / 2);

        imagealphablending($dest, true);
        for ($y = 0; $y < $box; $y++) {
            for ($x = 0; $x < $box; $x++) {
                $c = imagecolorat($scaled, $x, $y);
                $a = ($c >> 24) & 0x7F;
                if ($a >= 127) {
                    continue;
                }
                // GD alpha 0=opaco â€¦ 127=transparente â†’ misturar sobre o losango.
                $opacity = 1 - ($a / 127);
                // TraÃ§o Ã© branco (ou quase); intensidade do branco vira cobertura.
                $r = ($c >> 16) & 0xFF;
                $g = ($c >> 8) & 0xFF;
                $b = $c & 0xFF;
                $luma = ($r + $g + $b) / (255 * 3);
                $cover = $opacity * $luma;
                if ($cover < 0.02) {
                    continue;
                }
                $ink = imagecolorallocatealpha(
                    $dest,
                    $tr,
                    $tg,
                    $tb,
                    (int) round((1 - $cover) * 127)
                );
                imagesetpixel($dest, $x0 + $x, $y0 + $y, $ink);
            }
        }

        imagedestroy($scaled);
    }
}
