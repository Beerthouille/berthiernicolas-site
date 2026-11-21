<?php
// =====================================================================
// Une feuille Excel (template JSON + valeurs par cellule) -> page HTML A4
// pour Dompdf. Reproduit largeurs, hauteurs, fusions, bordures, polices,
// remplissages, formats de nombre, débordement du texte dans les cellules
// vides voisines, images et flèches. Comme « Ajuster à la page » d'Excel,
// la feuille est réduite pour tenir sur une page.
// =====================================================================
declare(strict_types=1);

namespace Navlog\Pdf;

final class SheetRenderer
{
    private const A4 = [595.28, 841.89];   // points
    private const BORDER = [
        'hair' => '0.3pt solid', 'thin' => '0.6pt solid', 'medium' => '1.3pt solid', 'thick' => '2pt solid',
        'dashed' => '0.6pt dashed', 'dotted' => '0.6pt dotted', 'double' => '1.8pt double',
        'mediumDashed' => '1.3pt dashed', 'dashDot' => '0.6pt dashed', 'mediumDashDot' => '1.3pt dashed',
        'dashDotDot' => '0.6pt dotted', 'mediumDashDotDot' => '1.3pt dotted', 'slantDashDot' => '1.3pt dashed',
    ];

    /** @param string $decimalSeparator « , » comme l'Excel du pilote (paramètres régionaux français) */
    public function __construct(private readonly string $imageDir, private readonly string $decimalSeparator = ',')
    {
    }

