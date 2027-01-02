<?php
/**
 * One budget for everything heavy (2.4), and the dashboard's recording settings.
 *
 * Shared hosts limit how much an account may read and write per second. A conversion, a sound job for the PC scan,
 * a clip or a picture job each used to limit only itself, so together (or on a stream with a high bitrate even
 * alone) they went over it, and then the host slows down everything, also the website and the recording.
 *
 * With a limit known (Settings > Recording, or IO_LIMIT_MB in the dashboard's config.php):
 *   - one heavy job runs at a time;
 *   - a conversion's speed is chosen from the recording's bitrate and what is left of the budget;
 *   - once a second the sampler compares what the jobs really read and wrote with their share (the budget minus what
 *     recordings and the website use now) and holds them for a moment (SIGSTOP) when they are over it.
 * Without a limit nothing of this happens.
 */

const LOAD_SHARE   = 0.85;   // of the host's limit
const LOAD_JOB_MIN = 0.3;    // MB/s a job always gets, so it never stands still for good
const QUALITY_CHOICES = ['max', 'best', '720', '480'];   // what the dashboard offers ('' = the default)

// ------------------------------------------------------------------ settings (also used by the dashboard)

/** recording_settings.json next to record.php, edited on the dashboard (Settings > Recording). */
function recording_settings(string $base): array
{
    $s = json_decode((string)@file_get_contents("$base/recording_settings.json"), true) ?: [];
    $q = (string)($s['quality'] ?? '');
    return [
        'quality'     => in_array($q, QUALITY_CHOICES, true) ? $q : '',           // '' = QUALITY in config.php
        'io_limit'    => isset($s['io_limit']) && is_numeric($s['io_limit']) ? max(0.0, min(10000.0, (float)$s['io_limit'])) : null, // null = the dashboard's IO_LIMIT_MB
        'budget'      => array_key_exists('budget', $s) ? (bool)$s['budget'] : true,
        'start_alert' => array_key_exists('start_alert', $s) ? (bool)$s['start_alert'] : true,
    ];
}

/** The host's disk limit in MB/s, 0 = none known. */
function load_limit(string $base): float
{
    $s = recording_settings($base);
    if ($s['io_limit'] !== null) return $s['io_limit'];
    // The dashboard notes its own IO_LIMIT_MB here (the recorder can't read the dashboard's config.php).
    return max(0.0, (float)(json_decode((string)@file_get_contents("$base/recordings/.dashboard_limits.json"), true)['io_limit_mb'] ?? 0));
}

/** What everything together may use, in MB/s, or null when there is no limit (or the budget is switched off). */
function load_budget(string $base): ?float
{
    $limit = load_limit($base);
    return $limit > 0 && recording_settings($base)['budget'] ? $limit * LOAD_SHARE : null;
}

// ------------------------------------------------------------------ measuring

/** Average MB/s over the last whole minutes: ['record', 'convert', 'other'] (from the IO graph's history). */
function load_recent(int $minutes = 3): array
{
    $hist = json_decode((string)@file_get_contents(RECORDINGS_DIR . '/.io_history.json'), true) ?: [];
    $end = intdiv(time(), 60) * 60;
    $sum = ['record' => 0.0, 'convert' => 0.0, 'other' => 0.0];
    $n = 0;
    foreach ($hist as $t => $r) {
        if ((int)$t < $end - $minutes * 60 || (int)$t >= $end) continue;
        $n++;
        $sum['convert'] += (float)($r[2] ?? 0); $sum['record'] += (float)($r[3] ?? 0); $sum['other'] += (float)($r[4] ?? 0);
    }
    foreach ($sum as $k => $v) $sum[$k] = $n ? $v / $n / 60 / 1048576 : 0.0;
    return $sum;
}

/** Which heavy job an ffmpeg command line is, or null (joining live pieces, a single picture: never held back). */
function load_job_kind(string $cmd): ?string
{
    if (strpos($cmd, 'video.part.mp4') !== false) return 'conversion';
    if (preg_match('#/audio/(part%03d|progress\.txt)#', $cmd)) return 'sound';
    if (preg_match('#/clips/[a-f0-9]{8}\.mp4#', $cmd)) return 'clip';
    if (strpos($cmd, '/ai_frames/') !== false) return 'pictures';
    return null;
}

