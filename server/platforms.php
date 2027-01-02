<?php
/**
 * Platforms: how the recorder talks to Twitch, Kick and YouTube Live (required by record.php; the dashboard
 * uses platform_parse() and the access test).
 *
 * A streamer key in channels.json is also its folder name in recordings/, and names the platform:
 *   "somename"            Twitch (as before, so existing lists and folders keep working)
 *   "kick-somename"       Kick
 *   "youtube-somehandle"  YouTube Live (the @handle without @, or a channel id starting with UC)
 * Twitch names can't contain "-", so the keys never clash. Everything after the live check is shared:
 * the video is HLS on all three (parts/, chat.txt, meta.json), so conversion, the player, the scan,
 * summaries and uploads work the same for every platform.
 */

const PLATFORMS = ['twitch' => 'Twitch', 'kick' => 'Kick', 'youtube' => 'YouTube'];
const PLATFORM_UA = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Safari/537.36';
/** Any streamer key / folder name (used to check input everywhere). */
const STREAMER_KEY_RE = '/^(?:[a-z0-9_]{1,40}|kick-[a-z0-9_-]{2,25}|youtube-(?:UC[A-Za-z0-9_-]{22}|[a-z0-9._-]{3,30}))$/';

/**
 * "kick-Name", "kick:Name" -> ['platform' => 'kick', 'name' => 'name', 'key' => 'kick-name', 'label' => 'Kick'], or null.
 */
function platform_parse(string $key): ?array
{
    $key = trim($key);
    $p = 'twitch';
    if (preg_match('/^(kick|youtube|yt|twitch)[:-](.*)$/i', $key, $m)) {
        $p = strtolower($m[1]) === 'yt' ? 'youtube' : strtolower($m[1]);
        $key = $m[2];
    }
    if ($p === 'youtube') {
        $name = ltrim($key, '@');
        if (preg_match('/^UC[A-Za-z0-9_-]{22}$/', $name)) {
            // a channel id: case matters
        } elseif (preg_match('/^[A-Za-z0-9._-]{3,30}$/', $name) && trim($name, '.') === $name) {
            $name = strtolower($name);
        } else {
            return null;
        }
        return ['platform' => 'youtube', 'name' => $name, 'key' => "youtube-$name", 'label' => 'YouTube'];
    }
    $name = strtolower($key);
    if ($p === 'kick') {
        if (!preg_match('/^[a-z0-9_-]{2,25}$/', $name)) return null;
        return ['platform' => 'kick', 'name' => $name, 'key' => "kick-$name", 'label' => 'Kick'];
    }
    if (!preg_match('/^[a-z0-9_]{3,25}$/', $name)) return null;
    return ['platform' => 'twitch', 'name' => $name, 'key' => $name, 'label' => 'Twitch'];
}

/** A link, "@name" or "kick:name" typed on the dashboard -> streamer key, or null. */
function platform_from_input(string $in): ?string
{
    $in = trim($in);
    if (preg_match('#^(?:https?://)?(?:www\.|m\.)?kick\.com/([A-Za-z0-9_-]+)#i', $in, $m)) $in = 'kick-' . $m[1];
    elseif (preg_match('#^(?:https?://)?(?:www\.|m\.)?youtube\.com/(?:@([A-Za-z0-9._-]+)|channel/(UC[A-Za-z0-9_-]{22}))#i', $in, $m)) $in = 'youtube-' . ($m[1] !== '' ? $m[1] : $m[2]);
    elseif (preg_match('#^(?:https?://)?(?:www\.|m\.)?twitch\.tv/([A-Za-z0-9_]+)#i', $in, $m)) $in = $m[1];
    elseif ($in !== '' && $in[0] === '@') $in = 'youtube-' . substr($in, 1);
    $p = platform_parse($in);
    return $p ? $p['key'] : null;
}

/** The platform of a streamer key or folder ("twitch" when unknown). */
function platform_of(string $key): string
{
    return platform_parse($key)['platform'] ?? 'twitch';
}

if (!function_exists('pick_variant')) {
    /** The dashboard's stand-in for record.php's pick_variant: the highest-bandwidth video variant. */
    function pick_variant(string $m3u8, string &$chosen = ''): ?string
    {
        $best = null; $bw = -1; $next = null;
        foreach (preg_split('/\r?\n/', $m3u8) as $l) {
            $l = trim($l);
            if (strpos($l, '#EXT-X-STREAM-INF:') === 0) { $next = preg_match('/BANDWIDTH=(\d+)/', $l, $m) ? (int)$m[1] : 0; continue; }
            if ($next !== null && $l !== '' && $l[0] !== '#') { if ($next > $bw) { $bw = $next; $best = $l; } $next = null; }
        }
        $chosen = 'best';
        return $best;
    }
}
if (!function_exists('exec_available')) {
    function exec_available(): bool
    {
        $off = array_map('trim', explode(',', (string)ini_get('disable_functions')));
        return function_exists('exec') && !in_array('exec', $off, true);
    }
}
if (!function_exists('http_request')) {
    /** Small stand-in for record.php's http_request (the dashboard has no record.php loaded). */
    function http_request(string $url, ?string $post, array $headers, int $timeout, int &$code = 0): ?string
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => $timeout, CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_HTTPHEADER => $headers, CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 3, CURLOPT_ENCODING => '',
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS, CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS]);
        if ($post !== null) { curl_setopt($ch, CURLOPT_POST, true); curl_setopt($ch, CURLOPT_POSTFIELDS, $post); }
        $body = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        return $body === false ? null : (string)$body;
    }
}
if (!function_exists('clean_text')) {
    function clean_text(string $s): string { return trim(preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $s) ?? ''); }
}

/** Kick / YouTube address; SR_TEST_BASE points them at a local test server (automated tests only). */
function platform_url(string $url): string
{
    $t = (string)getenv('SR_TEST_BASE');
    return $t !== '' ? preg_replace('#^https://(www\.)?(kick\.com|youtube\.com)#', rtrim($t, '/') . '/$2', $url) : $url;
}

/** Twitch address; SR_TEST_BASE points it at a local test server (automated tests only). */
function twitch_url(string $url): string
{
    $t = (string)getenv('SR_TEST_BASE');
    return $t !== '' ? preg_replace('#^https://(gql\.twitch\.tv|usher\.ttvnw\.net)#', rtrim($t, '/') . '/$1', $url) : $url;
}

// ------------------------------------------------------------------ Kick

/** Kick's channel information (unofficial, also used by kick.com itself). null on error; ['exists' => false] when unknown. */
function kick_channel(string $slug, int &$code = 0): ?array
{
    $body = http_request(platform_url('https://kick.com/api/v2/channels/' . rawurlencode($slug)), null,
        ['Accept: application/json', 'User-Agent: ' . PLATFORM_UA], 10, $code);
    if ($code === 404) return ['exists' => false];
    if ($body === null || $code !== 200) return null;
    $j = json_decode($body, true);
    return is_array($j) ? $j + ['exists' => true] : null;
}

/**
 * Where a bare name exists: ['twitch' => [...], 'kick' => [...], 'youtube' => [...]], each
 * ['found' => true|false|null (couldn't check), 'key' => streamer key, 'display' => name, 'live' => bool].
 */
