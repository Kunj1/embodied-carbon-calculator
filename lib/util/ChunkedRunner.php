<?php
declare(strict_types=1);

/**
 * Master serial runner — runs ONE algorithm per HTTP request.
 *
 * The browser-driven chained-continuation pattern: after each algo finishes,
 * status.json is updated with {next: true, next_idx: idx+1}. The browser
 * status_poller sees the flag and fires /api/continue_run.php?idx=next_idx,
 * which calls runOne($jobId, $next_idx). Loop ends when idx > total.
 *
 * Why per-request: Hostinger shared hosting often caps max_execution_time at
 * 30-60 seconds; running 12 algorithms in one request would blow that limit.
 * One request per algo keeps each well within the cap.
 */
class ChunkedRunner
{
    /**
     * Initialise a run: write the seed, mark all algorithms 'pending', kick off algo #1.
     * @return array status payload returned to caller (also written to status.json)
     */
    public static function start(string $jobId, int $pop, int $iter, ?int $seed): array
    {
        Job::setStatus($jobId, 'running');
        if ($seed === null) {
            $seed = (int)(microtime(true) * 1_000_000) & 0x7FFFFFFF;
        }
        Job::setSeed($jobId, $seed);

        // Pre-create algo_runs rows in 'pending'
        $all = AlgoRegistry::all();
        Db::exec('DELETE FROM algo_runs WHERE job_id = ? AND algo_name <> "baseline"', [$jobId]);
        foreach ($all as $idx => $info) {
            Db::exec(
                "INSERT INTO algo_runs (job_id, algo_name, algo_idx, status, population, iterations)
                 VALUES (?, ?, ?, 'pending', ?, ?)",
                [$jobId, $info['name'], $idx, $pop, $iter]
            );
        }
        // Persist run-config in status.json so continue_run.php can re-load it.
        $status = [
            'job_id'           => $jobId,
            'started_at'       => date('Y-m-d H:i:s'),
            'updated_at'       => date('Y-m-d H:i:s'),
            'pop'              => $pop,
            'iter'             => $iter,
            'seed'             => $seed,
            'total_algos'      => count($all),
            'current_algo_idx' => 0,
            'current_algo'     => null,
            'percent'          => 0,
            'iteration'        => 0,
            'max_iter'         => $iter,
            'partial_pareto'   => [],
            'algo_status'      => self::initialAlgoStatus($all),
            'next'             => false,
            'next_idx'         => null,
            'done'             => false,
            'eta_s'            => null,
            'elapsed_s'        => 0,
        ];
        self::writeStatus($jobId, $status);

        // Run algo #1 immediately
        return self::runOne($jobId, 1);
    }

