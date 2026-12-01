<?php
/**
 * Upgrade test (docs/MAINTENANCE.md, UR-1 … UR-5): an install with the previous release's stored data gets this
 * version's files, and everything must still be there - streamers and their settings, recordings with their text,
 * the old config.php, the login.
 *
 *   php tests/upgrade_test.php
 *
 * The data of each earlier release lives in tests/fixtures/upgrade/<version>/ (a recorder folder without the program
 * files). When a release changes the stored data, add a snapshot of the release before it there.
 */
error_reporting(E_ALL);
$repo = dirname(__DIR__);
require __DIR__ . '/http_lib.php';
$fails = [];
$pass = 0;
$check = function ($cond, string $what) use (&$fails, &$pass) { if ($cond) $pass++; else $fails[] = $what; };

foreach (glob(__DIR__ . '/fixtures/upgrade/*', GLOB_ONLYDIR) ?: [] as $fixture) {
    $from = basename($fixture);
    $tmp = sys_get_temp_dir() . '/sr-upgrade-' . bin2hex(random_bytes(4));
    $rec = "$tmp/server";
    copy_tree($fixture, $rec);
    // "Upload the new files over the old ones".
    foreach (glob("$repo/server/*.php") as $f) if (basename($f) !== 'config.php') copy($f, "$rec/" . basename($f));
    @mkdir("$rec/secret", 0700, true);
    $key = 'UpgradeTestKey0123456789ab';
    file_put_contents("$rec/secret/dashboard_key.txt", $key);
    $channelsBefore = json_decode(file_get_contents("$rec/channels.json"), true);
    $fromFormat = (int)trim((string)@file_get_contents("$rec/recordings/.data-version"));
    $aiBefore = json_decode((string)@file_get_contents("$rec/summary_settings.json"), true);

    // The stored data is brought up to date (as the manager does on its next run).
    exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg("$rec/record.php") . ' --migrate 2>&1', $out, $rc);
    $check($rc === 0 && strpos(implode(' ', $out), 'updated to format') !== false, "$from: the old config.php loads and the data is migrated (" . implode(' ', $out) . ')');
    $check(is_file("$rec/recordings/.data-version") && glob("$rec/recordings/.backup-$fromFormat-*", GLOB_ONLYDIR), "$from: data version written, backup made (from format $fromFormat)");
    if (is_array($aiBefore) && is_bool($aiBefore['checkins'] ?? null)) {
        $ai = json_decode((string)file_get_contents("$rec/summary_settings.json"), true);
        $check(($ai['checkins'] ?? null) === ($aiBefore['checkins'] ? 'watching' : 'off') && ($ai['model'] ?? '') === $aiBefore['model'], "$from: live check-ins on/off became the new setting, the rest kept");
    }
    $out = [];
    exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg("$rec/record.php") . ' --migrate 2>&1', $out, $rc);
    $check($rc === 0 && strpos(implode(' ', $out), 'already up to date') !== false, "$from: a second run has nothing to do");

    $after = json_decode(file_get_contents("$rec/channels.json"), true);
    $check(array_keys($after) === array_keys($channelsBefore), "$from: every streamer is still there");
    foreach ($channelsBefore as $ch => $c) {
        foreach ($c as $k => $v) if ($k !== 'enabled') $check(($after[$ch][$k] ?? null) === $v, "$from: $ch keeps its setting $k");
    }
    $check(is_file("$rec/config.php") && strpos(file_get_contents("$rec/config.php"), "'QUALITY', 'best'") !== false, "$from: config.php untouched");

    // The dashboard (new version) on the migrated data.
    $port = 0;
    $srv = serve($rec, "$repo/dashboard", $port);
    try {
        [$c, $h] = req($port, 'POST', '/', ['Content-Type: application/x-www-form-urlencoded'], 'key=' . $key);
        $check(preg_match('/recdash2=([^;]+)/', implode("\n", $h['set-cookie'] ?? []), $m) === 1, "$from: logging in works");
        $cookie = 'recdash2=' . ($m[1] ?? '');
        [$c, , $b] = req($port, 'GET', '/?api=1', [], null, $cookie);
        $d = json_decode($b, true) ?: [];
        $names = array_column($d['channels'] ?? [], 'name');
        foreach (array_keys($channelsBefore) as $ch) $check(in_array($ch, $names, true), "$from: dashboard lists $ch");
        $ss = array_values(array_filter($d['channels'] ?? [], function ($c) { return $c['name'] === 'somestreamer'; }))[0] ?? [];
        $check(!empty($ss['enabled']), "$from: somestreamer still switched on");
        $r = $ss['recordings'][0] ?? [];
        $check(($r['title'] ?? '') === 'Upgrade test stream' && ($r['folder'] ?? '') === '2026-11-20_200000_42', "$from: the old recording is listed with its title");
        [$c, , $b] = req($port, 'GET', '/?ch=somestreamer&text=2026-11-20_200000_42', [], null, $cookie);
        $check($c === 200, "$from: its text view opens");
        [$c, , $b] = req($port, 'GET', '/?search=1&q=reactor', [], null, $cookie);
        $check($c === 200 && strpos($b, 'flooding') !== false, "$from: its chat and summary are found by search");
        [$c, , $b] = req($port, 'GET', '/?ch=somestreamer&file=2026-11-20_200000_42&name=chat.txt', [], null, $cookie);
        $check($c === 200 && strpos($b, 'alice') !== false, "$from: its chat file is served");
    } finally {
        proc_terminate($srv);
    }
    rm_tree($tmp);
}

foreach ($fails as $f) echo "FAIL  $f\n";
echo "$pass upgrade checks passed, " . count($fails) . " failed\n";
exit($fails ? 1 : 0);