function platform_lookup(string $name): array
{
    $name = trim($name, " \t@");
    $low = strtolower($name);
    $out = [];
    // Twitch: names are 4-25 letters, digits or _.
    if (preg_match('/^[a-z0-9_]{3,25}$/', $low)) {
        $code = 0;
        $q = json_encode(['query' => 'query($l: String!) { user(login: $l) { login displayName stream { id } } }', 'variables' => ['l' => $low]]);
        $j = json_decode((string)http_request(platform_url('https://gql.twitch.tv/gql'), $q, ['Client-ID: kimne78kx3ncx6brgo4mv6wki5h1ko', 'Content-Type: application/json'], 8, $code), true);
        $u = $j['data']['user'] ?? null;
        $out['twitch'] = ['found' => is_array($j['data'] ?? null) ? is_array($u) : null, 'key' => $low,
            'display' => (string)($u['displayName'] ?? $low), 'live' => !empty($u['stream'])];
    } else $out['twitch'] = ['found' => false, 'key' => '', 'display' => $name, 'live' => false];
    if (preg_match('/^[a-z0-9_-]{2,25}$/', $low)) {
        $code = 0;
        $k = kick_channel($low, $code);
        $out['kick'] = ['found' => $k === null ? null : !empty($k['exists']), 'key' => 'kick-' . $low,
            'display' => (string)($k['user']['username'] ?? $low), 'live' => !empty($k['livestream']['is_live'])];
    } else $out['kick'] = ['found' => false, 'key' => '', 'display' => $name, 'live' => false];
    if (preg_match('/^[a-z0-9._-]{3,30}$/', $low)) {
        $code = 0;
        $y = youtube_live($low, $code);
        $out['youtube'] = ['found' => $y === null ? null : !empty($y['exists']), 'key' => 'youtube-' . $low,
            'display' => (string)($y['display'] ?? $low), 'live' => !empty($y['live'])];
    } else $out['youtube'] = ['found' => false, 'key' => '', 'display' => $name, 'live' => false];
    foreach ($out as &$r) $r['display'] = mb_substr(clean_text($r['display']), 0, 60);
    return $out;
}

// ------------------------------------------------------------------ YouTube

/** The live video on a channel's /live page: ['exists', 'display', 'video_id', 'live', 'title', 'hls', 'started'] or null on error. */
function youtube_live(string $name, int &$code = 0): ?array
{
    $url = strpos($name, 'UC') === 0 && strlen($name) === 24
        ? "https://www.youtube.com/channel/$name/live" : 'https://www.youtube.com/@' . rawurlencode($name) . '/live';
    // The consent cookie skips the EU cookie page; English keeps the page's wording predictable.
    $html = http_request(platform_url($url), null, ['User-Agent: ' . PLATFORM_UA, 'Accept-Language: en-US,en;q=0.9',
        'Cookie: SOCS=CAI; CONSENT=YES+1'], 15, $code);
    if ($code === 404) return ['exists' => false];
    if ($html === null || $code !== 200) return null;
    $pr = null;
    $pr = json_object_after($html, 'ytInitialPlayerResponse');
    $display = preg_match('/<meta property="og:title" content="([^"]*)"/', $html, $t) ? html_entity_decode($t[1], ENT_QUOTES) : $name;
    $out = ['exists' => true, 'display' => $display, 'live' => false, 'blocked' => false];
    if (!$pr) {
        // "Sign in to confirm you're not a bot": YouTube refuses this server.
        $out['blocked'] = stripos($html, 'confirm you') !== false && stripos($html, 'not a bot') !== false;
        return $out;
    }
    $vd = $pr['videoDetails'] ?? [];
    $ps = $pr['playabilityStatus'] ?? [];
    // The page's title is the live video's title; the channel's own name is the video's author.
    $author = trim((string)($vd['author'] ?? $pr['microformat']['playerMicroformatRenderer']['ownerChannelName'] ?? ''));
    if ($author !== '') $out['display'] = $author;
    $out['viewers'] = youtube_viewers_from_html($html);
    $lb = $pr['microformat']['playerMicroformatRenderer']['liveBroadcastDetails'] ?? [];
    $out['video_id'] = (string)($vd['videoId'] ?? '');
    $out['title'] = (string)($vd['title'] ?? '');
    // Signed-out pages don't always say isLive (or leave out the video); "live now" in the page details counts too.
    $out['live'] = (!empty($vd['isLive']) || !empty($lb['isLiveNow'])) && empty($lb['endTimestamp'])
        && !in_array($ps['status'] ?? 'OK', ['LIVE_STREAM_OFFLINE', 'ERROR'], true);
    $out['hls'] = (string)($pr['streamingData']['hlsManifestUrl'] ?? '');
    $out['started'] = (string)($pr['microformat']['playerMicroformatRenderer']['liveBroadcastDetails']['startTimestamp'] ?? '');
    $out['blocked'] = ($ps['status'] ?? '') === 'LOGIN_REQUIRED';
    $out['reason'] = (string)($ps['reason'] ?? '');
    return $out;
}

/** "1,234 watching now" on a YouTube live page, as a number; null when the page doesn't say. */
function youtube_viewers_from_html(string $html): ?int
{
    if (preg_match('/"viewCount":\{"runs":\[\{"text":"([\d.,\s\x{00a0}\x{202f}]+)"\},\{"text":" ?watching/u', $html, $m)
        || preg_match('/"viewCount":\{"simpleText":"([\d.,\s\x{00a0}\x{202f}]+) watching/u', $html, $m)) {
        $n = preg_replace('/\D/', '', $m[1]);
        return $n === '' ? null : (int)$n;
    }
    if (strpos($html, 'watching now') !== false && preg_match('/"originalViewCount":"(\d+)"/', $html, $m)) return (int)$m[1];
    return null;
}

// ------------------------------------------------------------------ chat: Kick (Pusher WebSocket)

/** Kick's Pusher key, only used when Kick's realtime service offers Pusher: config KICK_PUSHER_KEY, or the last one Kick gave. */
function kick_pusher_key(): string
{
    return defined('KICK_PUSHER_KEY') ? (string)KICK_PUSHER_KEY : '34bf7a0ff419a2a775b9';
}

/**
 * Kick chat, the way kick.com's own page connects since October 2026: it asks web.kick.com which realtime
 * service to use (now Centrifugo, earlier Pusher), gets a guest token and subscribes to the chat room.
 */