    /**
     * Run a single algorithm by idx. Persists result, updates status.json.
     *
     * @return array status payload (also written)
     */
    public static function runOne(string $jobId, int $idx): array
    {
        @set_time_limit(0);
        @ignore_user_abort(true);

        $status = self::readStatus($jobId);
        if (!$status) throw new RuntimeException("No status for $jobId; call start() first");

        $all = AlgoRegistry::all();
        if (!isset($all[$idx])) throw new InvalidArgumentException("Bad algo idx: $idx");

        $info  = $all[$idx];
        $pop   = (int)$status['pop'];
        $iter  = (int)$status['iter'];
        $seed  = (int)$status['seed'];

        // Deterministic per-algo seeding so runs are reproducible.
        RngSeed::set($seed + $idx);

        // Build problem (DB-backed)
        $problem = self::buildProblem($jobId);

        // Mark this algo running
        Db::exec(
            "UPDATE algo_runs SET status = 'running', started_at = NOW()
             WHERE job_id = ? AND algo_idx = ?", [$jobId, $idx]
        );
        $status['current_algo_idx'] = $idx;
        $status['current_algo']     = $info['name'];
        $status['percent']          = 0;
        $status['iteration']        = 0;
        $status['max_iter']         = $iter;
        $status['next']             = false;
        $status['next_idx']         = null;
        $status['updated_at']       = date('Y-m-d H:i:s');
        $status['algo_status'][$idx - 1]['status'] = 'running';
        self::writeStatus($jobId, $status);
        Job::setProgress($jobId, $idx, count($all), 0.0, $info['name']);

        // Build $tick that updates status.json each callback
        $algoStartedAt = microtime(true);
        $tick = function (int $it, int $maxIt, array $pareto) use ($jobId, $idx, $info, $algoStartedAt) {
            $st = self::readStatus($jobId);
            if (!$st) return;
            $st['iteration']      = $it;
            $st['max_iter']       = $maxIt;
            $st['percent']        = round(($it / max(1, $maxIt)) * 100, 1);
            $st['partial_pareto'] = array_slice($pareto, 0, 100);
            $st['updated_at']     = date('Y-m-d H:i:s');
            $st['elapsed_s']      = round(microtime(true) - $algoStartedAt, 2);
            self::writeStatus($jobId, $st);
        };

        try {
            $algo = AlgoRegistry::instantiate($idx, $pop, $iter, max(1, (int)($iter / 50)));
            $result = $algo->run($problem, $tick);
        } catch (Throwable $e) {
            Logger::err($jobId, "[$idx {$info['name']}] failed: " . $e->getMessage());
            Db::exec(
                "UPDATE algo_runs SET status='failed', finished_at=NOW(), error_message=?
                 WHERE job_id = ? AND algo_idx = ?",
                [$e->getMessage(), $jobId, $idx]
            );
            $status = self::readStatus($jobId);
            $status['algo_status'][$idx - 1]['status'] = 'failed';
            $status['next']     = $idx < count($all);
            $status['next_idx'] = $idx < count($all) ? $idx + 1 : null;
            $status['done']     = !$status['next'];
            self::writeStatus($jobId, $status);
            return $status;
        }

        // Persist result.json
        $resultPath = self::persistResult($jobId, $idx, $result);

        // Update DB row
        Db::exec(
            "UPDATE algo_runs SET status='done', finished_at=NOW(),
                                  exec_time_s=?, hypervolume=?, best_carbon=?, best_cost=?,
                                  pareto_count=?, result_path=?
             WHERE job_id = ? AND algo_idx = ?",
            [
                $result->exec_time_s, $result->hypervolume, $result->best_carbon,
                $result->best_cost, $result->pareto_count, $resultPath,
                $jobId, $idx
            ]
        );

        // Update status
        $status = self::readStatus($jobId);
        $status['algo_status'][$idx - 1]['status']      = 'done';
        $status['algo_status'][$idx - 1]['best_carbon'] = $result->best_carbon;
        $status['algo_status'][$idx - 1]['exec_time_s'] = $result->exec_time_s;
        $status['percent']      = 100;
        $status['updated_at']   = date('Y-m-d H:i:s');

        $isLast = $idx >= count($all);
        $status['next']     = !$isLast;
        $status['next_idx'] = $isLast ? null : $idx + 1;
        $status['done']     = $isLast;

        // ETA: avg time of completed algos × remaining
        $doneTimes = [];
        foreach ($status['algo_status'] as $a) {
            if ($a['status'] === 'done' && !empty($a['exec_time_s'])) $doneTimes[] = $a['exec_time_s'];
        }
        if ($doneTimes && !$isLast) {
            $avg = array_sum($doneTimes) / count($doneTimes);
            $status['eta_s'] = round($avg * (count($all) - $idx));
        } else {
            $status['eta_s'] = 0;
        }
        self::writeStatus($jobId, $status);

        if ($isLast) {
            Job::setStatus($jobId, 'complete');
            Logger::info($jobId, "All " . count($all) . " algorithms complete.");
        }
        return $status;
    }

    // ------------------------------------------------------------ internals

    private static function initialAlgoStatus(array $all): array
    {
        $out = [];
        foreach ($all as $idx => $info) {
            $out[] = [
                'idx'         => $idx,
                'name'        => $info['name'],
                'status'      => 'pending',
                'best_carbon' => null,
                'exec_time_s' => null,
            ];
        }
        return $out;
    }

    private static function persistResult(string $jobId, int $idx, AlgoResult $r): string
    {
        $name = preg_replace('/[^A-Za-z0-9_-]/', '_', $r->algo_name);
        $rel  = "storage/results/$jobId/{$idx}_{$name}.json";
        $abs  = Paths::root() . '/' . $rel;
        Paths::ensure(dirname($abs));
        file_put_contents($abs, json_encode($r->toArray(), JSON_UNESCAPED_SLASHES));
        return $rel;
    }

    private static function buildProblem(string $jobId): Problem
    {
        $job = Job::get($jobId);
        if (!$job) throw new RuntimeException("Unknown job: $jobId");

        $elements = Db::fetchAll(
            'SELECT id AS element_id, element_idx AS idx, type, name, volume_m3, area_m2
             FROM elements WHERE job_id = ? ORDER BY element_idx',
            [$jobId]
        );
        if (!$elements) throw new RuntimeException("No elements parsed; rerun parse_model.php");

        $cfg    = $GLOBALS['APP_CONFIG']['carbon'];
        $stages = explode(',', (string)$job['lifecycle_stages']);
        return Problem::build($jobId, $elements, $stages,
            (int)$cfg['default_transport_distance_km'], (float)$cfg['install_waste_pct']);
    }

    public static function writeStatus(string $jobId, array $status): void
    {
        $path = Paths::statusFile($jobId);
        $tmp  = $path . '.tmp';
        file_put_contents($tmp, json_encode($status, JSON_UNESCAPED_SLASHES));
        @rename($tmp, $path);
    }

    public static function readStatus(string $jobId): ?array
    {
        $path = Paths::statusFile($jobId);
        if (!is_file($path)) return null;
        $raw = file_get_contents($path);
        $j = json_decode($raw, true);
        return is_array($j) ? $j : null;
    }
}
