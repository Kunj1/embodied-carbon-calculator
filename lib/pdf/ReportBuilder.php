<?php
declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/lib/pdf/vendor/tcpdf/tcpdf.php';

/**
 * 10-section embodied carbon report.
 *
 * Loads job + elements + baseline + per-algo results + ranking from DB and
 * disk, then emits a styled PDF via TCPDF. Chart images come from
 * /storage/results/{job_id}/charts/ (uploaded by the frontend before this
 * endpoint is called).
 */
class ReportBuilder
{
    private const COLOR_TITLE = [10, 143, 99];    // accent green #0a8f63
    private const COLOR_BG    = [244, 246, 248];  // light gray
    private const COLOR_LINE  = [225, 230, 235];

    private string $jobId;
    private array $job;
    private array $elements;
    private array $assignments;
    private ?array $baseline;
    private array $algoRows;
    private array $algoResults;
    private array $ranking;
    private string $chartsDir;
    private TCPDF $pdf;

    public function __construct(string $jobId)
    {
        $this->jobId = $jobId;
        $this->load();
        $this->initPdf();
    }

    public function build(): string
    {
        $this->coverPage();
        $this->projectAndStages();
        $this->modelSummary();
        $this->materialsTable();
        $this->baselineSection();
        $this->algoComparison();
        $this->convergence();
        $this->pareto();
        $this->ranking();
        $this->bestAssignments();
        $this->appendix();

        $out = Paths::jobResults($this->jobId) . '/report.pdf';
        $this->pdf->Output($out, 'F');
        return $out;
    }

    // =================================================================== load
    private function load(): void
    {
        $this->job = Job::get($this->jobId) ?? throw new RuntimeException("Unknown job");
        $this->elements = Db::fetchAll(
            'SELECT id AS element_id, element_idx AS idx, type, name, volume_m3, area_m2
             FROM elements WHERE job_id = ? ORDER BY element_idx',
            [$this->jobId]
        );
        $this->assignments = Db::fetchAll(
            "SELECT element_id, material_key, thickness_mm
             FROM materials_assigned WHERE job_id = ? AND assignment_type = 'baseline'",
            [$this->jobId]
        );

        $bpath = Paths::jobResults($this->jobId) . '/baseline.json';
        $this->baseline = is_file($bpath) ? json_decode(file_get_contents($bpath), true) : null;

        $this->algoRows = Db::fetchAll(
            "SELECT algo_name, algo_idx, best_carbon, best_cost, exec_time_s, hypervolume,
                    pareto_count, result_path
             FROM algo_runs
             WHERE job_id = ? AND algo_name <> 'baseline' AND status = 'done'
             ORDER BY algo_idx",
            [$this->jobId]
        );

        $root = Paths::root();
        $this->algoResults = [];
        foreach ($this->algoRows as $r) {
            if (empty($r['result_path'])) continue;
            $abs = $root . '/' . $r['result_path'];
            if (!is_file($abs)) continue;
            $j = json_decode(file_get_contents($abs), true);
            if (is_array($j)) $this->algoResults[$r['algo_name']] = $j;
        }

        $this->ranking = $this->computeRanking($this->algoRows);
        $this->chartsDir = Paths::jobCharts($this->jobId);
    }

    private function computeRanking(array $rows): array
    {
        if (empty($rows)) return [];
        $w = $GLOBALS['APP_CONFIG']['ranking_weights'];
        $cs = array_column($rows, 'best_carbon');
        $ks = array_column($rows, 'best_cost');
        $ts = array_column($rows, 'exec_time_s');
        $cR = max(max($cs) - min($cs), 1e-9);
        $kR = max(max($ks) - min($ks), 1e-9);
        $tR = max(max($ts) - min($ts), 1e-9);
        $cMin = min($cs); $kMin = min($ks); $tMin = min($ts);
        $out = [];
        foreach ($rows as $r) {
            $score = $w['carbon'] * (((float)$r['best_carbon'] - $cMin) / $cR)
                   + $w['cost']   * (((float)$r['best_cost']   - $kMin) / $kR)
                   + $w['time']   * (((float)$r['exec_time_s'] - $tMin) / $tR);
            $out[] = $r + ['score' => round($score, 4)];
        }
        usort($out, fn($a, $b) => $a['score'] <=> $b['score']);
        return $out;
    }