function kick_chat_connect(int $chatroom): ?array
{
    if ($chatroom <= 0) { logmsg('Kick chat: no chat room id from Kick'); return null; }
    $id = vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex(random_bytes(16)), 4));
    $hdr = ['Content-Type: application/json', 'Accept: application/json', 'User-Agent: ' . PLATFORM_UA, 'Origin: https://kick.com', 'Referer: https://kick.com/'];
    $code = 0;
    $desc = kick_realtime_descriptor($id, $code);
    $provider = is_array($desc) ? (string)($desc['provider'] ?? '') : '';
    if ($provider === 'centrifugo') {
        $url = (string)($desc['credentials']['url'] ?? '');
        if (!preg_match('#^wss://([a-z0-9.-]+\.kick\.com)(/[^\s]*)$#', $url, $m)) { logmsg('Kick chat: unexpected realtime address from Kick'); return null; }
        $tb = http_request(platform_url('https://web.kick.com/api/v1/realtime/auth/connection'), json_encode(['client_id' => $id]), $hdr, 10, $code);
        $token = (string)(json_decode((string)$tb, true)['data']['token'] ?? '');
        if ($token === '') { logmsg('Kick chat: no guest token from Kick' . ($code ? " (HTTP $code)" : '')); return null; }
        $chat = ws_open($m[1], $m[2], 'https://kick.com');
        if (!$chat) return null;
        $chat['proto'] = 'centrifugo';
        $chat['room'] = $chatroom;
        ws_send($chat, json_encode(['connect' => ['token' => $token, 'name' => 'js'], 'id' => 1]));
        return $chat;
    }
    // Pusher (what Kick used until October 2026, and offers as a fallback).
    $key = $provider === 'pusher' ? (string)($desc['credentials']['app_key'] ?? $desc['credentials']['key'] ?? '') : '';
    $cluster = $provider === 'pusher' ? (string)($desc['credentials']['cluster'] ?? 'us2') : 'us2';
    if (!preg_match('/^[a-z0-9]{10,40}$/', $key)) $key = kick_pusher_key();
    if (!preg_match('/^[a-z0-9]{2,10}$/', $cluster)) $cluster = 'us2';
    if (!$provider) logmsg('Kick chat: Kick\'s realtime service did not answer' . ($code ? " (HTTP $code)" : '') . ' - trying Pusher');
    $chat = ws_open("ws-$cluster.pusher.com", '/app/' . $key . '?protocol=7&client=js&version=8.4.0&flash=false', 'https://kick.com');
    if (!$chat) return null;
    $chat['proto'] = 'pusher';
    $chat['room'] = $chatroom;
    return $chat;
}

/** Which realtime service Kick hands out (['provider', 'credentials']), or null. Kick has taken both forms of the question. */
function kick_realtime_descriptor(string $id, int &$code = 0): ?array
{
    $hdr = ['Content-Type: application/json', 'Accept: application/json', 'User-Agent: ' . PLATFORM_UA, 'Origin: https://kick.com', 'Referer: https://kick.com/'];
    foreach ([[['provider' => 'centrifugo'], ['provider' => 'pusher']], ['centrifugo', 'pusher']] as $accepted) {
        $body = http_request(platform_url('https://web.kick.com/api/v1/realtime/connection'),
            json_encode(['client' => ['id' => $id, 'type' => 'web'], 'capabilities' => ['accepted_providers' => $accepted]]), $hdr, 10, $code);
        $desc = json_decode((string)$body, true)['data']['connections'][0] ?? null;
        if (is_array($desc)) return $desc;
    }
    return null;
}

/** Centrifugo frames from Kick: replies, pings ({}) and chat publications, one JSON per line. */
function kick_centrifugo_frame(array &$chat, string $payload, array &$out): void
{
    foreach (preg_split('/\r?\n/', trim($payload)) as $line) {
        if ($line === '') continue;
        $f = json_decode($line, true);
        if (!is_array($f)) continue;
        if ($f === []) { ws_send($chat, '{}'); continue; }                    // ping -> pong
        if (isset($f['error'])) {
            logmsg('Kick chat refused: ' . clean_text((string)($f['error']['message'] ?? 'error')) . ' (code ' . (int)($f['error']['code'] ?? 0) . ')');
            continue;
        }
        if (($f['id'] ?? 0) === 1 && isset($f['connect'])) {
            ws_send($chat, json_encode(['subscribe' => ['channel' => 'chatrooms.' . $chat['room'] . '.v2'], 'id' => 2]));
            continue;
        }
        if (($f['id'] ?? 0) === 2) $chat['joined'] = true;                     // subscribed: messages come from now on
        $pub = $f['push']['pub']['data'] ?? $f['pub']['data'] ?? null;
        if (!is_array($pub)) continue;
        $ev = (string)($pub['event'] ?? $pub['name'] ?? '');
        $d = $pub['data'] ?? null;
        if (is_string($d)) $d = json_decode($d, true);
        if ($ev === '' && isset($pub['content'], $pub['sender'])) { $ev = 'ChatMessageEvent'; $d = $pub; }   // bare message
        if (!is_array($d) || $ev === '') continue;
        $msg = kick_chat_message($ev, $d);
        if ($msg) $out[] = $msg;
    }
}

/** One Pusher message from Kick: chat, subs, gifts, raids (hosts), bans. */
function kick_chat_frame(array &$chat, string $payload, array &$out): void
{
    $e = json_decode($payload, true);
    if (!is_array($e)) return;
    $ev = (string)($e['event'] ?? '');
    if ($ev === 'pusher:connection_established') {
        ws_send($chat, json_encode(['event' => 'pusher:subscribe', 'data' => ['auth' => '', 'channel' => 'chatrooms.' . $chat['room'] . '.v2']]));
        return;
    }
    if ($ev === 'pusher_internal:subscription_succeeded') { $chat['joined'] = true; return; }
    if ($ev === 'pusher:ping') { ws_send($chat, json_encode(['event' => 'pusher:pong', 'data' => (object)[]])); return; }
    if ($ev === 'pusher:error') {
        $err = is_string($e['data'] ?? null) ? json_decode($e['data'], true) : ($e['data'] ?? []);
        logmsg('Kick chat refused by Pusher: ' . clean_text((string)($err['message'] ?? 'error')) . ' (code ' . (int)($err['code'] ?? 0) . ')');
        $chat['dead'] = true;
        return;
    }
    $d = is_string($e['data'] ?? null) ? json_decode($e['data'], true) : ($e['data'] ?? null);   // Pusher sends data as a JSON string
    if (!is_array($d)) return;
    $msg = kick_chat_message($ev, $d);
    if ($msg) $out[] = $msg;
}

/** A Kick event as a chat line: ['id', 'ts', 'text', 'emotes'] or null. Kept separate for the tests. */
function kick_chat_message(string $ev, array $d): ?array
{
    $name = function ($n) { $n = (string)$n; return preg_match('/^[\p{L}\p{N}_]{1,40}$/u', $n) ? $n : (preg_replace('/[^A-Za-z0-9_]/', '', $n) ?: 'someone'); };
    $ts = strtotime((string)($d['created_at'] ?? '')) ?: time();
    $emotes = [];
    $text = null;
    switch (substr($ev, strrpos($ev, '\\') !== false ? strrpos($ev, '\\') + 1 : 0)) {
        case 'ChatMessageEvent':
            // Emotes arrive as [emote:37226:KEKW]: shown as their name, pictures from Kick's site.
            $content = preg_replace_callback('/\[emote:(\d+):([A-Za-z0-9_]{1,60})\]/', function ($m) use (&$emotes) {
                $emotes[$m[2]] = 'https://files.kick.com/emotes/' . $m[1] . '/fullsize';
                return $m[2];
            }, (string)($d['content'] ?? ''));
            $text = $name($d['sender']['username'] ?? '') . ': ' . $content;
            break;
        case 'SubscriptionEvent':
            $text = '** ' . $name($d['username'] ?? '') . ' subscribed' . (!empty($d['months']) ? ' (' . (int)$d['months'] . ' months)' : '');
            break;
        case 'GiftedSubscriptionsEvent':
            $n = count((array)($d['gifted_usernames'] ?? []));
            $text = '** ' . $name($d['gifter_username'] ?? '') . ' is gifting ' . $n . ' sub' . ($n === 1 ? '' : 's');
            break;
        case 'StreamHostEvent':
            $text = '** ' . $name($d['host_username'] ?? '') . ' is raiding with ' . (int)($d['number_viewers'] ?? 0) . ' viewers';
            break;
        case 'UserBannedEvent':
            $who = $name($d['user']['username'] ?? '');
            $text = !empty($d['permanent']) ? "** $who was banned" : "** $who was timed out" . (!empty($d['duration']) ? ' for ' . ((int)$d['duration'] * 60) . 's' : '');
            break;
        case 'ChatroomClearEvent':
            $text = '** Chat was cleared by a moderator';
            break;
        default:
            return null;
    }
    $id = (string)($d['id'] ?? md5($ev . json_encode($d)));
    return ['id' => $id, 'ts' => $ts, 'text' => clean_text($text), 'emotes' => $emotes];
}

