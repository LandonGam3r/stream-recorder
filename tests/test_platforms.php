<?php
// Streamer keys: Twitch names stay as they were, Kick and YouTube get a prefix that a Twitch name can't have.

same(platform_parse('SomeStreamer')['key'] ?? null, 'somestreamer', 'Twitch name, lower-cased');
same(platform_parse('somestreamer')['platform'] ?? null, 'twitch', 'bare name is Twitch');
same(platform_parse('ab'), null, 'Twitch name too short');
same(platform_parse('kick-Some_One')['key'] ?? null, 'kick-some_one', 'Kick key');
same(platform_parse('kick:xqc')['key'] ?? null, 'kick-xqc', 'kick: form');
same(platform_parse('youtube-LofiGirl')['key'] ?? null, 'youtube-lofigirl', 'YouTube handle, lower-cased');
same(platform_parse('yt:@Some.Handle')['key'] ?? null, 'youtube-some.handle', 'yt: with @ and a dot');
same(platform_parse('youtube-UCSJ4gkVC6NrvII8umztf0Ow')['key'] ?? null, 'youtube-UCSJ4gkVC6NrvII8umztf0Ow', 'channel id keeps its case');
same(platform_parse('youtube-..'), null, 'no dots-only handle');
same(platform_parse('youtube-../etc'), null, 'no path in a handle');
same(platform_parse('kick-a/b'), null, 'no slash in a Kick name');

same(platform_from_input('https://www.twitch.tv/SomeStreamer'), 'somestreamer', 'Twitch link');
same(platform_from_input('twitch.tv/somestreamer/videos'), 'somestreamer', 'Twitch link with a path');
same(platform_from_input('https://kick.com/Trainwreckstv'), 'kick-trainwreckstv', 'Kick link');
same(platform_from_input('https://www.youtube.com/@LofiGirl/streams'), 'youtube-lofigirl', 'YouTube @ link');
same(platform_from_input('https://youtube.com/channel/UCSJ4gkVC6NrvII8umztf0Ow'), 'youtube-UCSJ4gkVC6NrvII8umztf0Ow', 'YouTube channel link');
same(platform_from_input('@LofiGirl'), 'youtube-lofigirl', '@handle means YouTube');
same(platform_from_input('not a name!'), null, 'junk is refused');

// Every key the parser makes is accepted by the dashboard's check, and every Twitch name too.
foreach (['somestreamer', 'kick-xqc', 'kick-some_one', 'youtube-lofigirl', 'youtube-some.handle', 'youtube-UCSJ4gkVC6NrvII8umztf0Ow'] as $k) {
    check(preg_match(STREAMER_KEY_RE, $k) === 1, "STREAMER_KEY_RE accepts $k");
    same(platform_parse($k)['key'] ?? null, $k, "key $k parses to itself");
}
foreach (['../x', 'kick-', 'youtube-a/b', 'a b', ''] as $k) check(preg_match(STREAMER_KEY_RE, $k) !== 1, "STREAMER_KEY_RE refuses '$k'");

// Quality names: Twitch's NAME, else the resolution (Kick / YouTube).
$yt = "#EXTM3U\n#EXT-X-STREAM-INF:BANDWIDTH=1000000,RESOLUTION=854x480\nhttps://x/480.m3u8\n#EXT-X-STREAM-INF:BANDWIDTH=5000000,RESOLUTION=1920x1080\nhttps://x/1080.m3u8\n";
$name = '';
same(pick_variant($yt, $name), 'https://x/1080.m3u8', 'best variant by bandwidth');
same($name, '1080p', 'named by resolution');
$tw = "#EXTM3U\n#EXT-X-MEDIA:TYPE=VIDEO,GROUP-ID=\"chunked\",NAME=\"1080p60 (source)\"\n#EXT-X-STREAM-INF:BANDWIDTH=6000000,RESOLUTION=1920x1080,VIDEO=\"chunked\"\nhttps://t/src.m3u8\n"
    . "#EXT-X-MEDIA:TYPE=VIDEO,GROUP-ID=\"audio_only\",NAME=\"audio_only\"\n#EXT-X-STREAM-INF:BANDWIDTH=160000,VIDEO=\"audio_only\"\nhttps://t/audio.m3u8\n";
