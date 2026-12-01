<?php
/**
 * A small PDF writer for receipts: one page, text in embedded TrueType fonts (so ₱, ñ and é print correctly),
 * lines, boxes and simple vector drawings. No libraries needed.
 *
 * Coordinates are in points (1/72 inch) from the TOP-left corner of the page.
 * Fonts come from assets/pdf/<name>.ttf with metrics in <name>.json (made by tools/pdf_assets.py).
 *
 *   $pdf = new Pdf(400, 600);
 *   $pdf->text(32, 50, 'Hello ₱120.00', 'regular', 11);
 *   header('Content-Type: application/pdf'); echo $pdf->output();
 */
final class Pdf
{
    public const FONTS = ['regular' => 'dmsans-regular', 'bold' => 'dmsans-bold', 'serif' => 'lora-semibold'];

    private array $fonts = [];   // key => ['m' => metrics, 'file' => name, 'used' => [gid => codepoint], 'res' => 'F1']
    private string $ops = '';

    public function __construct(public float $w, public float $h)
    {
        $i = 1;
        foreach (self::FONTS as $key => $file) {
            $m = json_decode((string) file_get_contents(ROOT_PATH . "/assets/pdf/$file.json"), true);
            $this->fonts[$key] = ['m' => $m, 'file' => $file, 'used' => [], 'res' => 'F' . $i++];
        }
    }

    /** Width of $text in points. */
    public function width(string $text, string $font, float $size): float
    {
        $chars = $this->fonts[$font]['m']['chars'];
        $w = 0;
        foreach (mb_str_split($text) as $ch) {
            $w += $chars[(string) mb_ord($ch)][1] ?? $chars['63'][1];
        }
        return $w * $size / 1000;
    }

    /** Split $text into lines no wider than $maxW. */
    public function wrap(string $text, string $font, float $size, float $maxW): array
    {
        $lines = [];
        foreach (preg_split('/\R/u', $text) as $para) {
            $line = '';
            foreach (preg_split('/(\s+)/u', $para, -1, PREG_SPLIT_DELIM_CAPTURE) as $word) {
                if ($word === '') {
                    continue;
                }
                $try = $line . $word;
                if ($line !== '' && trim($word) !== '' && $this->width(rtrim($try), $font, $size) > $maxW) {
                    $lines[] = rtrim($line);
                    $line = ltrim($word);
                } else {
                    $line = $try;
                }
            }
            $lines[] = rtrim($line);
        }
        return $lines;
    }

    /** Text with its baseline at $y. $align: left, right (x is the right edge) or center. */
    public function text(float $x, float $y, string $text, string $font, float $size, array $rgb = [0.14, 0.07, 0.10], string $align = 'left'): float
    {
        $w = $this->width($text, $font, $size);
        if ($align === 'right') {
            $x -= $w;
        } elseif ($align === 'center') {
            $x -= $w / 2;
        }
        $f = &$this->fonts[$font];
        $hex = '';
        foreach (mb_str_split($text) as $ch) {
            $cp = mb_ord($ch);
            $g = $f['m']['chars'][(string) $cp][0] ?? $f['m']['chars']['63'][0];
            $f['used'][$g] = $cp;
            $hex .= sprintf('%04X', $g);
        }
        $this->ops .= sprintf("BT /%s %.2F Tf %s rg %.2F %.2F Td <%s> Tj ET\n", $f['res'], $size, $this->rgb($rgb), $x, $this->h - $y, $hex);
        return $w;
    }

    public function line(float $x1, float $y1, float $x2, float $y2, float $width = 0.6, array $rgb = [0.85, 0.78, 0.80], ?array $dash = null): void
    {
        $this->ops .= sprintf("q %s RG %.2F w %s %.2F %.2F m %.2F %.2F l S Q\n", $this->rgb($rgb), $width,
            $dash ? '[' . implode(' ', $dash) . '] 0 d' : '', $x1, $this->h - $y1, $x2, $this->h - $y2);
    }

    /** Filled box, optionally with rounded corners and an outline. */
    public function rect(float $x, float $y, float $w, float $h, ?array $fill, float $r = 0, ?array $stroke = null, float $sw = 0.8): void
    {
        $Y = $this->h - $y - $h;
        $k = 0.5523 * $r;
        $p = $r <= 0 ? sprintf('%.2F %.2F %.2F %.2F re', $x, $Y, $w, $h) : sprintf(
            '%.2F %.2F m %.2F %.2F l %.2F %.2F %.2F %.2F %.2F %.2F c %.2F %.2F l %.2F %.2F %.2F %.2F %.2F %.2F c %.2F %.2F l %.2F %.2F %.2F %.2F %.2F %.2F c %.2F %.2F l %.2F %.2F %.2F %.2F %.2F %.2F c h',
            $x + $r, $Y, $x + $w - $r, $Y, $x + $w - $r + $k, $Y, $x + $w, $Y + $r - $k, $x + $w, $Y + $r,
            $x + $w, $Y + $h - $r, $x + $w, $Y + $h - $r + $k, $x + $w - $r + $k, $Y + $h, $x + $w - $r, $Y + $h,
            $x + $r, $Y + $h, $x + $r - $k, $Y + $h, $x, $Y + $h - $r + $k, $x, $Y + $h - $r,
            $x, $Y + $r, $x, $Y + $r - $k, $x + $r - $k, $Y, $x + $r, $Y);
        $paint = $fill && $stroke ? 'B' : ($fill ? 'f' : 'S');
        $this->ops .= 'q ' . ($fill ? $this->rgb($fill) . ' rg ' : '') . ($stroke ? $this->rgb($stroke) . ' RG ' . sprintf('%.2F w ', $sw) : '') . "$p $paint Q\n";
    }