// ------------------------------------------------------------------ chat: YouTube (polled, like youtube.com's own chat)

function youtube_chat_connect(string $videoId): ?array
{
    if (!preg_match('/^[A-Za-z0-9_-]{6,20}$/', $videoId)) return null;
    $code = 0;
    $html = http_request(platform_url('https://www.youtube.com/live_chat?is_popout=1&v=' . $videoId), null,
        ['User-Agent: ' . PLATFORM_UA, 'Accept-Language: en-US,en;q=0.9', 'Cookie: SOCS=CAI; CONSENT=YES+1'], 15, $code);
    if ($html === null || $code !== 200) { logmsg("YouTube chat: page not available (HTTP $code)"); return null; }
    $key = preg_match('/"INNERTUBE_API_KEY"\s*:\s*"([A-Za-z0-9_-]+)"/', $html, $m) ? $m[1] : '';
    $ver = preg_match('/"INNERTUBE_CONTEXT_CLIENT_VERSION"\s*:\s*"([0-9.]+)"/', $html, $m) ? $m[1] : '2.20261101.00.00';
    $cont = youtube_chat_continuation($html);
    if ($key === '' || $cont === '') { logmsg('YouTube chat: could not read the chat page (chat off, or YouTube refuses this server)'); return null; }
    if (empty($GLOBALS['ytChatLogged'])) { $GLOBALS['ytChatLogged'] = 1; logmsg('YouTube chat connected' . (strpos($html, '"Live chat"') !== false ? ' (Live chat: all messages)' : '')); }
    return ['proto' => 'ytpoll', 'key' => $key, 'ver' => $ver, 'cont' => $cont, 'next' => microtime(true), 'fails' => 0];
}

/**
 * Where reading the chat starts. The chat page opens in "Top chat", which leaves out part of the messages;
 * its menu also offers "Live chat" (all messages), which is what a recording should have.
 */
function youtube_chat_continuation(string $html): string
{
    if (preg_match('/"title"\s*:\s*"Live chat"[^{}]{0,200}?"continuation"\s*:\s*\{\s*"reloadContinuationData"\s*:\s*\{\s*"continuation"\s*:\s*"([A-Za-z0-9_%-]{20,})"/', $html, $m)) return $m[1];
    return preg_match('/"continuation"\s*:\s*"([A-Za-z0-9_%-]{20,})"/', $html, $m) ? $m[1] : '';
}

/** Waits up to $timeout seconds; when YouTube's next poll is due, asks it for new chat. */
function youtube_chat_collect(?array &$chat, array &$out, float $timeout): void
{
    $wait = $chat['next'] - microtime(true);
    if ($wait > 0) { usleep((int)(min($wait, $timeout) * 1e6)); if ($wait > $timeout) return; }
    $code = 0;
    $body = http_request(platform_url('https://www.youtube.com/youtubei/v1/live_chat/get_live_chat?prettyPrint=false&key=' . rawurlencode($chat['key'])),
        json_encode(['context' => ['client' => ['clientName' => 'WEB', 'clientVersion' => $chat['ver'], 'hl' => 'en']], 'continuation' => $chat['cont']]),
        ['Content-Type: application/json', 'User-Agent: ' . PLATFORM_UA, 'Origin: https://www.youtube.com'], 10, $code);
    $j = $body !== null && $code === 200 ? json_decode($body, true) : null;
    $lc = $j['continuationContents']['liveChatContinuation'] ?? null;
    if (!is_array($lc)) {
        if (++$chat['fails'] >= 5) { logmsg("YouTube chat stopped answering (HTTP $code) - will retry"); $chat = null; return; }
        $chat['next'] = microtime(true) + 5;
        return;
    }
    $chat['fails'] = 0;
    foreach ((array)($lc['actions'] ?? []) as $a) {
        $m = youtube_chat_message((array)($a['addChatItemAction']['item'] ?? []));
        if ($m) $out[] = $m;
    }
    $next = $lc['continuations'][0] ?? [];
    $c = $next['invalidationContinuationData'] ?? $next['timedContinuationData'] ?? $next['reloadContinuationData'] ?? null;
    if (!empty($c['continuation'])) $chat['cont'] = (string)$c['continuation'];
    $chat['next'] = microtime(true) + max(1.5, min(10, ((int)($c['timeoutMs'] ?? 3000)) / 1000));
}

/** One YouTube chat item: messages, Super Chats, new and gifted memberships. Kept separate for the tests. */
function youtube_chat_message(array $item): ?array
{
    $runs = function ($r, array &$emotes) {
        $t = '';
        foreach ((array)($r['runs'] ?? []) as $x) {
            if (isset($x['text'])) { $t .= $x['text']; continue; }
            $e = $x['emoji'] ?? null;
            if (!is_array($e)) continue;
            if (!empty($e['isCustomEmoji'])) {
                $n = trim((string)($e['shortcuts'][0] ?? ''), ':');
                $u = (string)($e['image']['thumbnails'][0]['url'] ?? '');
                if (strpos($u, '//') === 0) $u = "https:$u";
                if ($n !== '' && preg_match('/^[A-Za-z0-9_-]{1,60}$/', $n)) { $t .= $n; if (function_exists('emote_url_ok') && emote_url_ok($u)) $emotes[$n] = $u; }
            } else {
                $t .= (string)($e['emojiId'] ?? '');
            }
        }
        return $t !== '' ? $t : (string)($r['simpleText'] ?? '');
    };
    $name = function ($r) { $n = ltrim((string)($r['simpleText'] ?? ''), '@'); $n = preg_replace('/[^\p{L}\p{N}_.-]+/u', '_', $n); return mb_substr($n !== '' ? $n : 'someone', 0, 40); };
    $emotes = [];
    $r = $item['liveChatTextMessageRenderer'] ?? null;
    if (is_array($r)) $text = $name($r['authorName'] ?? []) . ': ' . $runs($r['message'] ?? [], $emotes);
    elseif (is_array($r = $item['liveChatPaidMessageRenderer'] ?? null)) {
        $msg = $runs($r['message'] ?? [], $emotes);
        $text = '** ' . $name($r['authorName'] ?? []) . ' sent a Super Chat (' . ($r['purchaseAmountText']['simpleText'] ?? '?') . ')' . ($msg !== '' ? ": $msg" : '');
    } elseif (is_array($r = $item['liveChatMembershipItemRenderer'] ?? null)) {
        $text = '** ' . $name($r['authorName'] ?? []) . ' became a member' . (($h = $runs($r['headerSubtext'] ?? [], $emotes)) !== '' ? " ($h)" : '');
    } elseif (is_array($r = $item['liveChatSponsorshipsGiftPurchaseAnnouncementRenderer'] ?? null)) {
        $h = $r['header']['liveChatSponsorshipsHeaderRenderer'] ?? [];
        $n = preg_match('/(\d+)/', $runs($h['primaryText'] ?? [], $emotes), $m) ? (int)$m[1] : 1;
        $text = '** ' . $name($h['authorName'] ?? []) . " is gifting $n membership" . ($n === 1 ? '' : 's');
    } else {
        return null;
    }
    $ts = isset($r['timestampUsec']) ? ((int)$r['timestampUsec']) / 1e6 : time();
    return ['id' => (string)($r['id'] ?? md5(json_encode($item))), 'ts' => $ts, 'text' => clean_text($text), 'emotes' => $emotes];
}