    // ============================================================ pdf setup
    private function initPdf(): void
    {
        $cfg = $GLOBALS['APP_CONFIG']['pdf'];
        $pdf = new ReportPdf('P', 'mm', 'A4');
        $pdf->SetCreator($cfg['author']);
        $pdf->SetAuthor($cfg['author']);
        $pdf->SetTitle($cfg['title']);
        $pdf->SetMargins(18, 24, 18);
        $pdf->SetHeaderMargin(8);
        $pdf->SetFooterMargin(10);
        $pdf->SetAutoPageBreak(true, 22);
        $pdf->setPrintHeader(true);
        $pdf->setPrintFooter(true);
        $pdf->setReportTitle($cfg['title']);
        $pdf->SetFont('helvetica', '', 10);
        $this->pdf = $pdf;
    }

    // ============================================================ helpers
    private function h2(string $text, int $sectionNum = 0): void
    {
        $this->pdf->Ln(2);
        $this->pdf->SetFont('helvetica', 'B', 14);
        $this->pdf->SetTextColor(...self::COLOR_TITLE);
        $prefix = $sectionNum > 0 ? "$sectionNum. " : '';
        $this->pdf->Cell(0, 8, $prefix . $text, 0, 1, 'L');
        $this->pdf->SetTextColor(0, 0, 0);
        $this->pdf->SetDrawColor(...self::COLOR_TITLE);
        $this->pdf->Line(18, $this->pdf->GetY(), 192, $this->pdf->GetY());
        $this->pdf->SetDrawColor(0, 0, 0);
        $this->pdf->Ln(3);
        $this->pdf->SetFont('helvetica', '', 10);
    }

    private function h3(string $text): void
    {
        $this->pdf->Ln(1);
        $this->pdf->SetFont('helvetica', 'B', 11);
        $this->pdf->Cell(0, 6, $text, 0, 1, 'L');
        $this->pdf->SetFont('helvetica', '', 10);
    }

    private function p(string $text): void
    {
        $this->pdf->MultiCell(0, 5, $text, 0, 'L');
    }

    /** Render a 2D string table.  rows: array of arrays; widths: array of mm widths. */
    private function table(array $headers, array $rows, array $widths, array $aligns = null): void
    {
        $aligns = $aligns ?: array_fill(0, count($headers), 'L');
        $this->pdf->SetFillColor(...self::COLOR_BG);
        $this->pdf->SetFont('helvetica', 'B', 9);
        foreach ($headers as $i => $h) {
            $this->pdf->Cell($widths[$i], 7, $h, 1, 0, $aligns[$i], true);
        }
        $this->pdf->Ln();
        $this->pdf->SetFont('helvetica', '', 9);
        $alt = false;
        foreach ($rows as $row) {
            if ($this->pdf->GetY() > 260) { $this->pdf->AddPage(); }
            $this->pdf->SetFillColor(...($alt ? [255, 255, 255] : [250, 251, 252]));
            foreach ($row as $i => $cell) {
                $w = $widths[$i] ?? 30;
                $a = $aligns[$i] ?? 'L';
                $this->pdf->Cell($w, 6, (string)$cell, 1, 0, $a, true);
            }
            $this->pdf->Ln();
            $alt = !$alt;
        }
        $this->pdf->Ln(2);
    }

    private function fmt(float $n, int $dp = 1): string
    {
        return number_format($n, $dp);
    }

    // ============================================================ sections

    private function coverPage(): void
    {
        $this->pdf->AddPage();
        $this->pdf->Ln(40);
        $this->pdf->SetFont('helvetica', 'B', 22);
        $this->pdf->SetTextColor(...self::COLOR_TITLE);
        $this->pdf->Cell(0, 12, 'Embodied Carbon Optimization Report', 0, 1, 'C');
        $this->pdf->SetTextColor(0, 0, 0);
        $this->pdf->Ln(8);
        $this->pdf->SetFont('helvetica', '', 14);
        $this->pdf->Cell(0, 10, 'Project: ' . ($this->job['model_filename'] ?? '—'), 0, 1, 'C');
        $this->pdf->Cell(0, 10, 'Building type: ' . ($this->job['building_type'] ?? '—'), 0, 1, 'C');
        $this->pdf->Cell(0, 10, 'Location: ' . ($this->job['location'] ?? '—'), 0, 1, 'C');
        $this->pdf->Ln(20);
        $this->pdf->SetFont('helvetica', '', 11);
        $this->pdf->Cell(0, 7, 'Report generated ' . date('F j, Y'), 0, 1, 'C');
        $this->pdf->Cell(0, 7, 'Job ID ' . $this->jobId, 0, 1, 'C');
        $this->pdf->Cell(0, 7, '12-algorithm multi-objective optimization', 0, 1, 'C');

        $this->pdf->Ln(40);
        if ($this->baseline) {
            $this->pdf->SetFont('helvetica', 'B', 16);
            $this->pdf->SetTextColor(...self::COLOR_TITLE);
            $this->pdf->Cell(0, 10, 'Baseline: ' . $this->fmt($this->baseline['total'], 0) . ' kg CO2e', 0, 1, 'C');
            if (!empty($this->ranking)) {
                $best = $this->ranking[0];
                $reduction = $this->baseline['total'] > 0
                    ? round((1 - $best['best_carbon'] / $this->baseline['total']) * 100, 1)
                    : 0;
                $this->pdf->Cell(0, 10, 'Optimized: ' . $this->fmt($best['best_carbon'], 0)
                    . ' kg CO2e  (-' . $reduction . '%)', 0, 1, 'C');
            }
            $this->pdf->SetTextColor(0, 0, 0);
        }
    }

