<?php
/**
 * For the dashboard's pages (required by record.php):
 *   - the status page: once a minute, how each part is doing, kept per day for 60 days (recordings/.status.json);
 *   - each streamer's profile picture and banner from Twitch, Kick or YouTube (recordings/<streamer>/.avatar, .banner);
 *   - a small preview picture of each finished recording (preview.jpg).
 */

const STATUS_DAYS = 60;

/** The parts of the status page, in order: id => name. */
const STATUS_PARTS = [
    'recorder' => 'Recorder (cron)', 'twitch' => 'Twitch', 'kick' => 'Kick', 'youtube' => 'YouTube Live',
    'youtube_video' => 'YouTube Live video', 'conversion' => 'MP4 conversion', 'upload' => 'YouTube upload',
    'twitch_login' => 'Twitch login', 'claude' => 'Claude', 'disk' => 'Disk space',
];

/** How each part is doing right now: id => [state 'ok'|'warn'|'bad', detail]. Parts that aren't used are left out. */
function status_now(): array
{
    $now = ['recorder' => ['ok', 'runs every minute']];
    $chans = function_exists('channels_load') ? channels_load(true) : [];
    $per = [];
    foreach ($chans as $ch => $c) {
        if (!is_string($ch) || empty($c['enabled'])) continue;
        $P = platform_parse($ch);
        if (!$P) continue;
        $st = json_decode((string)@file_get_contents(RECORDINGS_DIR . "/$ch/state.json"), true) ?: [];
        $per[$P['platform']][] = [$P['name'], (int)($st['platform_errors'] ?? 0), !empty($st['not_found'])];
        if ($P['platform'] === 'youtube' && !empty($st['stream_id'])) {
            $now['youtube_video'] = !empty($st['video_refused']) ? ['bad', 'YouTube refuses the video of ' . $P['name'] . ' (chat is recorded)'] : ['ok', 'recording ' . $P['name']];
        }
    }
    foreach (['twitch', 'kick', 'youtube'] as $p) {
        if (empty($per[$p])) continue;
        $failing = array_filter($per[$p], function ($x) { return $x[1] >= 3; });
        $flaky = array_filter($per[$p], function ($x) { return $x[1] > 0 && $x[1] < 3; });
        $now[$p] = $failing ? ['bad', 'live check failing for ' . implode(', ', array_column($failing, 0))]
            : ($flaky ? ['warn', 'a live check failed just now (' . implode(', ', array_column($flaky, 0)) . ')'] : ['ok', count($per[$p]) . ' streamer(s) checked']);
    }
    // Recent warnings, by part (the last hour).
    $recent = [];
    foreach (json_decode((string)@file_get_contents(RECORDINGS_DIR . '/.notifications.json'), true) ?: [] as $n) {
        if (time() - (int)strtotime((string)($n['time'] ?? '')) > 3600) break;
        if (($n['level'] ?? '') !== 'warning') continue;
        $part = status_part_of((string)($n['subject'] ?? ''));
        if ($part && !isset($recent[$part])) $recent[$part] = (string)$n['subject'];
    }
    $q = json_decode((string)@file_get_contents(RECORDINGS_DIR . '/.convert_queue.json'), true) ?: [];
    $now['conversion'] = isset($recent['conversion']) ? ['bad', $recent['conversion']] : ['ok', $q ? count($q) . ' waiting or running' : 'nothing to do'];
    $acc = glob(secret_dir() . '/youtube_*.enc') ?: [];
    if ($acc) $now['upload'] = isset($recent['upload']) ? ['bad', $recent['upload']] : ['ok', count($acc) . ' account(s)'];
    $tok = json_decode((string)@file_get_contents(secret_dir() . '/token_status.json'), true) ?: [];
    if (is_file(secret_dir() . '/token.enc')) {
        $now['twitch_login'] = ($tok['status'] ?? '') === 'invalid' ? ['bad', 'the Twitch token does not work'] : ['ok', 'ad-free where you are subscribed'];
    }
    if (is_file(secret_dir() . '/anthropic.enc')) {
        $as = json_decode((string)@file_get_contents(secret_dir() . '/anthropic_status.json'), true) ?: [];
        $now['claude'] = ($as['ok'] ?? null) === false ? ['bad', (string)($as['error'] ?? 'the key does not work')]
            : (isset($recent['claude']) ? ['warn', $recent['claude']] : ['ok', 'summaries, clips, check-ins']);
    }
    if (MIN_FREE_GB > 0 && function_exists('free_space_bytes') && ($free = free_space_bytes()) !== null) {
        $gb = $free / 1073741824;
        $now['disk'] = $gb < MIN_FREE_GB ? ['bad', sprintf('%.1f GB free - recording is paused', $gb)]
            : ($gb < 2 * MIN_FREE_GB ? ['warn', sprintf('%.1f GB free - getting low', $gb)] : ['ok', sprintf('%.0f GB free', $gb)]);
    }
    foreach (['twitch', 'kick', 'youtube'] as $p) if (isset($recent[$p], $now[$p]) && $now[$p][0] === 'ok') $now[$p] = ['warn', $recent[$p]];
    return $now;
}

