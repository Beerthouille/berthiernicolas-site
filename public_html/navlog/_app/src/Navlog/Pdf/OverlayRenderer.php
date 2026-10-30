<?php
// =====================================================================
// Fiches M&B sans feuille Excel (P2006 NG, PA-28) : la page PDF d'origine
// sert de fond (importée telle quelle avec FPDI) et les valeurs sont écrites
// par-dessus, dans les cases décrites par le gabarit templates/mb-*.json
// (positions en mm). Texte long rétréci pour tenir, signature en police
// manuscrite, points décollage / atterrissage placés sur l'enveloppe.
// =====================================================================
declare(strict_types=1);

namespace Navlog\Pdf;

use setasign\Fpdi\Fpdi;

final class OverlayRenderer
{
    private const INK = [31, 58, 147];          // bleu des valeurs, comme sur les fiches Excel
    private const SIGNATURE_FONT = 'GreatVibes';

    public function __construct(private readonly string $templateDir)
    {
    }

    /**
     * @param array<string, mixed> $tpl    gabarit (kind « overlay »)
     * @param array<string, mixed> $values champ => texte ; « _chart » => [[libellé, x, y], …] dans les unités du graphique
     */
    public function draw(Fpdi $pdf, array $tpl, array $values, string $footer, string $banner = ''): void
    {
        $pdf->setSourceFile($this->templateDir . '/' . $tpl['source']);
        foreach ($tpl['pages'] as $pageNo) {
            $id = $pdf->importPage((int)$pageNo);
            $size = $pdf->getTemplateSize($id);
            $pdf->AddPage($size['orientation'], [$size['width'], $size['height']]);
            $pdf->useTemplate($id);
            $pdf->SetAutoPageBreak(false);

            foreach ($tpl['fields'] as $name => $field) {
                if (($field['type'] ?? '') === 'signature' && ($values['signatureImage'] ?? '') !== '' && ($field['page'] ?? 1) === $pageNo) {
                    $this->drawnSignature($pdf, $field, (string)$values['signatureImage']);
                    continue;
                }
                $value = $values[$name] ?? null;
                if (($field['page'] ?? 1) !== $pageNo || $value === null || $value === '') continue;
                $this->field($pdf, $field, (string)$value);
            }
            if (isset($tpl['chart']) && ($tpl['chart']['page'] ?? 1) === $pageNo) {
                $this->chartPoints($pdf, $tpl['chart'], $values['_chart'] ?? []);
            }
            if ($footer !== '') {
                $pdf->SetFont('Helvetica', '', (float)($tpl['footer']['size'] ?? 6.5));
                $pdf->SetTextColor(85, 85, 85);
                $pdf->SetXY(0, (float)($tpl['footer']['y'] ?? 292));
                $pdf->Cell($size['width'], 3, self::latin1($footer), 0, 0, 'C');
            }
            // Fiche M&B du dégagement : bandeau rouge en haut de page
            if ($banner !== '') {
                $pdf->SetFont('Helvetica', 'B', 7);
                $pdf->SetTextColor(179, 38, 30);
                $pdf->SetXY(0, (float)($tpl['banner']['y'] ?? 0.4));       // au-dessus du cadre de la fiche
                $pdf->Cell($size['width'], 2.8, self::latin1($banner), 0, 0, 'C');
            }
        }
    }

    /** Signature dessinée (PNG base64) centrée dans la case, proportions gardées ; FPDF lit l'image depuis un fichier. */
    private function drawnSignature(Fpdi $pdf, array $f, string $base64): void
    {
        $png = (string)base64_decode($base64);
        $dim = @getimagesizefromstring($png);
        if (!$dim) return;
        [$x, $y, $w, $h] = [(float)$f['x'], (float)$f['y'], (float)$f['w'], (float)$f['h']];
        $fit = min(($w - 2) / $dim[0], ($h - 1) / $dim[1]);
        $file = tempnam(sys_get_temp_dir(), 'sig');
        try {
            file_put_contents($file, $png);
            $pdf->Image($file, $x + ($w - $dim[0] * $fit) / 2, $y + ($h - $dim[1] * $fit) / 2, $dim[0] * $fit, $dim[1] * $fit, 'PNG');
        } finally {
            @unlink($file);
        }
    }