    private function projectAndStages(): void
    {
        $this->pdf->AddPage();
        $this->h2('Project Setup', 1);
        $stages = explode(',', (string)($this->job['lifecycle_stages'] ?? ''));
        $rows = [
            ['Project name',     $this->job['model_filename'] ?? '—'],
            ['Building type',    $this->job['building_type']   ?? '—'],
            ['Location',         $this->job['location']        ?? '—'],
            ['Model format',     strtoupper((string)$this->job['model_format'])],
            ['Model size',       $this->fmt(((int)$this->job['model_size_bytes']) / 1024, 1) . ' KB'],
            ['Lifecycle stages', implode(', ', $stages)],
            ['Created',          $this->job['created_at']],
            ['Random seed',      (string)($this->job['seed'] ?? 'auto')],
        ];
        $this->table(['Field', 'Value'], $rows, [50, 124]);
    }

    private function modelSummary(): void
    {
        $this->h2('Model Summary', 2);
        $byType = [];
        $totalVol = 0; $totalArea = 0;
        foreach ($this->elements as $el) {
            $byType[$el['type']] = ($byType[$el['type']] ?? 0) + 1;
            $totalVol  += (float)$el['volume_m3'];
            $totalArea += (float)$el['area_m2'];
        }
        $this->p('Parsed ' . count($this->elements) . ' elements ('
            . $this->fmt($totalVol, 1) . ' m^3 total, '
            . $this->fmt($totalArea, 1) . ' m^2 total surface).');
        $this->h3('Element count by type');
        $rows = [];
        foreach ($byType as $type => $n) $rows[] = [$type, $n];
        $this->table(['Type', 'Count'], $rows, [40, 30], ['L', 'R']);
    }

    private function materialsTable(): void
    {
        $this->h2('Material Assignment (baseline)', 3);
        $assMap = [];
        foreach ($this->assignments as $a) {
            $assMap[(int)$a['element_id']] = $a;
        }
        $rows = [];
        foreach ($this->elements as $el) {
            $eid = (int)$el['element_id'];
            $a = $assMap[$eid] ?? null;
            $rows[] = [
                $el['idx'] + 1,
                $el['type'],
                substr($el['name'], 0, 25),
                $this->fmt((float)$el['volume_m3'], 3),
                $a ? $a['material_key'] : '—',
                $a ? $this->fmt((float)$a['thickness_mm'], 0) : '—',
            ];
        }
        $this->table(
            ['#', 'Type', 'Name', 'Vol (m^3)', 'Material', 'Thk (mm)'],
            $rows,
            [10, 22, 50, 22, 50, 20],
            ['R', 'L', 'L', 'R', 'L', 'R']
        );
    }

    private function baselineSection(): void
    {
        $this->h2('Baseline Embodied Carbon', 4);
        if (!$this->baseline) { $this->p('Baseline data unavailable.'); return; }

        $this->p('Total baseline carbon (selected stages): '
            . $this->fmt($this->baseline['total'], 1) . ' kg CO2e ('
            . $this->fmt($this->baseline['total'] / 1000, 2) . ' t CO2e). '
            . 'Total cost: USD ' . $this->fmt($this->baseline['total_cost_usd'], 0) . '.');

        $this->h3('By lifecycle stage');
        $rows = [];
        foreach ($this->baseline['by_stage'] as $stage => $val) {
            $pct = $this->baseline['total'] > 0 ? ($val / $this->baseline['total']) * 100 : 0;
            $rows[] = [$stage, $this->fmt($val, 1), $this->fmt($pct, 1) . '%'];
        }
        $this->table(['Stage', 'kg CO2e', 'Share'], $rows, [25, 35, 25], ['L', 'R', 'R']);

        $this->h3('By material');
        $rows = [];
        foreach ($this->baseline['by_material'] as $mat => $val) {
            $pct = $this->baseline['total'] > 0 ? ($val / $this->baseline['total']) * 100 : 0;
            $rows[] = [$mat, $this->fmt($val, 1), $this->fmt($pct, 1) . '%'];
        }
        $this->table(['Material', 'kg CO2e', 'Share'], $rows, [70, 35, 25], ['L', 'R', 'R']);
    }