// ------------------------------------------------------------------ the recorder's view (same shape as Twitch)

/**
 * Live check for Kick and YouTube, in the shape record.php uses for Twitch:
 * false on error, ['exists' => false], or ['exists' => true, 'display' => ..., 'stream' => null|[id, title, createdAt, game => [name]]].
 * The video address found on the way is kept in $GLOBALS['platformHls'] for platform_playlist().
 */
function platform_stream_info(array $P)
{
    $code = 0;
    if ($P['platform'] === 'kick') {
        $k = kick_channel($P['name'], $code);
        if ($k === null) { $GLOBALS['platformError'] = "Kick HTTP $code"; return false; }
        if (empty($k['exists'])) return ['exists' => false];
        $display = clean_text((string)($k['user']['username'] ?? $k['slug'] ?? $P['name']));
        $ls = $k['livestream'] ?? null;
        $GLOBALS['platformChat'] = (int)($k['chatroom']['id'] ?? 0);
        $stream = null;
        if (is_array($ls) && !empty($ls['is_live']) && !empty($k['playback_url'])) {
            $GLOBALS['platformHls'] = (string)$k['playback_url'];
            $stream = ['id' => preg_replace('/\D/', '', (string)($ls['id'] ?? '')) ?: '0',
                'title' => clean_text((string)($ls['session_title'] ?? '')),
                // Kick gives "2026-11-27 09:00:00" in UTC, without saying so.
                'createdAt' => (function ($t) { return preg_match('/^\d{4}-\d\d-\d\d \d\d:\d\d:\d\d$/', $t) ? "$t UTC" : $t; })((string)($ls['created_at'] ?? $ls['start_time'] ?? date('c'))),
                'game' => ['name' => clean_text((string)($ls['categories'][0]['name'] ?? ''))],
                'viewers' => isset($ls['viewer_count']) ? (int)$ls['viewer_count'] : null];
        }
        return ['exists' => true, 'display' => preg_match('/^[\p{L}\p{N}_ -]{1,40}$/u', $display) ? $display : $P['name'], 'stream' => $stream];
    }
    if ($P['platform'] === 'youtube') {
        $y = youtube_live($P['name'], $code);
        if ($y === null) { $GLOBALS['platformError'] = "YouTube HTTP $code"; return false; }
        if (empty($y['exists'])) return ['exists' => false];
        if (!empty($y['blocked']) && empty($y['live'])) { $GLOBALS['platformError'] = 'YouTube asks this server to sign in (bot check)'; return false; }
        $display = clean_text((string)$y['display']);
        $stream = null;
        if (!empty($y['live']) && $y['video_id'] !== '') {
            $GLOBALS['platformHls'] = $y['hls'];
            $GLOBALS['platformVideo'] = (string)$y['video_id'];
            $stream = ['id' => preg_replace('/[^A-Za-z0-9_-]/', '', $y['video_id']) ?: '0', 'title' => clean_text($y['title']),
                'createdAt' => $y['started'] ?: date('c'), 'game' => ['name' => ''], 'viewers' => $y['viewers'] ?? null];
        }
        return ['exists' => true, 'display' => mb_substr($display, 0, 40) ?: $P['name'], 'stream' => $stream];
    }
    return false;
}

/** Media playlist of a live Kick / YouTube stream (best quality or QUALITY), or null. */
function platform_playlist(array $P, string &$chosen = '', bool $fresh = false): ?string
{
    $master = $GLOBALS['platformHls'] ?? '';
    if ($fresh || ($master === '' && empty($GLOBALS['platformVideo']))) {
        $i = platform_stream_info($P);
        if (!$i || empty($i['stream'])) return null;
        $master = $GLOBALS['platformHls'] ?? '';
    }
    if ($P['platform'] === 'youtube') {
        // The page's own playlist gives the playlist but (more and more) not the video. yt-dlp, when it's
        // there, solves YouTube's player challenge and hands out addresses that do work.
        $y = youtube_ytdlp_hls((string)($GLOBALS['platformVideo'] ?? ''), $fresh);
        $skip = (int)($GLOBALS['hlsSourceSkip'] ?? 0);
        $list = array_values(array_filter([$y, $master]));
        if (count($list) > 1 && $skip % 2 === 1) $list = array_reverse($list);
        $master = $list[0] ?? '';
        if ($master !== $y) $GLOBALS['hlsAudio'] = null;   // the page's playlist: pick_variant finds its sound track, if separate
        if ($y === null && empty($GLOBALS['ytdlpHint'])) {
            $GLOBALS['ytdlpHint'] = 1;
            if (function_exists('logmsg') && !empty($GLOBALS['logFile'])) logmsg($master !== ''
                ? 'YouTube video: using the page\'s playlist (' . ($GLOBALS['ytdlpProblem'] ?? 'no yt-dlp') . ')'
                : 'YouTube video: the page has no playlist for this server, and ' . ($GLOBALS['ytdlpProblem'] ?? 'no yt-dlp') . ' - recording chat only');
        }
    }
    if ($master === '') return null;
    $code = 0;
    $m = http_request($master, null, ['User-Agent: ' . PLATFORM_UA], 10, $code);
    if ($m === null || $code !== 200) return null;
    if (strpos($m, '#EXT-X-STREAM-INF') === false) { $chosen = ($master === ($y ?? null) && !empty($GLOBALS['ytdlpQuality'])) ? $GLOBALS['ytdlpQuality'] : 'source'; return $master; } // already a media playlist
    $url = pick_variant($m, $chosen);
    if ($url !== null && !preg_match('#^https?://#', $url)) $url = substr($master, 0, (int)strrpos(strtok($master, '?'), '/') + 1) . $url;
    if (!empty($GLOBALS['hlsAudio']) && !preg_match('#^https?://#', $GLOBALS['hlsAudio'])) $GLOBALS['hlsAudio'] = hls_abs_url($GLOBALS['hlsAudio'], $master);
    return $url;
}

