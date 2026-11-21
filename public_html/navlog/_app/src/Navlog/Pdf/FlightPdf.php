<?php
// =====================================================================
// Le PDF du vol : nav aller, nav retour (s'il y a un retour), puis les
// fiches M&B du type d'avion dans l'ordre de la macro d'impression.
// Les navs et les fiches M&B peuvent aussi être demandées séparément.
// Chaque feuille est rendue par Dompdf dans son orientation, puis les
// pages sont assemblées avec FPDI (Dompdf ne mélange pas portrait et paysage).
// =====================================================================
declare(strict_types=1);

namespace Navlog\Pdf;

use Dompdf\Dompdf;
use Dompdf\Options;
use Navlog\NavCalculator;
use Navlog\RefData;
use Navlog\Taf;
use setasign\Fpdi\Fpdi;
use setasign\Fpdi\PdfParser\StreamReader;

final class FlightPdf
{
    private SheetRenderer $renderer;

    public function __construct(
        private readonly RefData $ref,
        private readonly string $templateDir,
        private readonly ?Taf $taf,
        private readonly string $tempDir,
    ) {
        $this->renderer = new SheetRenderer($templateDir . '/img');
    }

    /**
     * Parties du dossier : tout, navs seules, ou fiches M&B seules (générées plus
     * tard, le jour du vol, pour avoir le bon TAF).
     */
    public const PARTS = ['all', 'nav', 'wb'];

    /**
     * Liste des pages (feuille + valeurs) ; séparée de build() pour les tests.
     * Le TAF n'est demandé que si des fiches M&B sont produites.
     * @param array  $plan   résultat FlightPlanner::plan()
     * @param array  $flight {date, callsignOut, callsignIn, registration, studentCode, notam, signature}
     * @param string $parts  all | nav | wb
     * @return list<array{sheet: string, values: array}>
     */
    public function pages(array $plan, array $flight, string $parts = 'all'): array
    {
        if (!in_array($parts, self::PARTS, true)) {
            throw new \InvalidArgumentException("Partie inconnue : $parts");
        }
        $reg = $plan['aircraft']['registration'];
        $pages = [];
        if ($parts !== 'wb') {
            foreach (['outbound' => ['Nav Outbound', 'callsignOut'], 'inbound' => ['Nav Inbound', 'callsignIn']] as $dir => [$sheet, $cs]) {
                $nav = $plan[$dir];
                if ($nav === null) continue;
                // Nav trop longue : le trajet continue sur d'autres feuilles, le dégagement a la sienne
                foreach (NavCalculator::sheets($nav['route']) as $range) {
                    $pages[] = ['sheet' => $sheet, 'part' => 'nav', 'dir' => $dir, 'alt' => false, 'values' => SheetValues::nav($nav, [
                        'date' => $flight['date'], 'callsign' => $flight[$cs] ?? '', 'registration' => $reg,
                    ], $range)];
                }
            }
        }

        $type = $plan['aircraft']['hasMassBalance'] ? ($this->ref->aircraftTypes[$plan['aircraft']['type']] ?? null) : null;
        if ($type !== null && $parts !== 'nav') {
            // Fiches du type, par sens (ordre de la macro d'impression) ; après celles d'un sens, celles de son dégagement
            $sheets = ['outbound' => [], 'inbound' => []];
            foreach ($type['sheets'] as $sheet) $sheets[stripos($sheet, 'out') !== false ? 'outbound' : 'inbound'][] = $sheet;
            $fill = static fn(string $sheet, array $mb, string $taf) => SheetValues::massBalance($sheet, $mb, [
                'date' => $flight['date'], 'registration' => $reg, 'studentCode' => $flight['studentCode'] ?? '',
                'notam' => $flight['notam'] ?? '', 'taf' => $taf, 'signature' => $flight['signature'] ?? '',
                'signatureImage' => $flight['signatureImage'] ?? '',
            ]);
            foreach ($sheets as $dir => $list) {
                $mb = $plan['massBalance'][$dir];
                if ($mb === null || $plan[$dir] === null) continue;
                $ap = $plan[$dir]['airports'];
                $taf = $this->tafFor($ap);
                foreach ($list as $sheet) {
                    $pages[] = ['sheet' => $sheet, 'part' => 'mb', 'dir' => $dir, 'alt' => false, 'values' => $fill($sheet, $mb, $taf)];
                }
                $alt = $plan['massBalance'][$dir . 'Alternate'] ?? null;
                if ($alt === null) continue;
                // Dégagement : « décollage » à la destination, « atterrissage » au dégagement ; TAF de ces deux terrains
                $altTaf = $this->tafFor(['departure' => $ap['destination'], 'destination' => $ap['alternate'], 'alternate' => '']);
                foreach ($list as $sheet) {
                    $pages[] = ['sheet' => $sheet, 'part' => 'mb', 'dir' => $dir, 'alt' => true, 'values' => $fill($sheet, $alt, $altTaf)];
                }
            }
        }
        return $pages;
    }