    private function algoComparison(): void
    {
        $this->h2('Algorithm Comparison', 5);
        if (empty($this->algoRows)) { $this->p('No algorithm results.'); return; }

        $rows = [];
        foreach ($this->algoRows as $r) {
            $rows[] = [
                $r['algo_name'],
                $this->fmt((float)$r['best_carbon'], 0),
                $this->fmt((float)$r['best_cost'], 0),
                $r['pareto_count'],
                $this->fmt((float)$r['hypervolume'], 0),
                $this->fmt((float)$r['exec_time_s'], 2) . 's',
            ];
        }
        $this->table(
            ['Algorithm', 'Best C (kgCO2e)', 'Best Cost ($)', 'Pareto', 'Hypervol', 'Time'],
            $rows,
            [40, 32, 28, 18, 28, 22],
            ['L', 'R', 'R', 'R', 'R', 'R']
        );
        $this->embedChart('chart-comparison.png', 'Best embodied carbon per algorithm', 170, 90);
    }

    private function convergence(): void
    {
        $this->h2('Convergence Comparison', 6);
        $this->p('Best embodied carbon discovered as a function of algorithm iteration. '
            . 'Faster-descending curves indicate better exploration/exploitation balance.');
        $this->embedChart('chart-convergence.png', 'Convergence over iterations', 175, 110);
    }

    private function pareto(): void
    {
        $this->h2('Pareto Front (Carbon vs Cost)', 7);
        $this->p('Each point represents a non-dominated solution. Solutions on the lower-left front '
            . 'are the best trade-offs between embodied carbon and material cost.');
        $this->embedChart('chart-pareto.png', 'Pareto front', 175, 110);

        // Top-5 pareto solutions across all algos
        $allPareto = [];
        foreach ($this->algoResults as $name => $r) {
            foreach ($r['pareto'] ?? [] as $p) $allPareto[] = ['algo' => $name, 'c' => $p[0], 'k' => $p[1]];
        }
        usort($allPareto, fn($a, $b) => $a['c'] <=> $b['c']);
        $top = array_slice($allPareto, 0, 5);

        if ($top) {
            $this->h3('Top-5 lowest-carbon Pareto solutions');
            $rows = [];
            foreach ($top as $p) $rows[] = [$p['algo'], $this->fmt($p['c'], 0), $this->fmt($p['k'], 0)];
            $this->table(['Algorithm', 'kg CO2e', 'Cost ($)'], $rows, [50, 40, 40], ['L', 'R', 'R']);
        }
    }

    private function ranking(): void
    {
        $this->h2('Algorithm Ranking', 8);
        $w = $GLOBALS['APP_CONFIG']['ranking_weights'];
        $this->p('Composite score = ' . $w['carbon'] . ' * carbon + '
            . $w['cost'] . ' * cost + ' . $w['time']
            . ' * time (all normalized to [0,1]; lower is better).');
        $rows = [];
        foreach ($this->ranking as $i => $r) {
            $rows[] = [
                ($i + 1),
                $r['algo_name'],
                $this->fmt((float)$r['best_carbon'], 0),
                $this->fmt((float)$r['best_cost'], 0),
                $this->fmt((float)$r['exec_time_s'], 2),
                $this->fmt((float)$r['score'], 4),
            ];
        }
        $this->table(
            ['Rank', 'Algorithm', 'Best C', 'Best Cost', 'Time (s)', 'Score'],
            $rows,
            [15, 45, 30, 30, 25, 25],
            ['R', 'L', 'R', 'R', 'R', 'R']
        );
    }