$name = '';
same(pick_variant($tw, $name), 'https://t/src.m3u8', 'Twitch source, not audio only');
same($name, '1080p60 (source)', 'Twitch name kept');

// Segments: Twitch marks real ones "live"; Kick / YouTube give no title and are never taken for ads.
[$segs, $ended] = parse_media_playlist("#EXTM3U\n#EXT-X-MEDIA-SEQUENCE:10\n#EXT-X-PROGRAM-DATE-TIME:2026-11-27T10:00:00.500Z\n#EXTINF:2.000,live\nhttps://s/10.ts\n#EXTINF:2.000,Amazon\nhttps://s/ad.ts\n#EXTINF:2.0,\nhttps://s/12.ts\n#EXT-X-ENDLIST\n");
same(count($segs), 3, 'three segments');
same($segs[0]['seq'], 10, 'sequence number');
same($segs[0]['ad'], false, 'live segment');
same($segs[1]['ad'], true, 'ad segment');
same($segs[2]['ad'], false, 'untitled segment (Kick/YouTube) is not an ad');
check(abs($segs[0]['pdt'] - (strtotime('2026-11-27T10:00:00Z') + 0.5)) < 0.01, 'program date-time with milliseconds');
same($ended, true, 'end of stream');

// yt-dlp: a format with picture and sound wins over a taller one without sound.
if (!defined('YTDLP_PATH') && exec_available()) {
    $bin = temp_dir() . '/ytbin';
    mkdir($bin);
    $fmt = [
        ['protocol' => 'm3u8_native', 'url' => 'https://v.example/720-nosound.m3u8', 'height' => 720, 'vcodec' => 'avc1', 'acodec' => 'none'],
        ['protocol' => 'm3u8_native', 'url' => 'https://v.example/480-sound.m3u8', 'height' => 480, 'vcodec' => 'avc1', 'acodec' => 'mp4a'],
        ['protocol' => 'm3u8_native', 'url' => 'https://v.example/360-sound.m3u8', 'height' => 360, 'vcodec' => 'avc1', 'acodec' => 'mp4a'],
        ['protocol' => 'm3u8_native', 'url' => 'https://v.example/audio.m3u8', 'vcodec' => 'none', 'acodec' => 'mp4a'],
    ];
    file_put_contents("$bin/fake-yt-dlp", "#!/bin/sh\ncat " . escapeshellarg("$bin/out.json") . "\n");
    file_put_contents("$bin/out.json", json_encode(['formats' => $fmt]));
    chmod("$bin/fake-yt-dlp", 0755);
    // The "yt-dlp" release file is a Python zip app: run with the server's Python, nothing unpacked.
    if (class_exists('ZipArchive') && ytdlp_python() !== null) {
        $zip = new ZipArchive();
        $zip->open("$bin/app.zip", ZipArchive::CREATE);
        $zip->addFromString('__main__.py', "import sys\nsys.stdout.write(open(" . var_export("$bin/out.json", true) . ").read())\n");
        $zip->close();
        file_put_contents("$bin/fake-yt-dlp", "#!/usr/bin/env python3\n" . file_get_contents("$bin/app.zip"));
        unlink("$bin/app.zip");
        chmod("$bin/fake-yt-dlp", 0755);
        same(ytdlp_kind_of("$bin/fake-yt-dlp"), 'python', 'yt-dlp kind: the Python zip app');
    }
    file_put_contents("$bin/onefile", "\x7FELF" . str_repeat("\0", 5000) . "MEI\x0C\x0B\x0A\x0B\x0E" . str_repeat("\0", 80));
    same(ytdlp_kind_of("$bin/onefile"), 'onefile', 'yt-dlp kind: yt-dlp_linux (unpacks itself)');
    file_put_contents("$bin/plain", "\x7FELF" . str_repeat("\0", 5000));
    same(ytdlp_kind_of("$bin/plain"), 'program', 'yt-dlp kind: another program');
    define('YTDLP_PATH', "$bin/fake-yt-dlp");
    same(youtube_ytdlp_hls('abcdefghijk', true), 'https://v.example/480-sound.m3u8', 'yt-dlp: the best format with sound');
    file_put_contents("$bin/out.json", json_encode(['formats' => [$fmt[0], $fmt[3]]]));
    same(youtube_ytdlp_hls('abcdefghijk', true), 'https://v.example/720-nosound.m3u8', 'yt-dlp: picture without sound only when nothing has both');
    same($GLOBALS['hlsAudio'] ?? null, 'https://v.example/audio.m3u8', 'yt-dlp: then the separate sound is recorded alongside');
    file_put_contents("$bin/out.json", json_encode(['formats' => $fmt]));
    youtube_ytdlp_hls('abcdefghijk', true);
    same($GLOBALS['hlsAudio'] ?? null, null, 'yt-dlp: no separate sound needed when a format has both');
    @unlink(RECORDINGS_DIR . '/.ytdlp_hls.json');
}