    /**
     * Un fichier par document, pour les envoyer séparément à l'instructeur :
     * Navlog_Outbound, Navlog_Inbound, MB_Outbound, MB_Outbound_ALT, MB_Inbound, MB_Inbound_ALT.
     * @return list<array{label: string, pages: list<array>}>
     */
    public static function split(array $pages): array
    {
        $files = [];
        foreach ($pages as $p) {
            $label = ($p['part'] === 'nav' ? 'Navlog' : 'MB') . '_' . ucfirst($p['dir']) . ($p['alt'] ? '_ALT' : '');
            $files[$label] ??= ['label' => $label, 'pages' => []];
            $files[$label]['pages'][] = $p;
        }
        return array_values($files);
    }

    /**
     * Nombre de navs et de fiches M&B d'une liste de pages, par sens (aller / retour) : compteur « Time saved ».
     * @return array{nav: int, mb: int}
     */
    public static function counts(array $pages): array
    {
        $nav = $mb = [];
        foreach ($pages as $p) {
            $dir = ($p['dir'] ?? (stripos($p['sheet'], 'out') !== false ? 'outbound' : 'inbound')) . (($p['alt'] ?? false) ? '-alt' : '');
            if (str_starts_with($p['sheet'], 'Nav ')) $nav[$dir] = true; else $mb[$dir] = true;
        }
        return ['nav' => count($nav), 'mb' => count($mb)];
    }

    /**
     * « Mass and balance standard » : les fiches aller du type seulement, TAF de l'aérodrome choisi.
     * @param array $standard résultat FlightPlanner::standard()
     * @param array $flight   {date, registration, studentCode, notam, signature}
     * @return list<array{sheet: string, values: array}>
     */
    public function standardPages(array $standard, array $flight, string $aerodrome): array
    {
        $mb = $standard['massBalance'];
        $type = $mb === null ? null : ($this->ref->aircraftTypes[$standard['aircraft']['type']] ?? null);
        if ($type === null) return [];
        $taf = $this->taf === null ? '' : $this->taf->text([$this->ref->aerodrome($aerodrome)['taf'] ?? $aerodrome]);
        $pages = [];
        foreach ($type['sheets'] as $sheet) {
            if (stripos($sheet, 'out') === false) continue;
            $pages[] = ['sheet' => $sheet, 'values' => SheetValues::massBalance($sheet, $mb, [
                'date' => $flight['date'], 'registration' => $standard['aircraft']['registration'],
                'studentCode' => $flight['studentCode'] ?? '', 'notam' => $flight['notam'] ?? '', 'taf' => $taf,
                'signature' => $flight['signature'] ?? '',
                'signatureImage' => $flight['signatureImage'] ?? '',
            ])];
        }
        return $pages;
    }