/** A playlist entry as a full address (relative to the playlist it came from). */
function hls_abs_url(string $u, string $base): string
{
    if (preg_match('#^https?://#', $u)) return $u;
    $b = strtok($base, '?');
    if ($u !== '' && $u[0] === '/') return preg_replace('#^(https?://[^/]+).*$#', '$1', $b) . $u;
    return substr($b, 0, (int)strrpos($b, '/') + 1) . $u;
}

/** yt-dlp (and deno, which it needs for YouTube's player challenge): config YTDLP_PATH, bin/ next to record.php, or the system's. */
function find_ytdlp(): ?string
{
    static $found = false;
    if ($found !== false) return $found;
    $found = null;
    if (defined('YTDLP') && !YTDLP) { $GLOBALS['ytdlpProblem'] = 'yt-dlp is switched off (YTDLP = false in config.php)'; return null; }
    if (!function_exists('exec_available') || !exec_available()) { $GLOBALS['ytdlpProblem'] = 'PHP exec() is not available'; return null; }
    $base = __DIR__;
    foreach (array_filter([defined('YTDLP_PATH') ? (string)YTDLP_PATH : '', "$base/bin/yt-dlp", '/usr/local/bin/yt-dlp', '/usr/bin/yt-dlp']) as $c) {
        if (@is_file($c) && @is_executable($c)) { $found = $c; break; }
    }
    if (!$found) $GLOBALS['ytdlpProblem'] = 'no yt-dlp at bin/yt-dlp - see docs/platforms.md';
    return $found;
}

/**
 * Which kind of yt-dlp file it is: 'python' (the "yt-dlp" release file, a Python zip app), 'onefile' (yt-dlp_linux:
 * a program that unpacks itself every time it starts) or 'program' (any other program, e.g. one installed by the system).
 */
function ytdlp_kind(): ?string
{
    $f = find_ytdlp();
    return $f === null ? null : ytdlp_kind_of($f);
}

function ytdlp_kind_of(string $f): string
{
    $head = (string)@file_get_contents($f, false, null, 0, 4096);
    if (strncmp($head, '#!', 2) === 0 && strpos((string)@file_get_contents($f, false, null, 0, 65536), "PK\x03\x04") !== false) return 'python';
    if (strncmp($head, "\x7FELF", 4) === 0) {
        // PyInstaller one-file programs carry their packed Python at the end ("MEI" cookie).
        $size = (int)@filesize($f);
        $tail = (string)@file_get_contents($f, false, null, max(0, $size - 4096));
        if (strpos($tail, "MEI\x0C\x0B\x0A\x0B\x0E") !== false) return 'onefile';
    }
    return 'program';
}

/** A Python 3.11+ to run the "yt-dlp" zip app with (YTDLP_PYTHON, then the usual places), or null. */
function ytdlp_python(): ?string
{
    static $py = false;
    if ($py !== false) return $py;
    $py = null;
    $list = defined('YTDLP_PYTHON') && YTDLP_PYTHON !== '' ? [(string)YTDLP_PYTHON] : [];
    foreach (array_merge(glob('/opt/alt/python3*/bin/python3*') ?: [], ['/usr/local/bin/python3', '/usr/bin/python3.13', '/usr/bin/python3.12', '/usr/bin/python3.11', '/usr/bin/python3.10', '/usr/bin/python3']) as $c) {
        if (preg_match('#/python3(\.\d+)?$#', $c)) $list[] = $c;
    }
    // The one set in config.php if it works, else the newest (yt-dlp drops old Python versions as they reach their end of life).
    $seen = [];
    $best = -1;
    foreach ($list as $i => $c) {
        $c = realpath($c) ?: $c;
        if (isset($seen[$c]) || !@is_file($c) || !@is_executable($c)) continue;
        $seen[$c] = 1;
        $out = [];
        @exec(escapeshellarg($c) . ' -c ' . escapeshellarg('import sys, ssl; print("%d.%d" % sys.version_info[:2])') . ' 2>/dev/null', $out);
        if (!preg_match('/^3\.(\d+)$/', trim($out[0] ?? ''), $m) || (int)$m[1] < 11) continue;
        if ($i === 0 && defined('YTDLP_PYTHON') && YTDLP_PYTHON !== '') { $py = $c; return $py; }
        if ((int)$m[1] > $best) { $best = (int)$m[1]; $py = $c; }
    }
    if ($py !== null) return $py;
    $GLOBALS['ytdlpProblem'] = 'the "yt-dlp" file needs Python 3.11 or newer, and none was found (set YTDLP_PYTHON in config.php)';
    return null;
}

