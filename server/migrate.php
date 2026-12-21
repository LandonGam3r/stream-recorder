<?php
/**
 * Stream Recorder - data format version and migrations (docs/03-design.md, ADR 0008).
 *
 * One number describes the format of everything the recorder stores besides the recordings themselves
 * (streamer list, state, queues, settings): recordings/.data-version. When the code knows a newer format,
 * the manager backs up the small files and runs the missing steps in order, before any recording run starts.
 *
 * Rules for a step:
 *  - it brings the data from version n-1 to n, and nothing else;
 *  - it can run twice without harm (a run can be stopped halfway);
 *  - it never touches recording folders (video, chat, text keep their format);
 *  - it has a test in tests/test_migrate.php.
 */

const DATA_VERSION = 2;   // the newest format this code writes

/** [version => [description, function]] - in order. */
function migration_steps(): array
{
    return [
        1 => ['Data format versions start (2.2): switch values stored as true/false, outdated YouTube address cache removed', function (): void {
            // Streamer list: "enabled" as true/false (very old dashboards stored "1"/"0"), entries always objects.
            if (is_file(CHANNELS_FILE)) {
                channels_update(function (array &$list): void {
                    foreach ($list as $k => $c) {
                        if (!is_array($c)) { $list[$k] = ['enabled' => (bool)$c]; continue; }
                        if (array_key_exists('enabled', $c) && !is_bool($c['enabled'])) $list[$k]['enabled'] = in_array($c['enabled'], [1, '1', 'true', 'on', 'yes'], true);
                    }
                });
            }
            // YouTube addresses cached by 2.1 test builds without sound or quality: fetched again anyway, so drop them.
            $cache = RECORDINGS_DIR . '/.ytdlp_hls.json';
            if (is_file($cache)) {
                $c = json_decode((string)file_get_contents($cache), true) ?: [];
                foreach ($c as $id => $e) if ((int)($e['v'] ?? 0) < 4) unset($c[$id]);
                file_put_contents($cache, json_encode($c));
            }
        }],
        2 => ['Live check-ins (2.3): on/off becomes "only while the dashboard is open" / off', function (): void {
            $f = dirname(RECORDINGS_DIR) . '/summary_settings.json';
            if (!is_file($f)) return;
            $s = json_decode((string)file_get_contents($f), true);
            if (!is_array($s) || !is_bool($s['checkins'] ?? null)) return;   // not set, or already new
            $s['checkins'] = $s['checkins'] ? 'watching' : 'off';
            file_put_contents($f, json_encode($s, JSON_PRETTY_PRINT));
        }],
    ];
}

/** The format the stored data is in now: 0 for data from before 2.2 (or a fresh install). */
function data_version(): int
{
    $v = trim((string)@file_get_contents(RECORDINGS_DIR . '/.data-version'));
    return preg_match('/^\d+$/', $v) ? (int)$v : 0;
}

/**
 * Brings the stored data up to DATA_VERSION. Returns what happened (for the log and the tests):
 * 'current', 'newer' (data from a newer version: left alone), 'migrated' or 'failed: ...'.
 */
function migrate_data(): string
{
    $cur = data_version();
    if ($cur === DATA_VERSION) return 'current';
    if ($cur > DATA_VERSION) {
        if (empty($GLOBALS['dataNewerLogged'])) { $GLOBALS['dataNewerLogged'] = 1; logmsg("Stored data is in format $cur, newer than this version knows (" . DATA_VERSION . "): an older version was put back. It keeps working where it can; to go back fully, restore the backup the newer version made (recordings/.backup-*)."); }
        return 'newer';
    }
    @mkdir(RECORDINGS_DIR, 0755, true);
    $lk = fopen(RECORDINGS_DIR . '/.migrate.lock', 'c');
    if (!$lk || !flock($lk, LOCK_EX | LOCK_NB)) return 'current';   // another run is migrating right now
    $cur = data_version();
    if ($cur >= DATA_VERSION) { flock($lk, LOCK_UN); return 'current'; }
    $fresh = !is_file(CHANNELS_FILE) && !glob(RECORDINGS_DIR . '/*/state.json');
    if (!$fresh) {
        $b = migrate_backup($cur, DATA_VERSION);
        logmsg("Updating the stored data from format $cur to " . DATA_VERSION . " - backup in recordings/" . basename($b));
    }
    foreach (migration_steps() as $v => [$what, $fn]) {
        if ($v <= $cur) continue;
        try { $fn(); } catch (Throwable $e) {
            flock($lk, LOCK_UN);
            $msg = "Updating the stored data stopped at step $v ($what): " . $e->getMessage();
            logmsg($msg);
            if (function_exists('alert')) alert('Updating the stored data failed', $msg . "\n\nRecording goes on with the data as it is; the backup is in recordings/.backup-$cur-" . DATA_VERSION . ". Send this message to the developer.\n", 'warning');
            return 'failed: ' . $e->getMessage();
        }
        file_put_contents(RECORDINGS_DIR . '/.data-version', (string)$v);
        if (!$fresh) logmsg("Stored data updated to format $v: $what");
    }
    flock($lk, LOCK_UN);
    return 'migrated';
}

/** Copies the small settings and state files (not the recordings) to recordings/.backup-<from>-<to>/; keeps the 3 newest backups. */
function migrate_backup(int $from, int $to): string
{
    $dst = RECORDINGS_DIR . "/.backup-$from-$to";
    @mkdir($dst, 0700, true);
    $files = array_merge(
        array_filter([CHANNELS_FILE, MOMENTS_FILE, dirname(RECORDINGS_DIR) . '/summary_settings.json', dirname(RECORDINGS_DIR) . '/recording_settings.json'], 'is_file'),
        glob(RECORDINGS_DIR . '/.*.json') ?: [],
        glob(RECORDINGS_DIR . '/*/state.json') ?: [],
        glob(RECORDINGS_DIR . '/*/.*.json') ?: []
    );
    $base = dirname(RECORDINGS_DIR);
    foreach ($files as $f) {
        $rel = ltrim(substr($f, strlen($base)), '/');
        @mkdir(dirname("$dst/$rel"), 0700, true);
        @copy($f, "$dst/$rel");
    }
    file_put_contents("$dst/README.txt", "Backup made before updating the stored data from format $from to $to (" . date('Y-m-d H:i') . ").\n"
        . "To go back: put the files back in the same places (paths are relative to the recorder folder) and write $from in recordings/.data-version.\n");
    $all = glob(RECORDINGS_DIR . '/.backup-*', GLOB_ONLYDIR) ?: [];
    usort($all, function ($a, $b) { return filemtime($b) <=> filemtime($a); });
    foreach (array_slice($all, 3) as $old) migrate_rmdir($old);
    return $dst;
}

function migrate_rmdir(string $d): void
{
    foreach (scandir($d) ?: [] as $e) {
        if ($e === '.' || $e === '..') continue;
        is_dir("$d/$e") ? migrate_rmdir("$d/$e") : @unlink("$d/$e");
    }
    @rmdir($d);
}