    public function html(string $sheet, array $values, float $shrink = 1.0): string
    {
        return $this->renderer->html($this->template($sheet), $values, '', $shrink);
    }

    /** @return string contenu du fichier PDF */
    public function build(array $plan, array $flight, string $parts = 'all'): string
    {
        return $this->document($this->pages($plan, $flight, $parts), 'Navlog ' . $plan['aircraft']['registration'] . ' ' . $flight['date']);
    }

    /**
     * Assemble les pages déjà calculées en un seul PDF.
     * @param list<array{sheet: string, values: array}> $pages
     */
    public function document(array $pages, string $title): string
    {
        if ($pages === []) {
            throw new \LengthException('Aucune page à produire');
        }
        $merged = new Fpdi();
        $merged->SetTitle($title, true);
        $merged->SetCreator('berthiernicolas.fr — Navlog Maker', true);
        foreach ($pages as $page) {
            $tpl = $this->template($page['sheet']);
            if (($tpl['kind'] ?? '') === 'overlay') {
                // Fiche d'origine en fond, valeurs écrites par-dessus (P2006 NG, PA-28)
                (new OverlayRenderer($this->templateDir))->draw($merged, $tpl, $page['values'], '');
                continue;
            }
            // Une feuille = une page, comme « Ajuster à la page » : on réduit tant que Dompdf déborde
            foreach ([1.0, 0.985, 0.97, 0.955, 0.94, 0.92, 0.9, 0.85, 0.8] as $shrink) {
                [$bytes, $count] = $this->renderPage($this->html($page['sheet'], $page['values'], $shrink));
                if ($count === 1) break;
            }
            $merged->setSourceFile(StreamReader::createByString($bytes));
            $tpl = $merged->importPage(1);
            $size = $merged->getTemplateSize($tpl);
            $merged->AddPage($size['orientation'], [$size['width'], $size['height']]);
            $merged->useTemplate($tpl);
        }
        return $merged->Output('S');
    }

    /** @return array{0: string, 1: int} PDF et nombre de pages */
    private function renderPage(string $html): array
    {
        $options = new Options();
        $options->setDefaultFont('Helvetica');
        $options->setIsRemoteEnabled(false);
        $options->setIsPhpEnabled(false);
        // Polices ajoutées (signature) : Dompdf les convertit et les note dans un dossier inscriptible,
        // pas dans vendor/ (polices de base lues dans vendor/…/lib/fonts quoi qu'il arrive)
        $fontDir = $this->tempDir . '/fonts';
        if (!is_dir($fontDir)) @mkdir($fontDir, 0700, true);
        $options->setFontDir($fontDir);
        $options->setFontCache($fontDir);
        $options->setTempDir($this->tempDir);
        $options->setChroot([$this->templateDir]);
        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->render();
        return [(string)$dompdf->output(), $dompdf->getCanvas()->get_page_count()];
    }

    private function template(string $sheet): array
    {
        $slug = preg_replace('/[^a-z0-9]+/', '-', strtolower($sheet));
        $file = $this->templateDir . "/$slug.json";
        if (!is_file($file)) {
            // Fiches d'origine : un seul gabarit pour l'aller et le retour (mb-p2006.json, mb-pa28.json)
            $file = $this->templateDir . '/' . preg_replace('/-(outb|inb)\d?$/', '', $slug) . '.json';
        }
        $raw = @file_get_contents($file);
        if ($raw === false) {
            throw new \RuntimeException("Template absent : $slug.json");
        }
        return json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
    }

    /** TAF des aérodromes de la nav (station TAF de chacun, ex. LERJ -> LELO). */
    private function tafFor(array $airports): string
    {
        if ($this->taf === null) return '';
        $stations = [];
        foreach ([$airports['departure'], $airports['destination'], $airports['alternate']] as $icao) {
            if ($icao === '') continue;
            $stations[] = $this->ref->aerodrome($icao)['taf'] ?? $icao;
        }
        return $this->taf->text($stations);
    }
}