    /** Drawing commands made in their own units (origin top left, y down as negative numbers), placed and scaled. */
    public function drawing(string $ops, float $x, float $y, float $scale): void
    {
        $this->ops .= sprintf("q %.4F 0 0 %.4F %.2F %.2F cm\n%s\nQ\n", $scale, $scale, $x, $this->h - $y, $ops);
    }

    private function rgb(array $c): string
    {
        return sprintf('%.3F %.3F %.3F', $c[0], $c[1], $c[2]);
    }

    /** The finished file. */
    public function output(string $title = 'Receipt'): string
    {
        $objs = [];   // index => body; object number = index + 1
        $add = function (string $body) use (&$objs): int {
            $objs[] = $body;
            return count($objs);
        };
        $stream = function (string $data, string $dict = '') use ($add): int {
            $z = gzcompress($data, 9);
            return $add("<< $dict /Length " . strlen($z) . " /Filter /FlateDecode >>\nstream\n$z\nendstream");
        };
        $catalog = $add('');            // filled in at the end
        $pages = $add('');
        $fontRefs = [];
        foreach ($this->fonts as $key => $f) {
            if (!$f['used']) {
                continue;
            }
            $m = $f['m'];
            $name = 'PSN' . strtoupper(substr(md5($f['file']), 0, 3)) . '+' . preg_replace('/[^A-Za-z0-9-]/', '', $m['name']);
            $ttf = (string) file_get_contents(ROOT_PATH . "/assets/pdf/{$f['file']}.ttf");
            $file = $stream($ttf, '/Length1 ' . strlen($ttf));
            $desc = $add(sprintf('<< /Type /FontDescriptor /FontName /%s /Flags 32 /FontBBox [%s] /ItalicAngle 0 /Ascent %d /Descent %d /CapHeight %d /StemV 80 /FontFile2 %d 0 R >>',
                $name, implode(' ', $m['bbox']), $m['ascent'], $m['descent'], $m['capHeight'], $file));
            ksort($f['used']);
            $widths = [];
            $byGid = [];
            foreach ($m['chars'] as $cp => [$gid, $w]) {
                $byGid[$gid] = $w;
            }
            foreach ($f['used'] as $gid => $cp) {
                $widths[] = $gid . ' [' . ($byGid[$gid] ?? 500) . ']';
            }
            $cid = $add(sprintf('<< /Type /Font /Subtype /CIDFontType2 /BaseFont /%s /CIDSystemInfo << /Registry (Adobe) /Ordering (Identity) /Supplement 0 >> /FontDescriptor %d 0 R /DW 500 /W [%s] /CIDToGIDMap /Identity >>',
                $name, $desc, implode(' ', $widths)));
            // so text can be copied out of the PDF
            $map = '';
            foreach (array_chunk($f['used'], 100, true) as $chunk) {
                $map .= count($chunk) . " beginbfchar\n";
                foreach ($chunk as $gid => $cp) {
                    $map .= sprintf("<%04X> <%s>\n", $gid, strtoupper(bin2hex(mb_convert_encoding(mb_chr($cp), 'UTF-16BE', 'UTF-8'))));
                }
                $map .= "endbfchar\n";
            }
            $cmap = "/CIDInit /ProcSet findresource begin 12 dict begin begincmap\n/CIDSystemInfo << /Registry (Adobe) /Ordering (UCS) /Supplement 0 >> def\n"
                . "/CMapName /Adobe-Identity-UCS def /CMapType 2 def\n1 begincodespacerange\n<0000> <FFFF>\nendcodespacerange\n$map"
                . "endcmap CMapName currentdict /CMap defineresource pop end end";
            $tu = $stream($cmap);
            $fontRefs[] = '/' . $f['res'] . ' ' . $add(sprintf('<< /Type /Font /Subtype /Type0 /BaseFont /%s /Encoding /Identity-H /DescendantFonts [%d 0 R] /ToUnicode %d 0 R >>', $name, $cid, $tu)) . ' 0 R';
        }
        $content = $stream($this->ops);
        $page = $add(sprintf('<< /Type /Page /Parent %d 0 R /MediaBox [0 0 %.2F %.2F] /Resources << /Font << %s >> >> /Contents %d 0 R >>',
            $pages, $this->w, $this->h, implode(' ', $fontRefs), $content));
        $objs[$pages - 1] = "<< /Type /Pages /Kids [$page 0 R] /Count 1 >>";
        $objs[$catalog - 1] = "<< /Type /Catalog /Pages $pages 0 R >>";
        $info = $add('<< /Title ' . $this->pdfString($title) . ' /Producer (LRN Passion) /CreationDate (D:' . date('YmdHis') . ') >>');

        $out = "%PDF-1.7\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [];
        foreach ($objs as $i => $body) {
            $offsets[] = strlen($out);
            $out .= ($i + 1) . " 0 obj\n$body\nendobj\n";
        }
        $xref = strlen($out);
        $out .= 'xref' . "\n0 " . (count($objs) + 1) . "\n0000000000 65535 f \n";
        foreach ($offsets as $o) {
            $out .= sprintf("%010d 00000 n \n", $o);
        }
        $out .= "trailer\n<< /Size " . (count($objs) + 1) . " /Root $catalog 0 R /Info $info 0 R >>\nstartxref\n$xref\n%%EOF\n";
        return $out;
    }

    private function pdfString(string $s): string
    {
        return '<FEFF' . strtoupper(bin2hex(mb_convert_encoding($s, 'UTF-16BE', 'UTF-8'))) . '>';
    }
}