/** Which part an alert belongs to (by its subject), or null. */
function status_part_of(string $subject): ?string
{
    $map = [
        '/^YouTube refuses the video/i' => 'youtube_video', '/^Kick refuses/i' => 'kick', '/^YouTube refuses this server/i' => 'youtube',
        '/^Twitch refuses/i' => 'twitch', '/MP4 conversion|MP4 shorter|disk space to convert/i' => 'conversion',
        '/^YouTube upload/i' => 'upload', '/Twitch token/i' => 'twitch_login', '/^AI summary failed|^Stored keys/i' => 'claude',
        '/disk (almost full|space getting low)|disk almost full/i' => 'disk', '/^Recorder cannot/i' => 'recorder',
    ];
    foreach ($map as $re => $part) if (preg_match($re, $subject)) return $part;
    return null;
}

/** Once a minute in the manager: counts this minute's state of each part into today's row. */
function status_tick(): void
{
    $f = RECORDINGS_DIR . '/.status.json';
    $h = @fopen($f, 'c+');
    if (!$h) return;
    flock($h, LOCK_EX);
    $s = json_decode((string)stream_get_contents($h), true) ?: [];
    $minute = intdiv(time(), 60);
    if (($s['minute'] ?? 0) === $minute) { flock($h, LOCK_UN); fclose($h); return; }   // counted already
    $now = status_now();
    $day = date('Y-m-d');
    foreach ($now as $part => [$state]) {
        $row = $s['days'][$day][$part] ?? [0, 0, 0];
        $row[$state === 'ok' ? 0 : ($state === 'warn' ? 1 : 2)]++;
        $s['days'][$day][$part] = $row;
    }
    // Minutes the cron job did not run at all count against the recorder.
    $last = (int)($s['minute'] ?? 0);
    if ($last && $minute - $last > 2 && $minute - $last < 1440) {
        $s['days'][$day]['recorder'][2] = ($s['days'][$day]['recorder'][2] ?? 0) + ($minute - $last - 1);
    }
    $s['minute'] = $minute;
    $s['now'] = $now;
    $s['at'] = time();
    ksort($s['days']);
    $s['days'] = array_slice($s['days'], -STATUS_DAYS, null, true);
    ftruncate($h, 0);
    rewind($h);
    fwrite($h, json_encode($s, JSON_UNESCAPED_UNICODE));
    flock($h, LOCK_UN);
    fclose($h);
}

// ---------------------------------------------------------------- streamer pictures

/** The profile picture and banner of one streamer per run, refreshed once a day. */
function process_channel_images(): void
{
    $oldest = null;
    foreach (channels_load(true) as $ch => $c) {
        if (!is_string($ch) || !preg_match(STREAMER_KEY_RE, $ch)) continue;
        $j = json_decode((string)@file_get_contents(RECORDINGS_DIR . "/$ch/.images.json"), true) ?: [];
        $age = time() - (int)($j['at'] ?? 0);
        $due = empty($j['avatar']) && (int)($j['v'] ?? 0) < 2 ? 0 : 86400;   // no picture yet from an older version: try again now
        if ($age > $due && ($oldest === null || $age > $oldest[1])) $oldest = [$ch, $age];
    }
    if ($oldest) channel_images_fetch($oldest[0]);
}