/** A working HLS address for a live YouTube video from yt-dlp, cached for 2 hours per video; null without yt-dlp or on failure. */
function youtube_ytdlp_hls(string $videoId, bool $fresh = false): ?string
{
    if (!preg_match('/^[A-Za-z0-9_-]{11}$/', $videoId)) return null;
    $yt = find_ytdlp();
    if (!$yt) return null;
    $cache = (defined('RECORDINGS_DIR') ? RECORDINGS_DIR : sys_get_temp_dir()) . '/.ytdlp_hls.json';
    $c = json_decode((string)@file_get_contents($cache), true) ?: [];
    if (!$fresh && ($c[$videoId]['at'] ?? 0) > time() - 7200 && !empty($c[$videoId]['url']) && ($c[$videoId]['v'] ?? 0) >= 4) {   // v4: sound and quality
        $GLOBALS['hlsAudio'] = $c[$videoId]['audio'] ?? null;
        $GLOBALS['ytdlpQuality'] = $c[$videoId]['q'] ?? '';
        return $c[$videoId]['url'];
    }
    if (!empty($c[$videoId]['failed']) && $c[$videoId]['failed'] > time() - 300) {   // don't retry every few seconds
        $GLOBALS['ytdlpProblem'] = 'yt-dlp failed a moment ago (' . ($c[$videoId]['why'] ?? '?') . ') - trying again in a few minutes';
        return null;
    }
    $bin = dirname($yt);
    $kind = ytdlp_kind();
    $run = escapeshellarg($yt);
    if ($kind === 'python') {
        // The "yt-dlp" release file: a Python zip app, run by the server's Python (nothing is unpacked).
        $py = ytdlp_python();
        if ($py === null) { if (function_exists('logmsg') && !empty($GLOBALS['logFile']) && empty($GLOBALS['ytdlpPyLogged'])) { $GLOBALS['ytdlpPyLogged'] = 1; logmsg('yt-dlp: ' . $GLOBALS['ytdlpProblem']); } return null; }
        $run = escapeshellarg($py) . ' ' . escapeshellarg($yt);
    } elseif ($kind === 'onefile' && empty($GLOBALS['ytdlpOnefileLogged']) && function_exists('logmsg') && !empty($GLOBALS['logFile'])) {
        $GLOBALS['ytdlpOnefileLogged'] = 1;
        logmsg('yt-dlp: this is the yt-dlp_linux file, which unpacks itself every time it runs - shared hosts\' security scanners can report that as a suspicious process. Use the file called "yt-dlp" instead (docs/platforms.md).');
    }
    // Its own folder for temporary files and its home (yt-dlp_linux unpacks itself there: hosts often forbid running
    // programs from /tmp). Python's yt-dlp only uses it for small temporary files.
    $tmp = "$bin/.tmp";
    if (!is_dir($tmp)) @mkdir($tmp, 0700, true);
    $cmd = 'PATH=' . escapeshellarg("$bin:/usr/local/bin:/usr/bin:/bin") . ' HOME=' . escapeshellarg($tmp)
        . ' TMPDIR=' . escapeshellarg($tmp) . ' XDG_CACHE_HOME=' . escapeshellarg($tmp)
        . (@is_executable('/usr/bin/timeout') ? ' /usr/bin/timeout 90 ' : (@is_executable('/bin/timeout') ? ' /bin/timeout 90 ' : ' ')) . $run
        . ' --no-config --no-cache-dir --no-playlist --ignore-no-formats-error --dump-single-json'
        . ' ' . escapeshellarg("https://www.youtube.com/watch?v=$videoId") . ' 2> ' . escapeshellarg("$tmp/stderr.txt");
    $out = [];
    $rc = 1;
    @exec($cmd, $out, $rc);
    $err = array_values(array_filter(array_map('trim', (array)@file($tmp . '/stderr.txt')), function ($l) { return preg_match('/^(ERROR|WARNING)/', $l); }));
    // Every format of the live stream; we take an HLS playlist ourselves (no format choice that can fail).
    $j = json_decode(implode("\n", $out), true);
    $url = '';
    $bestH = -1;
    $q = '';
    $audio = '';
    $bestA = -1.0;
    $wantQ = function_exists('quality_wanted') ? quality_wanted((string)($GLOBALS['channel'] ?? '')) : (defined('QUALITY') ? (string)QUALITY : 'best');
    $cap = preg_match('/^(\d{3,4})(p|$)/', $wantQ, $qm) ? (int)$qm[1] : 0;   // e.g. 480p30: at most 480 lines
    foreach ((array)($j['formats'] ?? []) as $f) {
        if (strpos((string)($f['protocol'] ?? ''), 'm3u8') === false || !preg_match('#^https://#', (string)($f['url'] ?? ''))) continue;
        $h = (int)($f['height'] ?? 0);
        if ($cap && $h > $cap) $h = -2 - $h / 10000;    // above the wanted quality: only if nothing else (the smallest then)
        if (($f['vcodec'] ?? '') === 'none') {   // sound only: last choice as the video, but kept as the sound track
            // Plain AAC (mp4a.40.2) first: it travels inside the recording's pieces without trouble and sounds better than
            // YouTube's low-rate HE-AAC (mp4a.40.5/29). Then the highest bitrate (often not given for live streams).
            $ac = (string)($f['acodec'] ?? '');
            $abr = (preg_match('/^mp4a\.40\.2$/', $ac) ? 1e6 : (preg_match('/^mp4a\.40\.(5|29)$/', $ac) ? 0 : 5e5))
                + (float)($f['abr'] ?? $f['tbr'] ?? 0) + (preg_match('#/itag/234/#', (string)$f['url']) ? 1 : 0);
            if ($abr > $bestA) { $bestA = $abr; $audio = (string)$f['url']; }
            $h = -1000000;
        }
        elseif (($f['acodec'] ?? '') === 'none') $h -= 100000;   // picture without sound: only when there is nothing with sound
        if ($h > $bestH || $url === '') { $bestH = $h; $url = (string)$f['url']; $q = ($f['height'] ?? 0) ? $f['height'] . 'p' . (($f['fps'] ?? 0) > 30 ? (int)$f['fps'] : '') : ''; }
    }
    // Picture and sound only as separate streams: the recorder records both and joins them piece by piece.
    $separate = $url !== '' && $bestH < -50000 && $bestH > -150000 && $audio !== '';
    $GLOBALS['hlsAudio'] = $separate ? $audio : null;
    foreach (array_keys($c) as $k) if (($c[$k]['at'] ?? $c[$k]['failed'] ?? 0) < time() - 86400) unset($c[$k]);
    if ($url === '') {
        // Say why: yt-dlp's own errors and warnings (no JavaScript runtime, bot check, ...), the most telling first.
        usort($err, function ($a, $b) { return (int)(strpos($b, 'ERROR') === 0) - (int)(strpos($a, 'ERROR') === 0); });
        // No ERROR line (e.g. Python itself failed): the last lines it wrote say why.
        $tail = array_slice(array_values(array_filter(array_map('trim', (array)@file($tmp . '/stderr.txt')))), -2);
        $why = $err ? implode(' / ', array_slice(array_unique($err), 0, 3)) : ($j ? 'no live video formats' : 'no answer (exit ' . $rc . ')' . ($tail ? ': ' . implode(' / ', $tail) : ''));
        $GLOBALS['ytdlpProblem'] = 'yt-dlp failed: ' . clean_text(mb_substr($why, 0, 400));
        if (function_exists('logmsg') && !empty($GLOBALS['logFile'])) logmsg($GLOBALS['ytdlpProblem']);
        $c[$videoId] = ['failed' => time(), 'why' => mb_substr($GLOBALS['ytdlpProblem'], 15, 300)];
        @file_put_contents($cache, json_encode($c));
        return null;
    }
    $GLOBALS['ytdlpQuality'] = $q;
    // Which qualities YouTube offered (as HLS, the kind the recorder can record): shows why a stream is recorded at what it is.
    $offered = [];
    foreach ((array)($j['formats'] ?? []) as $f) {
        if (strpos((string)($f['protocol'] ?? ''), 'm3u8') !== false && ($f['vcodec'] ?? '') !== 'none' && ($f['height'] ?? 0)) $offered[(int)$f['height'] * 1000 + (int)($f['fps'] ?? 0)] = $f['height'] . 'p' . (($f['fps'] ?? 0) > 30 ? (int)$f['fps'] : '');
    }
    ksort($offered);
    if ($offered && function_exists('logmsg') && !empty($GLOBALS['logFile'])) logmsg('YouTube offers ' . implode(', ', array_unique($offered)) . ' - recording ' . ($GLOBALS['ytdlpQuality'] ?: '?'));
    $c[$videoId] = ['at' => time(), 'url' => $url, 'audio' => $GLOBALS['hlsAudio'], 'q' => $GLOBALS['ytdlpQuality'], 'v' => 4];
    @file_put_contents($cache, json_encode($c));
    return $url;
}

/** The JSON object that follows "$marker = " in a page (braces counted, strings skipped), or null. */
function json_object_after(string $html, string $marker): ?array
{
    if (!preg_match('/' . preg_quote($marker, '/') . '"?\]?\s*=\s*\{/', $html, $m, PREG_OFFSET_CAPTURE)) return null;
    $start = $m[0][1] + strlen($m[0][0]) - 1;
    $depth = 0;
    $inStr = false;
    for ($i = $start, $n = strlen($html); $i < $n; $i++) {
        $c = $html[$i];
        if ($inStr) { if ($c === '\\') $i++; elseif ($c === '"') $inStr = false; continue; }
        if ($c === '"') $inStr = true;
        elseif ($c === '{') $depth++;
        elseif ($c === '}' && --$depth === 0) {
            $j = json_decode(substr($html, $start, $i - $start + 1), true);
            return is_array($j) ? $j : null;
        }
    }
    return null;
}