    private function field(Fpdi $pdf, array $f, string $text): void
    {
        [$x, $y, $w, $h] = [(float)$f['x'], (float)$f['y'], (float)$f['w'], (float)$f['h']];
        $type = $f['type'] ?? 'text';
        $size = (float)($f['size'] ?? 9);
        $pdf->SetTextColor(...self::INK);

        if ($type === 'signature') {
            $this->signatureFont($pdf);
            // Taille réduite si le nom est trop long pour la case
            do {
                $pdf->SetFont(self::SIGNATURE_FONT, '', $size);
                $fits = $pdf->GetStringWidth(self::latin1($text)) <= $w - 3;
                $size -= 0.5;
            } while (!$fits && $size > 7);
            $pdf->SetXY($x, $y);
            $pdf->Cell($w, $h, self::latin1($text), 0, 0, $f['align'] ?? 'C');
            return;
        }

        $style = !empty($f['bold']) ? 'B' : '';
        if ($type === 'multiline') {
            // Plus petit jusqu'à ce que le texte tienne dans la hauteur de la case
            $text = self::latin1(str_replace("\r", '', $text));
            for (; $size >= 5; $size -= 0.25) {
                $pdf->SetFont('Helvetica', $style, $size);
                $line = $size * 0.42;                                   // interligne en mm
                if ($this->lineCount($pdf, $text, $w - 2) * $line <= $h - 1) break;
            }
            $pdf->SetXY($x + 1, $y + 0.6);
            $pdf->MultiCell($w - 2, $size * 0.42, $text, 0, $f['align'] ?? 'L');
            return;
        }

        $pdf->SetFont('Helvetica', $style, $size);
        while ($size > 5 && $pdf->GetStringWidth(self::latin1($text)) > $w - 1.5) {
            $pdf->SetFont('Helvetica', $style, $size -= 0.25);
        }
        $pdf->SetXY($x, $y);
        $pdf->Cell($w, $h, self::latin1($text), 0, 0, $f['align'] ?? 'C');
    }

    /** Points sur l'enveloppe (graphique en unités de la fiche : bras en x, masse en y). */
    private function chartPoints(Fpdi $pdf, array $c, array $points): void
    {
        [$minX, $minY, $maxX, $maxY] = $c['clip'];
        $pos = [];
        foreach ($points as [$label, $ux, $uy]) {
            $px = $c['x0'] + ($ux - $c['xAt']) * $c['xPerUnit'];
            $py = $c['y0'] - ($uy - $c['yAt']) * $c['yPerUnit'];
            if ($px < $minX || $px > $maxX || $py < $minY || $py > $maxY) continue;   // hors du graphique : rien
            $pos[] = [$label, $px, $py];
        }
        $pdf->SetDrawColor(200, 30, 30);
        $pdf->SetFillColor(200, 30, 30);
        $pdf->SetLineWidth(0.5);
        if (count($pos) === 2) {
            $pdf->Line($pos[0][1], $pos[0][2], $pos[1][1], $pos[1][2]);         // trajet décollage -> atterrissage
        }
        $pdf->SetTextColor(200, 30, 30);
        $pdf->SetFont('Helvetica', 'B', 7.5);
        foreach ($pos as $i => [$label, $px, $py]) {
            $pdf->SetFillColor(200, 30, 30);
            $pdf->Rect($px - 1.1, $py - 1.1, 2.2, 2.2, 'F');
            // Étiquette sur fond blanc pour rester lisible sur le quadrillage et les textes du graphique
            // (décollage à droite du point, atterrissage à gauche : les deux points sont souvent proches)
            $pdf->SetFillColor(255, 255, 255);
            $w = $pdf->GetStringWidth($label) + 1.2;
            $pdf->SetXY($i === 0 ? $px + 1.8 : $px - 1.8 - $w, $py - 1.8);
            $pdf->Cell($w, 3.6, $label, 0, 0, 'C', true);
        }
        $pdf->SetLineWidth(0.2);
        $pdf->SetDrawColor(0, 0, 0);
    }

    private function lineCount(Fpdi $pdf, string $text, float $width): int
    {
        $n = 0;
        foreach (explode("\n", $text) as $para) {
            $line = '';
            $n++;
            foreach (preg_split('/\s+/', trim($para)) ?: [] as $word) {
                $try = $line === '' ? $word : "$line $word";
                if ($pdf->GetStringWidth($try) > $width && $line !== '') {
                    $n++;
                    $line = $word;
                } else {
                    $line = $try;
                }
            }
        }
        return $n;
    }

    private function signatureFont(Fpdi $pdf): void
    {
        static $added = [];
        $key = spl_object_id($pdf);
        if (!isset($added[$key])) {
            $pdf->AddFont(self::SIGNATURE_FONT, '', 'GreatVibes-Regular.json', $this->templateDir . '/fonts/fpdf');
            $added[$key] = true;
        }
    }

    /** FPDF écrit en Windows-1252. */
    private static function latin1(string $s): string
    {
        $out = @iconv('UTF-8', 'Windows-1252//TRANSLIT', $s);
        return $out === false ? $s : $out;
    }
}