function channel_images_fetch(string $ch): void
{
    $P = platform_parse($ch);
    if (!$P) return;
    $dir = RECORDINGS_DIR . "/$ch";
    @mkdir($dir, 0755, true);
    $urls = ['avatar' => '', 'banner' => ''];
    $code = 0;
    if ($P['platform'] === 'twitch') {
        $j = gql('query($l: String!) { user(login: $l) { profileImageURL(width: 300) bannerImageURL } }', ['l' => $P['name']], false, $code);
        $u = $j['user'] ?? null;   // gql() returns the data part already
        $urls = ['avatar' => (string)($u['profileImageURL'] ?? ''), 'banner' => (string)($u['bannerImageURL'] ?? '')];
    } elseif ($P['platform'] === 'kick') {
        $k = kick_channel($P['name'], $code);
        $urls = ['avatar' => (string)($k['user']['profile_pic'] ?? ''), 'banner' => (string)($k['banner_image']['url'] ?? '')];
    } else {
        $url = strpos($P['name'], 'UC') === 0 && strlen($P['name']) === 24 ? 'https://www.youtube.com/channel/' . $P['name'] : 'https://www.youtube.com/@' . rawurlencode($P['name']);
        $html = (string)http_request(platform_url($url), null, ['User-Agent: ' . PLATFORM_UA, 'Accept-Language: en-US,en;q=0.9', 'Cookie: SOCS=CAI; CONSENT=YES+1'], 15, $code);
        if (preg_match('/<meta property="og:image" content="([^"]+)"/', $html, $m)) $urls['avatar'] = html_entity_decode($m[1], ENT_QUOTES);
        if (preg_match('/"banner":\{[^{]*?"(?:imageBannerViewModel|image)"?:?\{?[^}]*?"url":"(https:\/\/yt3\.googleusercontent\.com\/[^"]+)"/', $html, $m)
            || preg_match('/"url":"(https:\/\/yt3\.googleusercontent\.com\/[^"]+=w1060[^"]*)"/', $html, $m)) $urls['banner'] = str_replace('&', '&', $m[1]);
    }
    $info = ['at' => time(), 'v' => 2];
    foreach (['avatar' => 256, 'banner' => 1280] as $kind => $w) {
        $info[$kind] = false;
        if (!preg_match('#^https://#', $urls[$kind])) { @unlink("$dir/.$kind"); continue; }
        $c = 0;
        $img = http_request($urls[$kind], null, ['User-Agent: ' . PLATFORM_UA], 15, $c);
        if ($img === null || $c !== 200 || strlen($img) > 8 * 1048576 || !@getimagesizefromstring($img)) continue;
        $img = image_shrink($img, $w) ?? $img;
        $type = @getimagesizefromstring($img)['mime'] ?? '';
        if (!in_array($type, ['image/jpeg', 'image/png', 'image/webp', 'image/gif'], true)) continue;
        file_put_contents("$dir/.$kind.tmp", $img);
        rename("$dir/.$kind.tmp", "$dir/.$kind");
        $info[$kind] = $type;
    }
    file_put_contents("$dir/.images.json", json_encode($info));
}

/** A picture made smaller (as JPEG) when GD is there and it is wider than $w; null to keep it as it is. */
function image_shrink(string $img, int $w): ?string
{
    if (!function_exists('imagecreatefromstring')) return null;
    $src = @imagecreatefromstring($img);
    if (!$src) return null;
    $sw = imagesx($src);
    $sh = imagesy($src);
    if ($sw <= $w && strlen($img) < 400000) { imagedestroy($src); return null; }
    $nw = min($w, $sw);
    $nh = max(1, (int)round($sh * $nw / $sw));
    $dst = imagecreatetruecolor($nw, $nh);
    imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $sw, $sh);
    ob_start();
    imagejpeg($dst, null, 82);
    $out = (string)ob_get_clean();
    imagedestroy($src);
    imagedestroy($dst);
    return $out !== '' ? $out : null;
}

// ---------------------------------------------------------------- recording previews

/** A small picture (preview.jpg) for up to two finished recordings per run that have none yet. */
function process_previews(): void
{
    $ff = find_ffmpeg();
    if (!$ff) return;
    $made = 0;
    foreach (glob(RECORDINGS_DIR . '/*/*/video.mp4') ?: [] as $mp4) {
        $d = dirname($mp4);
        if (is_file("$d/preview.jpg") || is_file("$d/.preview_failed") || recording_in_use($d)) continue;
        $meta = json_decode((string)@file_get_contents("$d/meta.json"), true) ?: [];
        $len = (float)($meta['recorded_seconds'] ?? 0);
        $at = $len > 0 ? max(1, min($len * 0.25, $len - 1)) : 30;
        $o = [];
        $rc = 1;
        @exec(escapeshellarg($ff) . ' -v error -y -ss ' . sprintf('%.1f', $at) . ' -i ' . escapeshellarg($mp4)
            . ' -frames:v 1 -vf scale=480:-2 -q:v 5 ' . escapeshellarg("$d/preview.jpg.tmp.jpg") . ' 2>&1', $o, $rc);
        if ($rc === 0 && @filesize("$d/preview.jpg.tmp.jpg") > 0) rename("$d/preview.jpg.tmp.jpg", "$d/preview.jpg");
        else { @unlink("$d/preview.jpg.tmp.jpg"); @touch("$d/.preview_failed"); }
        if (++$made >= 2) break;
    }
}
