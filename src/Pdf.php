<?php
declare(strict_types=1);

namespace App;

/**
 * Minimal single-page PDF writer: the official form image as an A4 background, English values placed at
 * configured millimetre coordinates in Helvetica. The Marathi text lives in the raster background,
 * so no Devanagari font shaping is needed. Values are ASCII (enforced by FormSchema), which Helvetica covers.
 *
 * Template config (templates/birth-declaration/<version>/fields.php), per field:
 *   x, y (mm from top-left; y is the text baseline), w (mm), size (pt), min_size, align L|C|R, lines, line_gap (mm)
 *   boxes + pitch (mm): one character per printed box, for "Capital Letter" box rows.
 * Text that cannot fit is never cut off: rendering throws, and confirmation catches that before payment.
 */
final class Pdf
{
    private const PT = 72 / 25.4;

    // Helvetica glyph widths (1/1000 em) for ASCII 32..126, from the standard AFM.
    private const WIDTHS = [278, 278, 355, 556, 556, 889, 667, 191, 333, 333, 389, 584, 278, 333, 278, 278,
        556, 556, 556, 556, 556, 556, 556, 556, 556, 556, 278, 278, 584, 584, 584, 556, 1015,
        667, 667, 722, 722, 667, 611, 778, 722, 278, 500, 667, 556, 833, 722, 778, 667, 778, 722, 667, 611, 722, 667, 944, 667, 667, 611,
        278, 278, 278, 469, 556, 333,
        556, 556, 500, 556, 556, 278, 556, 556, 222, 222, 500, 222, 833, 556, 556, 556, 556, 333, 500, 278, 556, 500, 722, 500, 500, 500,
        334, 260, 334, 584];

    public static function template(string $version = FormSchema::TEMPLATE_VERSION): array
    {
        return require ROOT . "/templates/birth-declaration/$version/fields.php";
    }

    /** @param array $printable output of FormSchema::printable() */
    public static function render(array $printable, bool $calibration = false, ?array $template = null): string
    {
        $t = $template ?? self::template();
        if (!empty($t['placeholder']) && !$calibration && Config::isProduction()) {
            throw new \RuntimeException('The form background is still the placeholder. Add the official scan before going live.');
        }
        [$pageW, $pageH] = $t['page'];
        $ops = [sprintf('q %.2F 0 0 %.2F 0 0 cm /Im1 Do Q', $pageW * self::PT, $pageH * self::PT)];
        if ($calibration) {
            $ops[] = self::grid($pageW, $pageH);
        }
        $ops[] = '0 g';
        foreach ($t['fields'] as $key => $f) {
            $text = $printable[$key] ?? ($calibration ? $key : null);
            if ($calibration) {
                // Red box = the area this field may print into (4.5 mm above the first baseline to 1.5 mm below the last).
                $top = $f['y'] - 4.5;
                $bottom = $f['y'] + (($f['lines'] ?? 1) - 1) * ($f['line_gap'] ?? 5) + 1.5;
                $width = !empty($f['boxes']) ? $f['boxes'] * $f['pitch'] : $f['w'];
                $ops[] = sprintf('1 0 0 RG 0.4 w %.2F %.2F %.2F %.2F re S', $f['x'] * self::PT, ($pageH - $bottom) * self::PT, $width * self::PT, ($bottom - $top) * self::PT);
            }
            if ($text !== null && $text !== '') {
                $ops[] = self::place($key, (string) $text, $f, $pageH);
            }
        }
        return self::build(implode("\n", $ops), self::backgroundJpeg(ROOT . "/templates/birth-declaration/{$t['version']}/{$t['background']}"));
    }

    public static function textWidth(string $text, float $size): float
    {
        $units = 0;
        foreach (str_split($text) as $ch) {
            $o = ord($ch);
            $units += $o >= 32 && $o <= 126 ? self::WIDTHS[$o - 32] : 556;
        }
        return $units * $size / 1000;
    }

    private static function place(string $key, string $text, array $f, float $pageH): string
    {
        $x = $f['x'] * self::PT;
        $w = ($f['w'] ?? 0) * self::PT;
        $size = (float) ($f['size'] ?? 11);

        if (!empty($f['boxes'])) {
            if (strlen($text) > $f['boxes']) {
                throw new UserError(self::overflowMessage($key), 422);
            }
            $out = '';
            foreach (str_split($text) as $i => $ch) {
                $cx = ($f['x'] + ($i + 0.5) * $f['pitch']) * self::PT - self::textWidth($ch, $size) / 2;
                $out .= self::textOp($ch, $size, $cx, ($pageH - $f['y']) * self::PT);
            }
            return $out;
        }

        $maxLines = (int) ($f['lines'] ?? 1);
        $min = (float) ($f['min_size'] ?? 7);
        while (true) {
            $lines = self::wrap($text, $size, $w);
            if ($lines !== null && count($lines) <= $maxLines) {
                break;
            }
            if ($size - 0.5 < $min) {
                throw new UserError(self::overflowMessage($key), 422);
            }
            $size -= 0.5;
        }
        $out = '';
        foreach ($lines as $i => $line) {
            $lw = self::textWidth($line, $size);
            $lx = match ($f['align'] ?? 'L') { 'C' => $x + ($w - $lw) / 2, 'R' => $x + $w - $lw, default => $x };
            $out .= self::textOp($line, $size, $lx, ($pageH - $f['y'] - $i * ($f['line_gap'] ?? 5)) * self::PT);
        }
        return $out;
    }