/** The heavy jobs of this account now: [pid => ['kind', 'io' => bytes read + written, 'stopped' => bool]]. */
function load_jobs(string $proc = '/proc'): array
{
    $out = [];
    $uid = function_exists('posix_geteuid') ? posix_geteuid() : getmyuid();
    foreach (glob("$proc/[0-9]*", GLOB_ONLYDIR) ?: [] as $pd) {
        if (strpos((string)@file_get_contents("$pd/comm"), 'ffmpeg') !== 0 || @fileowner($pd) !== $uid) continue;
        $kind = load_job_kind(str_replace("\0", ' ', (string)@file_get_contents("$pd/cmdline")));
        if ($kind === null) continue;
        $io = (string)@file_get_contents("$pd/io");
        $stat = (string)@file_get_contents("$pd/stat");
        $out[(int)basename($pd)] = [
            'kind' => $kind,
            'io' => (preg_match('/^read_bytes: (\d+)/m', $io, $r) ? (int)$r[1] : 0) + (preg_match('/^write_bytes: (\d+)/m', $io, $w) ? (int)$w[1] : 0),
            'stopped' => substr($stat, (int)strrpos($stat, ')') + 2, 1) === 'T',
        ];
    }
    return $out;
}

/** With a budget: must a new heavy job wait because one is running already? Returns that job's kind, or null. */
function load_busy(): ?string
{
    if (load_budget(dirname(RECORDINGS_DIR)) === null) return null;
    foreach (load_jobs() as $j) return $j['kind'];
    return null;
}

// ------------------------------------------------------------------ choosing a speed

/**
 * How many times real time a conversion may go: it reads and writes the recording once, so at 1x it uses twice the
 * bitrate. $room = MB/s that is free for it. Between 1x and $cap, one decimal.
 */
function load_speed(float $bytes, float $seconds, float $room, float $cap): float
{
    if ($bytes <= 0 || $seconds <= 0) return $cap;
    $perX = 2 * $bytes / $seconds / 1048576;
    return round(max(1.0, min($cap, $room / $perX)), 1);
}

/** The conversion speed for a recording of $bytes and $seconds: from the budget, never above CONVERT_SPEED (when set). 0 = no cap. */
function load_conversion_speed(float $bytes, float $seconds): float
{
    $budget = load_budget(dirname(RECORDINGS_DIR));
    if ($budget === null) return CONVERT_SPEED > 0 ? (float)CONVERT_SPEED : 0.0;
    $use = load_recent(10);
    $room = $budget - max(0.5, $use['other']) - (function_exists('any_channel_recording') && any_channel_recording() ? max(1.0, $use['record']) : 0);
    return load_speed($bytes, $seconds, max(LOAD_JOB_MIN, $room), CONVERT_SPEED > 0 ? (float)CONVERT_SPEED : 8.0);
}

/** After sending $bytes that were read from disk in $took seconds: how long to wait so an upload keeps to its share. */
function load_pause(float $bytes, float $took): float
{
    $budget = load_budget(dirname(RECORDINGS_DIR));
    if ($budget === null) return 0.0;
    $room = $budget - max(0.5, load_recent()['other']);
    if (load_jobs()) $room /= 2;   // shares with the running job
    return max(0.0, min(30.0, $bytes / 1048576 / max(0.5, $room) - $took));
}

// ------------------------------------------------------------------ the load log

const LOAD_LOG_HEAD = 'time,limit,budget,average,highest_5s,highest_recording,highest_jobs,highest_other,job,job_may_use,job_held_s,over_limit_s';

/**
 * One line for recordings/.load_log.csv, from about a minute of samples ([bytes of each kind, 'dt' seconds]), in MB/s.
 * $load: what load_tick() knows (the job, what it may use, seconds it was held).
 */
function load_log_line(int $at, array $samples, float $limit, ?float $budget, array $load): ?string
{
    $sum = 0.0; $sec = 0.0; $over = 0.0; $top = null;
    foreach ($samples as $s) {
        $dt = max(0.5, (float)$s['dt']);
        $v = array_map(function ($k) use ($s, $dt) { return $s[$k] / 1048576 / $dt; }, ['record', 'convert', 'other']);
        $all = array_sum($v);
        $sum += $all * $dt; $sec += $dt;
        if ($limit > 0 && $all > $limit) $over += $dt;
        if ($top === null || $all > $top[0]) $top = [$all, $v];
    }
    if ($top === null) return null;
    $n = function ($x) { return $x === null ? '' : number_format((float)$x, 2, '.', ''); };
    return implode(',', [date('Y-m-d H:i', $at), $n($limit), $n($budget), $n($sum / $sec), $n($top[0]), $n($top[1][0]), $n($top[1][1]), $n($top[1][2]),
        implode('+', $load['kinds'] ?? []), $n($load['allow'] ?? null), (string)round($load['held'] ?? 0), (string)round($over)]);
}

/** Adds a line; about two weeks are kept. */
function load_log_add(string $file, string $line): void
{
    clearstatcache(true, $file);
    if (is_file($file) && filesize($file) > 2000000) {
        $keep = (string)file_get_contents($file, false, null, filesize($file) - 1400000);
        file_put_contents("$file.tmp", LOAD_LOG_HEAD . "\n" . substr($keep, (int)strpos($keep, "\n") + 1));
        rename("$file.tmp", $file);
    }
    if (!is_file($file)) $line = LOAD_LOG_HEAD . "\n" . $line;
    @file_put_contents($file, $line . "\n", FILE_APPEND | LOCK_EX);
}