// ------------------------------------------------------------------ access test (dashboard button)

/**
 * Can this server reach Kick and YouTube Live? Returns one row per platform:
 * ['ok' => bool|null, 'detail' => text]. null = couldn't tell (for example no live test channel).
 */
function platform_access_test(): array
{
    $rows = [];
    $code = 0;
    $k = kick_channel('kick', $code);
    if ($k && !empty($k['exists']) && isset($k['chatroom'])) {
        $rows['kick'] = ['ok' => true, 'detail' => 'Kick answers this server (channel information and chat room).'];
    } elseif ($code === 403 || $code === 429 || $code === 503) {
        $rows['kick'] = ['ok' => false, 'refused' => true, 'detail' => "Kick refuses this server (HTTP $code, probably Cloudflare's bot protection). Recording Kick from your own computer (start-local.sh) usually works."];
    } else {
        $rows['kick'] = ['ok' => false, 'detail' => 'Kick did not answer as expected (' . ($code ? "HTTP $code" : 'no connection') . ').'];
    }
    // Kick chat: which realtime service Kick hands out (Centrifugo since October 2026).
    if (!empty($rows['kick']['ok'])) {
        $code = 0;
        $desc = kick_realtime_descriptor(vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex(random_bytes(16)), 4)), $code);
        $prov = (string)($desc['provider'] ?? '');
        $rows['kick']['detail'] .= $prov !== '' ? " Chat: Kick's realtime service answers ($prov)." : ' Chat: Kick\'s realtime service did not answer (' . ($code ? "HTTP $code" : 'no connection') . '), so chat may stay empty.';
        if ($prov === '') $rows['kick']['ok'] = null;
    }
    // Channels that are live around the clock, to test the whole way to the video (the first one that is live counts).
    $y = null;
    $seen = [];
    foreach (['LofiGirl', 'SkyNews', 'aljazeeraenglish', 'NASA', 'France24_en'] as $ch) {
        $code = 0;
        $y = youtube_live($ch, $code);
        if ($y === null) { $seen[] = "$ch: " . ($code ? "HTTP $code" : 'no answer'); continue; }
        if (!empty($y['blocked']) || !empty($y['live'])) break;
        $seen[] = "$ch: " . (empty($y['exists']) ? 'not found' : (($y['video_id'] ?? '') === '' ? 'no live video on its page' : 'not live' . (!empty($y['reason']) ? ' (' . $y['reason'] . ')' : '')));
        $y = null;
    }
    if ($y === null) {
        $rows['youtube'] = ['ok' => null, 'detail' => 'YouTube answers, but none of the test channels showed a live video (' . implode('; ', $seen) . '), so the video itself could not be tested. Try again later.'];
    } elseif (!empty($y['blocked'])) {
        $rows['youtube'] = ['ok' => false, 'refused' => true, 'detail' => 'YouTube asks this server to sign in ("confirm you\'re not a bot"): it treats data-centre servers that way. Recording YouTube Live from here won\'t work; the PC summary tool can still use the finished video.'];
    } else {
        // The whole way: playlist, then one real piece of video (YouTube often refuses only the video).
        $via = 'the page';
        $master = youtube_ytdlp_hls((string)$y['video_id']);
        if ($master !== null) $via = 'yt-dlp'; else $master = (string)$y['hls'];
        $c2 = 0;
        $seg = null;
        $media = $master !== '' ? http_request($master, null, ['User-Agent: ' . PLATFORM_UA], 15, $c2) : null;
        if ($media !== null && $c2 === 200 && strpos($media, '#EXT-X-STREAM-INF') !== false) {
            $chosen = '';
            $u = pick_variant($media, $chosen);
            if ($u !== null) { $u = hls_abs_url($u, $master); $media = http_request($u, null, ['User-Agent: ' . PLATFORM_UA], 15, $c2); $master = $u; }
        }
        if ($media !== null && $c2 === 200) {
            foreach (preg_split('/\r?\n/', $media) as $l) { $l = trim($l); if ($l !== '' && $l[0] !== '#') $seg = hls_abs_url($l, $master); }
        }
        $c3 = 0;
        $data = $seg ? http_request($seg, null, ['User-Agent: ' . PLATFORM_UA], 20, $c3) : null;
        $tool = find_ytdlp() ? (!empty($GLOBALS['ytdlpProblem']) ? ' ' . $GLOBALS['ytdlpProblem'] . '.' : '') : ' Putting yt-dlp (and deno) in bin/ next to record.php usually solves this - see docs/platforms.md.';
        if ($master === '') $rows['youtube'] = ['ok' => false, 'detail' => 'YouTube shows the live page (' . $y['display'] . '), but gives this server no video playlist.' . $tool];
        elseif ($data !== null && $c3 === 200 && strlen($data) > 1000) $rows['youtube'] = ['ok' => true, 'detail' => 'YouTube answers this server, down to the live video itself (tested on ' . $y['display'] . ', video via ' . $via . ').'];
        else $rows['youtube'] = ['ok' => false, 'detail' => 'YouTube gives the playlist (' . $y['display'] . ', via ' . $via . ') but refuses the video itself (HTTP ' . ($c3 ?: $c2) . '). Chat still records.' . $tool];
    }
    // Viewer counts: Twitch's own player API, asked for the biggest live stream right now.
    $code = 0;
    $body = http_request('https://gql.twitch.tv/gql', json_encode(['query' => '{ streams(first: 1) { edges { node { viewersCount broadcaster { login } } } } }']),
        ['Client-ID: kimne78kx3ncx6brgo4mv6wki5h1ko', 'Content-Type: application/json'], 10, $code);
    $n = json_decode((string)$body, true)['data']['streams']['edges'][0]['node'] ?? null;
    $rows['viewers'] = is_array($n) && isset($n['viewersCount'])
        ? ['ok' => true, 'detail' => 'Twitch gives viewer counts (biggest stream now: ' . number_format((int)$n['viewersCount']) . ' viewers).']
        : ['ok' => false, 'detail' => 'Twitch did not give a viewer count (' . ($code ? "HTTP $code" : 'no connection') . ').'];
    // Emote pictures: the three emote services' lists of global emotes.
    if (function_exists('emote_fetch')) {
        $got = [];
        foreach (['BetterTTV' => 'https://api.betterttv.net/3/cached/emotes/global', 'FrankerFaceZ' => 'https://api.frankerfacez.com/v1/set/global',
            '7TV' => 'https://7tv.io/v3/emote-sets/global'] as $name => $url) {
            $got[$name] = emote_fetch($url) !== null;
        }
        $ok = array_keys(array_filter($got));
        $bad = array_keys(array_diff_key($got, array_flip($ok)));
        $rows['emotes'] = ['ok' => $bad ? ($ok ? null : false) : true,
            'detail' => trim(($ok ? 'Emote lists from ' . implode(', ', $ok) . ' work.' : '') . ($bad ? ' No answer from ' . implode(', ', $bad) . '.' : ''))];
    }
    return $rows;
}
