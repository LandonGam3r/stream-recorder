<?php
/**
 * Dashboard over HTTP: login, cookies, security headers, action tokens, other sites, odd names.
 * Starts the dashboard with PHP's own web server on a free port, against a temporary recorder folder.
 *
 *   php tests/http_test.php
 */
error_reporting(E_ALL);
$repo = dirname(__DIR__);
$tmp = sys_get_temp_dir() . '/sr-http-' . bin2hex(random_bytes(4));
$rec = "$tmp/server";
mkdir("$rec/secret", 0700, true);
foreach (glob("$repo/server/*.php") as $f) if (basename($f) !== 'config.php') copy($f, "$rec/" . basename($f));
$key = 'TestDashboardKey0123456789';
file_put_contents("$rec/secret/dashboard_key.txt", $key);
// One recording with a little of everything.
$d = "$rec/recordings/somestreamer/2026-11-27_200000_1";
mkdir("$d/clips", 0755, true);
file_put_contents("$d/meta.json", json_encode(['title' => '<img src=x onerror=alert(1)>', 'stream_started' => '2026-11-27 20:00:00', 'video_start' => '2026-11-27 20:00:00.000', 'stream_ended' => '2026-11-27 21:00:00']));
file_put_contents("$d/chat.txt", "[2026-11-27 20:00:05] alice: hello <script>alert(1)</script>\n");
file_put_contents("$d/video.mp4", str_repeat('x', 1000));
file_put_contents("$d/ai_extras.json", json_encode(['clips' => [[0, 10, 'A clip']]]));
// A second recorder folder that was never run: the first-time page.
mkdir("$tmp/fresh", 0755, true);
foreach (glob("$repo/server/*.php") as $f) if (basename($f) !== 'config.php') copy($f, "$tmp/fresh/" . basename($f));

$fails = [];
$pass = 0;
$check = function ($cond, string $what) use (&$fails, &$pass) { if ($cond) $pass++; else $fails[] = $what; };

require __DIR__ . '/http_lib.php';