    private static function overflowMessage(string $key): string
    {
        $label = FormSchema::FIELDS[$key]['label'] ?? $key;
        return "\"$label\" is too long to fit in its space on the form. Please shorten it.";
    }

    /** Greedy word wrap honouring newlines. Returns null when a single word is wider than the box. */
    private static function wrap(string $text, float $size, float $width): ?array
    {
        $lines = [];
        foreach (explode("\n", $text) as $paragraph) {
            $line = '';
            foreach (preg_split('/ +/', trim($paragraph)) as $word) {
                $try = $line === '' ? $word : "$line $word";
                if (self::textWidth($try, $size) <= $width) {
                    $line = $try;
                } elseif ($line === '' || self::textWidth($word, $size) > $width) {
                    return null;
                } else {
                    $lines[] = $line;
                    $line = $word;
                }
            }
            $lines[] = $line;
        }
        return $lines;
    }

    private static function textOp(string $text, float $size, float $x, float $y): string
    {
        $escaped = strtr($text, ['\\' => '\\\\', '(' => '\\(', ')' => '\\)']);
        return sprintf("BT /F1 %.1F Tf %.2F %.2F Td (%s) Tj ET\n", $size, $x, $y, $escaped);
    }

    private static function grid(float $pageW, float $pageH): string
    {
        $ops = '0.6 w';
        for ($mm = 0; $mm <= max($pageW, $pageH); $mm += 5) {
            $gray = $mm % 10 === 0 ? '0.55' : '0.82';
            if ($mm <= $pageW) {
                $ops .= sprintf("\n%s G 0.2 w %.2F 0 m %.2F %.2F l S", $gray, $mm * self::PT, $mm * self::PT, $pageH * self::PT);
            }
            if ($mm <= $pageH) {
                $ops .= sprintf("\n%s G 0.2 w 0 %.2F m %.2F %.2F l S", $gray, ($pageH - $mm) * self::PT, $pageW * self::PT, ($pageH - $mm) * self::PT);
            }
            if ($mm % 10 === 0 && $mm > 0) {
                $ops .= "\n0 0 1 rg " . self::textOp((string) $mm, 5, $mm * self::PT + 1, ($pageH - 3) * self::PT) . self::textOp((string) $mm, 5, 1, ($pageH - $mm) * self::PT + 1) . '0 g';
            }
        }
        return $ops;
    }

    /** @return array{data: string, w: int, h: int, cs: string} */
    private static function backgroundJpeg(string $path): array
    {
        if (!is_file($path)) {
            throw new \RuntimeException('Form background image is missing');
        }
        $info = getimagesize($path) ?: throw new \RuntimeException('Unreadable form background image');
        if ($info[2] === IMAGETYPE_PNG) {
            $img = imagecreatefrompng($path);
            ob_start();
            imagejpeg($img, null, 92);
            $data = (string) ob_get_clean();
            return ['data' => $data, 'w' => $info[0], 'h' => $info[1], 'cs' => 'DeviceRGB'];
        }
        if ($info[2] !== IMAGETYPE_JPEG || ($info['channels'] ?? 3) === 4) {
            throw new \RuntimeException('Form background must be an RGB/greyscale JPEG or a PNG');
        }
        return ['data' => file_get_contents($path), 'w' => $info[0], 'h' => $info[1], 'cs' => ($info['channels'] ?? 3) === 1 ? 'DeviceGray' : 'DeviceRGB'];
    }

    private static function build(string $content, array $img): string
    {
        $stream = gzcompress($content);
        $objects = [
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595.28 841.89] /Resources << /Font << /F1 4 0 R >> /XObject << /Im1 5 0 R >> >> /Contents 6 0 R >>',
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',
            sprintf("<< /Type /XObject /Subtype /Image /Width %d /Height %d /ColorSpace /%s /BitsPerComponent 8 /Filter /DCTDecode /Length %d >>\nstream\n%s\nendstream",
                $img['w'], $img['h'], $img['cs'], strlen($img['data']), $img['data']),
            sprintf("<< /Filter /FlateDecode /Length %d >>\nstream\n%s\nendstream", strlen($stream), $stream),
            '<< /Producer (Birth Declaration Form Helper) >>',
        ];
        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [];
        foreach ($objects as $i => $body) {
            $offsets[] = strlen($pdf);
            $pdf .= ($i + 1) . " 0 obj\n$body\nendobj\n";
        }
        $xref = strlen($pdf);
        $pdf .= 'xref' . "\n0 " . (count($objects) + 1) . "\n0000000000 65535 f \n";
        foreach ($offsets as $offset) {
            $pdf .= sprintf("%010d 00000 n \n", $offset);
        }
        return $pdf . 'trailer' . "\n<< /Size " . (count($objects) + 1) . " /Root 1 0 R /Info 7 0 R >>\nstartxref\n$xref\n%%EOF\n";
    }
}