    private function bestAssignments(): void
    {
        $this->h2('Recommended Material Assignment', 9);
        if (empty($this->ranking)) { $this->p('No optimization results available.'); return; }
        $best = $this->ranking[0];
        $r = $this->algoResults[$best['algo_name']] ?? null;
        if (!$r || empty($r['best_assignments'])) { $this->p('Best assignment data not available.'); return; }

        $this->p('Recommended by ' . $best['algo_name'] . ' (best composite score). '
            . 'Total carbon ' . $this->fmt((float)$best['best_carbon'], 0) . ' kg CO2e, '
            . 'cost USD ' . $this->fmt((float)$best['best_cost'], 0) . '.');

        $byEl = [];
        foreach ($this->elements as $el) $byEl[(int)$el['element_id']] = $el;

        $rows = [];
        foreach ($r['best_assignments'] as $eid => $a) {
            $el = $byEl[(int)$eid] ?? null;
            if (!$el) continue;
            $rows[] = [
                $el['idx'] + 1,
                $el['type'],
                substr($el['name'], 0, 25),
                $a['material_key'],
                $this->fmt((float)$a['thickness_mm'], 0),
            ];
        }
        $this->table(
            ['#', 'Type', 'Name', 'Material (recommended)', 'Thk (mm)'],
            $rows,
            [10, 22, 45, 70, 25],
            ['R', 'L', 'L', 'L', 'R']
        );
    }

    private function appendix(): void
    {
        $this->h2('Methodology &amp; References', 10);
        $this->h3('Lifecycle stages');
        $this->p('A1 Product (raw material extraction), A2 Transport to factory, A3 Manufacturing, '
            . 'A4 Site transport, A5 Installation/waste. Per-stage breakdown derived from EN 15978 '
            . 'split conventions (40/5/55 of A1-A3 plus computed A4-A5).');
        $this->h3('Carbon factors');
        $this->p('Material factors based on the ICE Database v3.0 (Hammond and Jones, University of Bath). '
            . 'Values are representative for early-design estimation; verify against latest EPDs for '
            . 'production specification.');
        $this->h3('Optimization');
        $this->p('Twelve multi-objective optimization algorithms applied serially: '
            . 'NSGA-II, NSGA-III, MOPSO, MOEA/D, MODE, MOGWO, MOWOA, MOACO, MOABC, MOAOA, '
            . 'plus two hybrids (NSGA-II + Local Search; MOPSO + Levy-flight mutation). '
            . 'Decision variables: material index per element + thickness. '
            . 'Objectives: minimize embodied carbon and material cost.');
        $this->h3('Disclaimer');
        $this->p('Generated by an open-source carbon estimation tool. Results are indicative; '
            . 'engage a qualified lifecycle assessment specialist for project-specific certification.');
    }

    private function embedChart(string $filename, string $caption, int $maxW = 170, int $maxH = 100): void
    {
        $path = $this->chartsDir . '/' . $filename;
        if (!is_file($path)) {
            $this->p('[chart not available: ' . $filename . ']');
            return;
        }
        // Center horizontally
        $x = (210 - $maxW) / 2;
        $this->pdf->Image($path, $x, $this->pdf->GetY(), $maxW, $maxH, '', '', '', false, 300, '', false, false, 0, 'CT');
        $this->pdf->Ln($maxH + 4);
        $this->pdf->SetFont('helvetica', 'I', 8);
        $this->pdf->Cell(0, 4, $caption, 0, 1, 'C');
        $this->pdf->SetFont('helvetica', '', 10);
        $this->pdf->Ln(2);
    }
}

// ---------------------------------------------------------------------- subclass

class ReportPdf extends TCPDF
{
    private string $reportTitle = '';
    public function setReportTitle(string $t): void { $this->reportTitle = $t; }

    public function Header(): void
    {
        $this->SetFont('helvetica', 'B', 9);
        $this->SetTextColor(120, 120, 120);
        $this->Cell(0, 8, $this->reportTitle, 0, 0, 'L');
        $this->Cell(0, 8, 'Page ' . $this->getAliasNumPage() . ' of ' . $this->getAliasNbPages(), 0, 1, 'R');
        $this->SetTextColor(0, 0, 0);
        $this->SetDrawColor(225, 230, 235);
        $this->Line(18, 21, 192, 21);
    }

    public function Footer(): void
    {
        $this->SetY(-12);
        $this->SetFont('helvetica', 'I', 8);
        $this->SetTextColor(140, 140, 140);
        $this->Cell(0, 6, 'Embodied Carbon Calculator  ·  Generated ' . date('Y-m-d H:i'), 0, 0, 'C');
        $this->SetTextColor(0, 0, 0);
    }
}