$port = 0;
$srv = serve($rec, "$repo/dashboard", $port);
try {
    // ---- not logged in
    [$c, $h, $b] = req($port, 'GET', '/');
    $check($c === 200 && strpos($b, 'Dashboard key') !== false, 'login page');
    $csp = $h['content-security-policy'][0] ?? '';
    $check(strpos($csp, "default-src 'none'") !== false && strpos($csp, "frame-ancestors 'none'") !== false && strpos($csp, "script-src 'nonce-") !== false, 'strict content security policy');
    $check(($h['x-frame-options'][0] ?? '') === 'DENY' && ($h['x-content-type-options'][0] ?? '') === 'nosniff' && ($h['referrer-policy'][0] ?? '') === 'no-referrer', 'security headers');
    foreach (['/?api=1' => 401, '/?search=1&q=hello' => 404, '/?ch=somestreamer&file=2026-11-27_200000_1&name=chat.txt' => 404,
        '/?ch=somestreamer&text=2026-11-27_200000_1' => 200, '/?log=_system' => 404, '/?loadlog=1' => 404] as $u => $want) {
        [$c, , $b] = req($port, 'GET', $u);
        $check($c === $want && strpos($b, 'alice') === false, "logged out: $u gives $want and nothing of the recording (got $c)");
    }
    [$c, , $b] = req($port, 'POST', '/?bookmarks=1', ['Content-Type: application/json'], '{"op":"add"}');
    $check($c === 404, 'logged out: actions are refused');

    // ---- logging in
    [$c, , $b] = req($port, 'POST', '/', ['Content-Type: application/x-www-form-urlencoded'], 'key=wrong');
    $check(strpos($b, 'Dashboard key') !== false && !isset($h['set-cookie']), 'wrong key: no login');
    [$c, $h, $b] = req($port, 'POST', '/', ['Content-Type: application/x-www-form-urlencoded', 'Origin: https://evil.example'], 'key=' . $key);
    $check($c === 403, 'login from another site is refused');
    [$c, $h, $b] = req($port, 'POST', '/', ['Content-Type: application/x-www-form-urlencoded'], 'key=' . $key);
    $sc = implode("\n", $h['set-cookie'] ?? []);
    $check(preg_match('/recdash2=([^;]+)/', $sc, $m) === 1, 'right key: logged in');
    $check(stripos($sc, 'httponly') !== false && stripos($sc, 'samesite=strict') !== false, 'cookie is HttpOnly and SameSite=Strict');
    $cookie = 'recdash2=' . ($m[1] ?? '');
    [$c, , $page] = req($port, 'GET', '/', [], null, $cookie);
    $check($c === 200 && preg_match('/name="dash-token" content="([a-f0-9]{64})"/', $page, $t) === 1, 'dashboard with its action token');
    // The header stays at the top while scrolling (2.3.0 lost that to a later "header { position: … }" rule).
    preg_match_all('/(?:^|[\s}])header\s*\{[^}]*position:\s*([a-z]+)/', $page, $hp);
    $check(($hp[1] ?? []) !== [] && end($hp[1]) === 'sticky', 'the header stays sticky (last position rule for it: ' . (end($hp[1]) ?: 'none') . ')');
    $tok = $t[1] ?? '';
    $check(strpos($page, $key) === false, 'the key itself is never in the page');

    // ---- actions need the token and this site
    $act = function (string $path, array $body, array $extra = []) use ($port, $cookie, &$tok) {
        return req($port, 'POST', $path, array_merge(['Content-Type: application/json', "X-Dashboard-Token: $tok"], $extra), json_encode($body), $cookie);
    };
    $rec1 = ['channel' => 'somestreamer', 'folder' => '2026-11-27_200000_1'];
    [$c] = req($port, 'POST', '/?bookmarks=1', ['Content-Type: application/json'], json_encode($rec1 + ['op' => 'add', 't' => 5]), $cookie);
    $check($c === 403, 'no action token: refused');
    [$c] = $act('/?bookmarks=1', $rec1 + ['op' => 'add', 't' => 5], ['Origin: https://evil.example']);
    $check($c === 403, 'other site: refused');
    [$c] = req($port, 'GET', '/?bookmarks=1', [], null, $cookie);
    $check($c !== 200, 'GET does not change anything');
    [$c, , $b] = $act('/?bookmarks=1', $rec1 + ['op' => 'add', 't' => 5, 'note' => '<b>hi</b>']);
    $check($c === 200 && strpos($b, '"ok":true') !== false, 'bookmark with token: works');

    // ---- odd names never reach other folders
    foreach ([['../somestreamer', '2026-11-27_200000_1'], ['somestreamer', '../../secret'], ['kick-..', 'x'], ['youtube-../x', 'x'], ['somestreamer', '2026-11-27_200000_1/..'], ['', '']] as [$ch, $fo]) {
        [$c] = $act('/?footage=1', ['channel' => $ch, 'folder' => $fo, 'op' => 'delete']);
        $check($c === 404 || $c === 400, "footage: '$ch' / '$fo' refused (got $c)");
        [$c] = req($port, 'GET', '/?ch=' . rawurlencode($ch) . '&file=' . rawurlencode($fo) . '&name=meta.json', [], null, $cookie);
        $check($c === 404, "file: '$ch' / '$fo' refused");
    }
    foreach (['../secret/dashboard_key.txt', 'clips/../meta.json', 'clips/abc.mp4', '/etc/passwd', 'secret/dashboard_key.txt'] as $n) {
        [$c] = req($port, 'GET', '/?ch=somestreamer&file=2026-11-27_200000_1&name=' . rawurlencode($n), [], null, $cookie);
        $check($c === 404, "file name '$n' refused");
    }
    [$c, , $b] = req($port, 'GET', '/?ch=somestreamer&file=2026-11-27_200000_1&name=chat.txt', [], null, $cookie);
    $check($c === 200 && strpos($b, 'alice') !== false, 'an allowed file is served');
    [$c, , $b] = $act('/?aiextra=1', $rec1 + ['op' => 'clip', 'index' => 0, 'kind' => 'short', 'upload' => '../../secret/x']);
    $check($c === 400, 'clip upload to an unknown account name: refused');
    [$c] = $act('/?aiextra=1', $rec1 + ['op' => 'digest_read', 'week' => '../../x']);
    $check($c === 404, 'digest with an odd week: refused');
    [$c] = req($port, 'GET', '/?search=1&q=a', [], null, $cookie);
    $check($c === 400, 'search: too short');
    [$c, , $b] = req($port, 'GET', '/?search=1&q=hello', [], null, $cookie);
    $check($c === 200 && strpos($b, '"kind":"chat"') !== false, 'search works');
    [$c] = req($port, 'GET', '/?search=1&q=hello&in=' . rawurlencode('../x'), [], null, $cookie);
    $check($c === 400, 'search in an odd streamer: refused');
    [$c] = $act('/?streamers=1', ['op' => 'add', 'channel' => 'https://evil.example/../x']);
    $check($c === 400, 'add streamer: a link to another site is refused');
    [$c, , $b] = req($port, 'GET', '/?guide=list', [], null, $cookie);
    $check($c === 200 && strpos($b, '"name":"platforms"') !== false, 'guides: list');
    foreach (['../config', 'x', 'readme.md'] as $n) { [$c] = req($port, 'GET', '/?guide=' . rawurlencode($n), [], null, $cookie); $check($c === 404, "guide '$n' refused"); }
    foreach (['../secret', 'a b', 'somestreamer/../x'] as $n) { [$c] = req($port, 'GET', '/?chimg=' . rawurlencode($n), [], null, $cookie); $check($c === 404, "streamer picture '$n' refused"); }
    [$c] = req($port, 'GET', '/?chimg=somestreamer', [], null, $cookie);
    $check($c === 404, 'streamer picture: none yet');
    [$c] = req($port, 'GET', '/?guide=list');
    $check($c === 404, 'guides: not without logging in');
    [$c] = req($port, 'POST', '/?lookup=1', ['Content-Type: application/json'], json_encode(['name' => 'abc']), $cookie);
    $check($c === 403, 'name lookup: needs the action token');
    foreach (['../x', 'a b', 'https://evil.example/x', ''] as $n) {
        [$c] = $act('/?lookup=1', ['name' => $n]);
        $check($c === 400, "name lookup: '$n' refused");
    }

    // ---- 2.4: quality, recording settings, live clips, questions over all recordings
    foreach ([['quality', '4k; rm'], ['live_clips', ['on' => true, 'max' => 5, 'words' => ['<b>', 'clip it']]], ['auto_shorts', ['count' => 2, 'upload' => '../x']]] as [$k, $v]) {
        [$c] = $act('/?streamers=1', ['op' => 'set', 'channel' => 'somestreamer', $k => $v]);
        $check($c === ($k === 'live_clips' ? 200 : 409), "streamer setting $k: checked (got $c)");
    }
    [$c] = $act('/?streamers=1', ['op' => 'set', 'channel' => 'somestreamer', 'quality' => 'max']);
    $check($c === 200 && (json_decode((string)file_get_contents("$rec/channels.json"), true)['somestreamer']['quality'] ?? '') === 'max', 'quality per streamer is saved');
    foreach ([[['quality' => '../x'], 400], [['io_limit' => 'abc'], 400], [['io_limit' => 6.9, 'budget' => true], 200]] as [$in, $want]) { [$c] = $act('/?recsettings=1', $in); $check($c === $want, 'recording settings: ' . json_encode($in) . " gives $want (got $c)"); }
    foreach (['asks', 'recsettings', 'twitchclips'] as $u) { [$c] = req($port, 'POST', "/?$u=1", ['Content-Type: application/json'], '{"op":"add"}', $cookie); $check($c === 403, "$u: needs the action token"); }
    [$c] = $act('/?asks=1', ['op' => 'add', 'q' => 'Has it happened?']);
    $check($c === 409, 'a question without an API key: refused with the reason');
    file_put_contents("$rec/secret/anthropic.enc", 'x');
    [$c] = $act('/?asks=1', ['op' => 'add', 'q' => 'Has it happened?', 'channel' => '../x']);
    $check($c === 400, 'a question about an odd streamer: refused');
    [$c] = $act('/?asks=1', ['op' => 'add', 'q' => '<img src=x> happened?']);
    $check($c === 200, 'a question over all recordings');
    [$c] = $act('/?twitchclips=1', ['op' => 'connect', 'client_id' => 'http://evil.example/']);
    $check($c === 400, 'an odd Client ID: refused');
    [$c] = $act('/?aiextra=1', $rec1 + ['op' => 'clip', 'index' => 0, 'kind' => 'short', 'upload' => '', 'title' => 'Mine']);
    $check($c === 200 && strpos((string)file_get_contents("$d/clips.json"), '"title":"Mine"') !== false, 'a Short with its own title');
    [$c] = $act('/?aiextra=1', $rec1 + ['op' => 'clip', 'live' => '../../x', 'kind' => 'short', 'upload' => '']);
    $check($c === 400, 'an odd live clip: refused');
    [$c] = $act('/?aiextra=1', $rec1 + ['op' => 'clip_now']);
    $check($c === 409, 'Clip now on a stream that has ended: refused');
    [$c, , $b] = req($port, 'GET', '/?api=1', [], null, $cookie);
    $j = json_decode($b, true);
    $check($c === 200 && ($j['recording']['limit'] ?? 0) === 6.9 && is_array($j['asks']['items'] ?? null) && ($j['twitch_clips']['connected'] ?? null) === false, 'the dashboard gets its 2.4 data');

    // ---- pages that show outside text keep it as text
    [$c, , $b] = req($port, 'GET', '/?ch=somestreamer&text=2026-11-27_200000_1', [], null, $cookie);
    $check($c === 200 && strpos($b, '<img src=x') === false && strpos($b, '\u003Cimg src=x') !== false, 'text view: the title is data, not HTML');
    $csp = '';
    [$c, $h] = req($port, 'GET', '/?ch=somestreamer&play=2026-11-27_200000_1', [], null, $cookie);
    $csp = $h['content-security-policy'][0] ?? '';
    $check($c === 200 && strpos($csp, 'img-src data: blob: https://static-cdn.jtvnw.net') !== false && strpos($csp, "default-src 'none'") !== false, 'player: emote sites only for pictures');
} finally {
    proc_terminate($srv);
}

// ---- a fresh install shows the first-time page, with nothing secret in it
$srv = serve("$tmp/fresh", "$repo/dashboard", $port);
try {
    [$c, , $b] = req($port, 'GET', '/');
    $check($c === 503 && strpos($b, 'almost there') !== false && strpos($b, 'REC_KEY=') !== false, 'first-time page');
    $check(strpos($b, 'dashboard_key.txt') !== false && !preg_match('/REC_KEY=[A-Za-z0-9]{16}/', $b), 'no key made by the server in it');
    [$c] = req($port, 'GET', '/?api=1');
    $check($c === 503, 'nothing else works before the key exists');
} finally {
    proc_terminate($srv);
}

exec('rm -rf ' . escapeshellarg($tmp));
foreach ($fails as $f) echo "FAIL  $f\n";
printf("%d HTTP checks passed, %d failed\n", $pass, count($fails));
exit($fails ? 1 : 0);