// yt-dlp failing without an ERROR line (e.g. Python's own error): the reason is shown, not just "exit 1".
if (isset($bin) && is_file("$bin/fake-yt-dlp") && ytdlp_kind_of("$bin/fake-yt-dlp") === 'python') {
    $zip = new ZipArchive();
    $zip->open("$bin/app2.zip", ZipArchive::CREATE);
    $zip->addFromString('__main__.py', "raise ImportError('You are using an unsupported version of Python')\n");
    $zip->close();
    file_put_contents("$bin/fake-yt-dlp", "#!/usr/bin/env python3\n" . file_get_contents("$bin/app2.zip"));
    $GLOBALS['ytdlpProblem'] = null;
    same(youtube_ytdlp_hls('bcdefghijkl', true), null, 'yt-dlp failing: no address');
    check(strpos((string)$GLOBALS['ytdlpProblem'], 'unsupported version of Python') !== false, 'yt-dlp failing: Python\'s own reason is shown');
    @unlink(RECORDINGS_DIR . '/.ytdlp_hls.json');
}

// YouTube's "watching now" count on a live page.
same(youtube_viewers_from_html('..."viewCount":{"runs":[{"text":"1,234"},{"text":" watching now"}]},"isLive":true...'), 1234, 'YouTube viewers (runs)');
same(youtube_viewers_from_html('..."viewCount":{"simpleText":"56 watching now"}...'), 56, 'YouTube viewers (simple text)');
same(youtube_viewers_from_html('..."originalViewCount":"789"... 1 watching now'), 789, 'YouTube viewers (original count)');
same(youtube_viewers_from_html('..."viewCount":{"simpleText":"12,345 views"}...'), null, 'a video\'s total views are not viewers');

// YouTube chat: "Live chat" (all messages) rather than the page's default "Top chat".
$page = '{"continuations":[{"reloadContinuationData":{"continuation":"TOPCHAT_0123456789abcdefghij"}}]} ... "subMenuItems":[{"title":"Top chat","selected":true,"continuation":{"reloadContinuationData":{"continuation":"TOPCHAT_0123456789abcdefghij"}}},{"title":"Live chat","selected":false,"continuation":{"reloadContinuationData":{"continuation":"LIVECHAT_0123456789abcdefghij"}}}]';
same(youtube_chat_continuation($page), 'LIVECHAT_0123456789abcdefghij', 'YouTube chat: Live chat (all messages)');
same(youtube_chat_continuation('{"continuation":"ONLY_0123456789abcdefghijkl"}'), 'ONLY_0123456789abcdefghijkl', 'YouTube chat: the only one there is');