    /**
     * @param array<string, mixed> $tpl     templates/<feuille>.json
     * @param array<string, mixed> $values  cellule => valeur ; une clé présente remplace le contenu du template (null = vide)
     */
    public function html(array $tpl, array $values, string $footer, float $shrink = 1.0, string $banner = ''): string
    {
        [$c1, $r1] = self::ref(explode(':', $tpl['area'])[0]);
        $cols = $tpl['cols'];
        $rows = $tpl['rows'];
        $landscape = $tpl['orientation'] === 'landscape';
        [$pw, $ph] = $landscape ? [self::A4[1], self::A4[0]] : self::A4;
        $m = array_map(static fn($in) => $in * 72, $tpl['margins']);
        $width = array_sum($cols);
        $height = array_sum($rows);
        // $shrink : réduction supplémentaire si Dompdf a débordé sur une 2e page
        $k = min(1.0, ($pw - $m['left'] - $m['right']) / $width, ($ph - $m['top'] - $m['bottom']) / $height) * $shrink;

        // Cellules fusionnées
        $span = [];
        $covered = [];
        foreach ($tpl['merges'] as $range) {
            [$a, $b] = explode(':', $range);
            [$ac, $ar] = self::ref($a);
            [$bc, $br] = self::ref($b);
            $span[$a] = [$bc - $ac + 1, $br - $ar + 1, $bc, $br];
            for ($r = $ar; $r <= $br; $r++) {
                for ($c = $ac; $c <= $bc; $c++) {
                    if ($r !== $ar || $c !== $ac) $covered[self::a1($c, $r)] = true;
                }
            }
        }

        // Images qui tiennent dans leur cellule (logo, flèches) : dessinées dans la cellule, sans dérive
        $owner = [];
        foreach ($span as $tl => [$cs0, $rs0, $bc, $br]) {
            [$ac, $ar] = self::ref($tl);
            for ($r = $ar; $r <= $br; $r++) for ($c = $ac; $c <= $bc; $c++) $owner[self::a1($c, $r)] = $tl;
        }
        $inCell = [];
        $anchored = [];
        $floating = [];
        foreach ($tpl['drawings'] as $d) {
            $tl = $owner[self::a1($d['from']['col'], $d['from']['row'])] ?? self::a1($d['from']['col'], $d['from']['row']);
            [$tc, $tr] = self::ref($tl);
            [$cs0, $rs0] = $span[$tl] ?? [1, 1];
            $cw = array_sum(array_slice($cols, $tc - $c1, $cs0));
            $ch = array_sum(array_slice($rows, $tr - $r1, $rs0));
            $dx = array_sum(array_slice($cols, $tc - $c1, $d['from']['col'] - $tc)) + $d['from']['colOff'];
            $dy = array_sum(array_slice($rows, $tr - $r1, $d['from']['row'] - $tr)) + $d['from']['rowOff'];
            $w = $d['size']['w'] ?? 0;
            $h = $d['size']['h'] ?? 0;
            // '' compte comme vide : la feuille Nav Inbound garde des "" en B11, B13… (flèches sinon placées hors du tableau)
            $empty = in_array($values[$tl] ?? (empty($tpl['cells'][$tl]['formula']) ? ($tpl['cells'][$tl]['value'] ?? null) : null), [null, ''], true);
            if (isset($d['to'])) {
                $w = array_sum(array_slice($cols, $d['from']['col'] - $c1, $d['to']['col'] - $d['from']['col'])) - $d['from']['colOff'] + $d['to']['colOff'];
                $h = array_sum(array_slice($rows, $d['from']['row'] - $r1, $d['to']['row'] - $d['from']['row'])) - $d['from']['rowOff'] + $d['to']['rowOff'];
            }
            if ($w <= 0 || $h <= 0) continue;
            $item = ['d' => $d, 'dx' => $dx, 'dy' => $dy, 'w' => $w, 'h' => $h];
            if (!isset($d['to']) && $empty && $dx + $w <= $cw + 1 && $dy + $h <= $ch + 1 && !isset($inCell[$tl])) {
                $inCell[$tl] = $item;                          // tient dans la cellule
            } elseif ($empty) {
                $anchored[$tl][] = $item;                      // déborde : ancrée dans sa cellule de départ
            } else {
                $floating[] = $d;                              // cellule occupée : position calculée sur la page
            }
        }

        $content = static function (string $a1) use ($tpl, $values): mixed {
            if (array_key_exists($a1, $values)) return $values[$a1];
            $cell = $tpl['cells'][$a1] ?? null;
            if ($cell === null || !empty($cell['formula'])) return null;
            $v = $cell['value'] ?? null;
            return is_array($v) ? $v['n'] : $v;
        };

        $html = [];
        $ncols = count($cols);
        $nrows = count($rows);
        for ($ri = 0; $ri < $nrows; $ri++) {
            $r = $r1 + $ri;
            $tds = [];
            $skipUntil = -1;
            for ($ci = 0; $ci < $ncols; $ci++) {
                $c = $c1 + $ci;
                $a1 = self::a1($c, $r);
                if (isset($covered[$a1]) || $ci <= $skipUntil) continue;
                $cell = $tpl['cells'][$a1] ?? ['font' => [], 'border' => [], 'align' => [], 'numFmt' => 'General'];
                [$cs, $rs, $lastC, $lastR] = $span[$a1] ?? [1, 1, $c, $r];
                $value = $content($a1);
                $font = $cell['font'] ?? [];
                $size = (float)($font['size'] ?? 11);
                $cellW = 0.0;
                for ($i = 0; $i < $cs; $i++) $cellW += $cols[$ci + $i] ?? 0;

                // Place disponible en em (marges intérieures d'Excel ≈ 3 pt)
                $signature = is_array($value) && isset($value['signature']);
                $text = $signature ? (string)$value['signature'] : NumberFormat::format($value, (string)($cell['numFmt'] ?? 'General'),
                    ($cellW - 3) / $size, $this->decimalSeparator);
                $align = $cell['align'] ?? [];
                $wrap = !empty($align['wrap']);
                $h = $align['h'] ?? 'general';
                if ($h === 'general') $h = (is_int($value) || is_float($value)) ? 'right' : 'left';
                if ($h === 'centerContinuous') $h = 'center';

                // Texte trop long, non renvoyé à la ligne : déborde dans les cellules vides à droite (comme Excel)
                if (!$wrap && $rs === 1 && $text !== '' && in_array($h, ['left', 'general'], true)) {
                    $need = NumberFormat::widthEm($text) * $size * (empty($font['bold']) ? 1.0 : 1.08) + 3;
                    $j = $ci + $cs;
                    while ($need > $cellW && $j < $ncols) {
                        $n1 = self::a1($c1 + $j, $r);
                        if (isset($covered[$n1]) || isset($span[$n1]) || ($content($n1) ?? '') !== '') break;
                        if (!empty($cell['border']['r']) || !empty(($tpl['cells'][$n1]['border'] ?? [])['l'])) break;
                        $cellW += $cols[$j];
                        $cs++;
                        $j++;
                    }
                    $skipUntil = $ci + $cs - 1;
                }

                // Bordures : côtés de la zone fusionnée
                $border = [
                    'l' => $cell['border']['l'] ?? null,
                    't' => $cell['border']['t'] ?? null,
                    'r' => ($tpl['cells'][self::a1($lastC, $r)]['border']['r'] ?? null) ?? ($cell['border']['r'] ?? null),
                    'b' => ($tpl['cells'][self::a1($c, $lastR)]['border']['b'] ?? null) ?? ($cell['border']['b'] ?? null),
                ];
                $css = [];
                foreach (['l' => 'left', 't' => 'top', 'r' => 'right', 'b' => 'bottom'] as $s => $prop) {
                    if ($border[$s] !== null) {
                        $css[] = "border-$prop:" . (self::BORDER[$border[$s]['style']] ?? '0.6pt solid') . ' ' . $border[$s]['color'];
                    }
                }
                [$family, $factor] = self::font((string)($font['name'] ?? 'Arial'), $text);
                if ($signature) {
                    // Signature : police manuscrite, encre bleue, aussi grande que la case le permet
                    $sigH = array_sum(array_slice($rows, $ri, $rs));
                    $sigSize = min($sigH * 0.72, ($cellW - 8) / max(1, mb_strlen($text) * 0.42), $size * 2.6);
                    $css[] = "font-family:'Great Vibes'";
                    $css[] = sprintf('font-size:%.2fpt', $sigSize * $k);
                    $css[] = 'color:#1F3A93';
                } else {
                    $css[] = "font-family:$family";
                    $css[] = sprintf('font-size:%.2fpt', $size * $factor * $k);
                }
                if (!empty($font['bold'])) $css[] = 'font-weight:bold';
                if (!empty($font['italic'])) $css[] = 'font-style:italic';
                if (!empty($font['underline'])) $css[] = 'text-decoration:underline';
                if (!empty($font['color']) && $font['color'] !== '#000000') $css[] = 'color:' . $font['color'];
                if (!empty($cell['fill']) && $cell['fill'] !== '#FFFFFF') $css[] = 'background:' . $cell['fill'];
                $css[] = 'text-align:' . match ($h) { 'center' => 'center', 'right' => 'right', 'justify', 'distributed' => 'justify', default => 'left' };
                $css[] = 'vertical-align:' . match ($align['v'] ?? 'bottom') { 'top' => 'top', 'center', 'distributed', 'justify' => 'middle', default => 'bottom' };
                $css[] = $wrap ? 'white-space:normal' : 'white-space:nowrap';
                if (!empty($align['indent'])) $css[] = sprintf('padding-left:%.2fpt', 7.5 * $align['indent'] * $k);

                // Dompdf ignore les tailles de <col> et <tr> : chaque cellule porte sa largeur et sa hauteur
                // Les bordures fusionnées ajoutent la moitié de leur épaisseur de chaque côté : on les retire
                $cellH = array_sum(array_slice($rows, $ri, $rs));
                $bw = (self::borderPt($border['l']) + self::borderPt($border['r'])) / 2;
                $bh = (self::borderPt($border['t']) + self::borderPt($border['b'])) / 2;
                $css[] = sprintf('width:%.2fpt;height:%.2fpt', max(0, $cellW * $k - 2.4 - $bw), max(0, $cellH * $k - $bh));

                $body = htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
                $body = $wrap ? nl2br(str_replace("\r", '', $body)) : str_replace(["\r\n", "\n", "\r"], ' ', $body);
                $attrs = ($cs > 1 ? " colspan=\"$cs\"" : '') . ($rs > 1 ? " rowspan=\"$rs\"" : '');
                // Boîte de largeur fixe : un texte long ne peut pas élargir la colonne (il est rogné comme dans Excel)
                $box = sprintf('<div style="width:%.2fpt;overflow:hidden">%s</div>', max(0, $cellW * $k - 2.4), $body);
                if ($signature && !empty($value['image'])) {
                    // Signature dessinée (doigt, stylet) : à la place du nom, aussi grande que la case, proportions gardées
                    $dim = @getimagesizefromstring((string)base64_decode((string)$value['image']));
                    if ($dim) {
                        $fit = min(max(1, $cellW * $k - 6) / $dim[0], max(1, $cellH * $k - 2) / $dim[1]);
                        $box = sprintf('<img src="data:image/png;base64,%s" style="display:block;margin:0 auto;width:%.2fpt;height:%.2fpt">',
                            $value['image'], $dim[0] * $fit, $dim[1] * $fit);
                        $body = 'img';                                   // case remplie : pas d'image de la feuille par-dessus
                    }
                }
                if ($body === '' && isset($inCell[$a1])) {
                    $p = $inCell[$a1];
                    $src = isset($p['d']['image']) ? $this->imageUri($p['d']['image']) : self::shapeUri($p['d'], $p['w'], $p['h']);
                    $css = array_filter($css, static fn($s) => !str_starts_with($s, 'vertical-align'));
                    $css[] = 'vertical-align:top;padding:0';
                    $box = $src === null ? '' : sprintf('<img src="%s" style="display:block;margin-left:%.2fpt;margin-top:%.2fpt;width:%.2fpt;height:%.2fpt">',
                        $src, $p['dx'] * $k, $p['dy'] * $k, $p['w'] * $k, $p['h'] * $k);
                    $body = 'img';
                } elseif ($body === '' && isset($anchored[$a1])) {
                    // Boîte de taille nulle en haut à gauche de la cellule ; les images en débordent librement
                    $imgs = '';
                    foreach ($anchored[$a1] as $p) {
                        $src = isset($p['d']['image']) ? $this->imageUri($p['d']['image']) : self::shapeUri($p['d'], $p['w'], $p['h']);
                        if ($src !== null) {
                            $imgs .= sprintf('<img src="%s" style="position:absolute;left:%.2fpt;top:%.2fpt;width:%.2fpt;height:%.2fpt">',
                                $src, $p['dx'] * $k, $p['dy'] * $k, $p['w'] * $k, $p['h'] * $k);
                        }
                    }
                    $css = array_filter($css, static fn($s) => !str_starts_with($s, 'vertical-align'));
                    $css[] = 'vertical-align:top;padding:0';
                    $box = '<div style="position:relative;width:0;height:0">' . $imgs . '</div>';
                    $body = 'img';
                }
                $tds[] = "<td$attrs style=\"" . implode(';', $css) . "\">" . ($body === '' ? '' : $box) . '</td>';
            }
            $html[] = sprintf('<tr style="height:%.2fpt">%s</tr>', $rows[$ri] * $k, implode('', $tds));
        }

        // Dompdf prend les largeurs de la première ligne : ligne invisible, une cellule par colonne
        $colgroup = '<tr class="sizer">' . implode('', array_map(static fn($w) => sprintf('<td style="width:%.2fpt"></td>', $w * $k), $cols)) . '</tr>';
        $drawings = $this->drawings(['drawings' => $floating] + $tpl, $cols, $rows, $c1, $r1, $k);
        $footerHtml = $footer === '' ? '' : '<div class="footer">' . htmlspecialchars($footer, ENT_QUOTES, 'UTF-8') . '</div>';
        // Bandeau en haut de page (fiche M&B du dégagement), dans la marge du haut
        $bannerTop = -max(9.0, $m['top'] - 4.0);
        $footerHtml .= $banner === '' ? '' : sprintf('<div class="banner" style="top:%.1fpt">%s</div>', $bannerTop, htmlspecialchars($banner, ENT_QUOTES, 'UTF-8'));
        $orientation = $landscape ? 'landscape' : 'portrait';
        // Police de signature (Great Vibes, licence OFL) : templates/fonts, dans le chroot de Dompdf
        $signatureFont = str_replace('\\', '/', dirname($this->imageDir) . '/fonts/GreatVibes-Regular.ttf');

        return <<<HTML
<!doctype html>
<html><head><meta charset="utf-8"><style>
@page { size: A4 $orientation; margin: {$m['top']}pt {$m['right']}pt {$m['bottom']}pt {$m['left']}pt; }
@font-face { font-family: 'Great Vibes'; src: url("$signatureFont") format("truetype"); }
body { margin: 0; font-family: Helvetica, sans-serif; }
.sheet { position: relative; }
table { border-collapse: collapse; }   /* disposition auto : la seule où Dompdf respecte les largeurs */
td { padding: 0 1.2pt; line-height: 1.12; }   /* pas d'overflow:hidden : les images ancrées débordent */
tr.sizer td { padding: 0; height: 0; line-height: 0; font-size: 0; border: 0; }
.footer { position: fixed; left: 0; right: 0; bottom: -28pt; font: 7.5pt Helvetica, sans-serif; color: #555; text-align: center; }
.banner { position: fixed; left: 0; right: 0; font: bold 8.5pt Helvetica, sans-serif; color: #B3261E; text-align: center; }
</style></head><body>
$footerHtml
<div class="sheet">
<table style="width:{$this->pt($width * $k)}">$colgroup
{$this->join($html)}
</table>
$drawings
</div>
</body></html>
HTML;
    }

    private function drawings(array $tpl, array $cols, array $rows, int $c1, int $r1, float $k): string
    {
        $x = static function (int $col, float $off) use ($cols, $c1): float {
            return array_sum(array_slice($cols, 0, max(0, $col - $c1))) + $off;
        };
        $y = static function (int $row, float $off) use ($rows, $r1): float {
            return array_sum(array_slice($rows, 0, max(0, $row - $r1))) + $off;
        };
        $out = [];
        foreach ($tpl['drawings'] as $d) {
            $left = $x($d['from']['col'], $d['from']['colOff']);
            $top = $y($d['from']['row'], $d['from']['rowOff']);
            if (isset($d['to'])) {
                $w = $x($d['to']['col'], $d['to']['colOff']) - $left;
                $h = $y($d['to']['row'], $d['to']['rowOff']) - $top;
            } else {
                $w = $d['size']['w'] ?? $d['ext']['w'] ?? 0;
                $h = $d['size']['h'] ?? $d['ext']['h'] ?? 0;
            }
            if ($w <= 0 || $h <= 0) continue;
            $src = isset($d['image']) ? $this->imageUri($d['image']) : self::shapeUri($d, $w, $h);
            if ($src === null) continue;
            $out[] = sprintf('<img src="%s" style="position:absolute;left:%.2fpt;top:%.2fpt;width:%.2fpt;height:%.2fpt">',
                $src, $left * $k, $top * $k, $w * $k, $h * $k);
        }
        return implode("\n", $out);
    }

    private function imageUri(string $name): ?string
    {
        $file = $this->imageDir . '/' . preg_replace('/\.emf$/i', '.png', $name);   // EMF converti par tools/convert_emf.ps1
        if (!is_file($file)) return null;
        $mime = str_ends_with(strtolower($file), '.png') ? 'image/png' : 'image/jpeg';
        return "data:$mime;base64," . base64_encode((string)file_get_contents($file));
    }

    /** Formes Excel : triangle (flèches de la nav) et rectangle, dessinés en SVG. */
    private static function shapeUri(array $d, float $w, float $h): ?string
    {
        $dir = ((int)round(($d['rot'] ?? 0) / 90)) % 4;
        if (!empty($d['flipV'])) $dir = [2, 1, 0, 3][$dir];
        if (!empty($d['flipH'])) $dir = [0, 3, 2, 1][$dir];
        $pts = match ($d['shape'] ?? '') {
            'triangle' => match ($dir) {
                1 => "0,0 $w," . ($h / 2) . " 0,$h",          // vers la droite
                2 => "0,0 $w,0 " . ($w / 2) . ",$h",          // vers le bas
                3 => "$w,0 0," . ($h / 2) . " $w,$h",         // vers la gauche
                default => ($w / 2) . ",0 $w,$h 0,$h",        // vers le haut
            },
            'rect' => "0,0 $w,0 $w,$h 0,$h",
            default => null,
        };
        if ($pts === null) return null;
        // Contour (trait de l'épaisseur Excel) et remplissage éventuel ; marge pour ne pas rogner le trait
        $line = (float)($d['line'] ?? 0.75);
        $p = $line / 2;
        $svg = sprintf('<svg xmlns="http://www.w3.org/2000/svg" width="%1$.2f" height="%2$.2f" viewBox="%5$.2f %5$.2f %3$.2f %4$.2f"><polygon points="%6$s" fill="%7$s" stroke="#000000" stroke-width="%8$.2f" stroke-linejoin="round"/></svg>',
            $w, $h, $w + $line, $h + $line, -$p, $pts, $d['fill'] ?? 'none', $line);
        return 'data:image/svg+xml;base64,' . base64_encode($svg);
    }

    /** Police PDF : Helvetica (mêmes métriques qu'Arial) ; DejaVu Sans pour les symboles hors Windows-1252. @return array{0: string, 1: float} */
    private static function font(string $name, string $text): array
    {
        $factor = in_array(strtolower($name), ['carlito', 'calibri'], true) ? 0.92 : 1.0;
        $latin = @iconv('UTF-8', 'Windows-1252', $text) !== false;
        return $latin ? ['Helvetica', $factor] : ["'DejaVu Sans'", $factor * 0.97];
    }

    private static function borderPt(?array $side): float
    {
        return $side === null ? 0.0 : (float)(self::BORDER[$side['style']] ?? '0.6pt');
    }

    /** @return array{0: int, 1: int} */
    private static function ref(string $a1): array
    {
        preg_match('/^([A-Z]+)(\d+)$/', $a1, $m);
        $n = 0;
        foreach (str_split($m[1]) as $ch) $n = $n * 26 + ord($ch) - 64;
        return [$n, (int)$m[2]];
    }

    private static function a1(int $col, int $row): string
    {
        $s = '';
        while ($col > 0) { $m = ($col - 1) % 26; $s = chr(65 + $m) . $s; $col = intdiv($col - 1, 26); }
        return $s . $row;
    }

    private function pt(float $v): string
    {
        return sprintf('%.2fpt', $v);
    }

    private function join(array $rows): string
    {
        return implode("\n", $rows);
    }
}