/** For the dashboard: minutes measured since $since, how many went over the limit, and the highest 5 seconds. */
function load_log_summary(string $file, int $since): ?array
{
    if (!is_file($file)) return null;
    $tail = (string)@file_get_contents($file, false, null, max(0, (int)filesize($file) - 160000));
    $out = ['minutes' => 0, 'over' => 0, 'peak' => 0.0, 'peak_at' => 0];
    foreach (explode("\n", $tail) as $l) {
        $c = explode(',', $l);
        if (count($c) < 12 || !($t = strtotime($c[0])) || $t < $since) continue;
        $out['minutes']++;
        if ((int)$c[11] > 0) $out['over']++;
        if ((float)$c[4] > $out['peak']) { $out['peak'] = (float)$c[4]; $out['peak_at'] = $t; }
    }
    return $out;
}

// ------------------------------------------------------------------ holding jobs back (in the IO sampler)

/**
 * One tick of the budget: how much the jobs may still use, and whether they should be stopped now.
 * $s: ['tokens' => MB, 'stopped' => bool]; $used = MB the jobs used since the last tick, $dt = seconds, $allow = MB/s.
 * A job may run ahead by at most 3 seconds' worth; it continues once half a second's worth is there again.
 */
function load_step(array $s, float $used, float $dt, float $allow): array
{
    $tokens = min(3 * $allow, ($s['tokens'] ?? 3 * $allow) + $allow * $dt) - $used;
    $stopped = !empty($s['stopped']);
    if ($tokens < 0) $stopped = true;
    elseif ($stopped && $tokens >= 0.5 * $allow) $stopped = false;
    // Never owe more than a minute: something counted late must not hold a job for long.
    return ['tokens' => max(-60 * $allow, $tokens), 'stopped' => $stopped];
}

function load_signal(array $pids, bool $stop): void
{
    if (!function_exists('posix_kill')) return;
    foreach ($pids as $p) @posix_kill((int)$p, $stop ? 19 : 18);   // SIGSTOP / SIGCONT
}

/** Lets go of every heavy job that is held (also one left behind when the sampler itself was killed). */
function load_release(): void
{
    load_signal(array_keys(array_filter(load_jobs(), function ($j) { return $j['stopped']; })), false);
}

/**
 * Called about once a second by the IO sampler. $others = MB/s that recordings and the website use now.
 * Keeps its own state in $GLOBALS['load'] and notes the situation for the dashboard in recordings/.load.json.
 */
function load_tick(float $others): void
{
    $budget = load_budget(dirname(RECORDINGS_DIR));
    $g = $GLOBALS['load'] ?? ['at' => microtime(true), 'io' => [], 's' => [], 'held' => 0.0, 'used' => 0.0, 'noted' => 0.0];
    $now = microtime(true);
    $dt = max(0.05, min(10, $now - $g['at']));
    $jobs = load_jobs();
    $used = 0.0;
    foreach ($jobs as $pid => $j) if (isset($g['io'][$pid])) $used += max(0, $j['io'] - $g['io'][$pid]) / 1048576;
    $g['io'] = array_map(function ($j) { return $j['io']; }, $jobs);
    $g['used'] = 0.8 * $g['used'] + 0.2 * $used / $dt;
    $allow = $budget === null ? null : max(LOAD_JOB_MIN, $budget - $others);
    if ($allow !== null && $jobs) {
        $g['s'] = load_step($g['s'], $used, $dt, $allow);
        load_signal(array_keys($jobs), $g['s']['stopped']);
        if ($g['s']['stopped']) $g['held'] += $dt;
    } elseif ($jobs && !empty($g['s']['stopped'])) { load_signal(array_keys($jobs), false); $g['s'] = []; }
    else $g['s'] = [];
    $g['at'] = $now;
    if ($jobs) $g['kinds'] = array_values(array_unique(array_merge($g['kinds'] ?? [], array_column($jobs, 'kind'))));   // for the load log
    if ($jobs) $g['allow'] = $allow;
    if ($now - $g['noted'] >= 5) {
        $g['noted'] = $now;
        $kinds = array_values(array_unique(array_column($jobs, 'kind')));
        @file_put_contents(RECORDINGS_DIR . '/.load.json', json_encode(['at' => time(), 'limit' => load_limit(dirname(RECORDINGS_DIR)), 'budget' => $budget,
            'others' => round($others, 2), 'jobs' => $jobs ? round($g['used'], 2) : 0, 'kinds' => $kinds, 'allow' => $allow === null ? null : round($allow, 2), 'held' => round($g['held'])]));
    }
    $GLOBALS['load'] = $g;
}
