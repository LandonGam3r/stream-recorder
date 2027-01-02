<?php
// 2.4.1: no chat lost between runs, gap repair from VODs in MP4 pieces, the load log, late thumbnails.

/** A text frame as a chat server sends it (unmasked). */
function server_frame(string $t): string
{
    $n = strlen($t);
    return "\x81" . ($n < 126 ? chr($n) : chr(126) . pack('n', $n)) . $t;
}
/** [our side as a chat, the server's side]. */
function chat_pair(string $proto = 'irc'): array
{
    $p = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, 0);
    stream_set_blocking($p[0], false);
    return [['sock' => $p[0], 'raw' => '', 'proto' => $proto, 'room' => 1], $p[1]];
}
$say = function (string $id, string $t) { return "@display-name=Viewer;id=$id;tmi-sent-ts=1798735427000 :viewer!viewer@viewer.tmi.twitch.tv PRIVMSG #demo :$t\r\n"; };
$GLOBALS['logFile'] = temp_dir() . '/log.txt';

// Ready only when the room confirms it; what is said from then on is kept.
[$c, $srv] = chat_pair();
fwrite($srv, server_frame(":tmi.twitch.tv 001 justinfan1 :Welcome, GLHF!\r\n"));
$out = [];
$t0 = microtime(true);
same(chat_join($c, $out, 0.6), false, 'connected but not in the room yet: not ready');
check(microtime(true) - $t0 >= 0.55, '... after waiting for it');
fwrite($srv, server_frame("@emote-only=0;room-id=1 :tmi.twitch.tv ROOMSTATE #demo\r\n" . $say('a1', 'hahahhaa')));
same(chat_join($c, $out, 2), true, 'in the room');
same(array_column($out, 'text'), ['Viewer: hahahhaa'], 'the first message after joining is kept');
[$c, $srv] = chat_pair();
fwrite($srv, server_frame($say('a2', 'ROOMSTATE and RECONNECT are words too')));
$out = []; chat_collect($c, $out, 0.1);
check(empty($c['joined']) && empty($c['moving']) && count($out) === 1, 'a viewer typing those words changes nothing');

// The last messages before a connection closes are not thrown away.
[$c, $srv] = chat_pair();
fwrite($srv, server_frame($say('b1', 'last words')) . server_frame($say('b2', 'really')));
fclose($srv);
$out = []; chat_collect($c, $out, 0.1);
same([$c, array_column($out, 'text')], [null, ['Viewer: last words', 'Viewer: really']], 'closed by the other side: what came in before is read first');
$n = null; $out = [];
same(chat_join($n, $out, 1), false, 'no connection: not ready');
$yt = ['proto' => 'ytpoll'];
same(chat_join($yt, $out, 1), true, 'YouTube: nothing to wait for');

// Twitch announces that it will close the connection.
[$c, $srv] = chat_pair();
fwrite($srv, server_frame(":tmi.twitch.tv RECONNECT\r\n"));
chat_collect($c, $out, 0.1);
check(!empty($c['moving']), 'RECONNECT is heard');

// Kick confirms in its own way.
[$c, $srv] = chat_pair('pusher');
fwrite($srv, server_frame('{"event":"pusher_internal:subscription_succeeded","channel":"chatrooms.1.v2","data":"{}"}'));
same(chat_join($c, $out, 1), true, 'Kick (Pusher)');
[$c, $srv] = chat_pair('centrifugo');
fwrite($srv, server_frame('{"id":2,"subscribe":{}}'));
same(chat_join($c, $out, 1), true, 'Kick (Centrifugo)');

// ---- gap repair: VODs in MP4 pieces
$pl = "#EXTM3U\n#EXT-X-MAP:URI=\"init-0.mp4\"\n#EXTINF:10.0,\n0.mp4\n#EXTINF:10.0,\n1-muted.mp4\n#EXT-X-MAP:URI=\"https://o/init-1.mp4\"\n#EXTINF:4.5,\n2.mp4\n";
$s = gaps_parse_playlist($pl, 'https://v/chunked/index-dvr.m3u8?x=/y');
same(array_column($s, 'url'), ['https://v/chunked/0.mp4', 'https://v/chunked/1-muted.mp4', 'https://v/chunked/2.mp4'], 'VOD pieces');
same(array_column($s, 'init'), ['https://v/chunked/init-0.mp4', 'https://v/chunked/init-0.mp4', 'https://o/init-1.mp4'], '... each with the header it needs');
same($s[2]['to'], 24.5, '... and where it is');
same(gaps_parse_playlist("#EXTINF:10,\n0.ts\n", 'https://v/a/b.m3u8')[0]['init'], '', 'a VOD in MPEG-TS has no header');
$d = temp_dir(); mkdir("$d/parts");
put("$d/parts/000_fill.ts", 'GGGGGGGGGGGGGG'); put("$d/parts/001.ts", "\0\0\0\x18ftypiso5....");
same(gaps_mp4_scales($d), ['video' => 0, 'audio' => 0], 'a recording of MP4 pieces');
put("$d/parts/001.ts", "G@\x11\x10GGGGGGGGGGGG");
same(gaps_mp4_scales($d), null, 'a recording in MPEG-TS');

// With a real ffmpeg: both kinds of VOD into both kinds of recording give an MP4 of the full length.
$ff = trim((string)@shell_exec('command -v ffmpeg'));
if ($ff !== '') {
    $w = temp_dir();
    $q = escapeshellarg($ff) . ' -nostdin -v error -y ';
    foreach (['mp4', 'ts'] as $kind) {
        shell_exec('cd ' . escapeshellarg($w) . " && $q -f lavfi -i testsrc2=s=320x180:r=30:d=24 -f lavfi -i sine=d=24:r=48000 -c:v libx264 -preset ultrafast -bf 2 -g 60 -keyint_min 60 -c:a aac -output_ts_offset 3600"
            . " -f hls -hls_time 4 -hls_playlist_type vod " . ($kind === 'mp4' ? '-hls_segment_type fmp4 -hls_fmp4_init_filename init.mp4 ' : '') . "-hls_segment_filename $kind%d.$kind $kind.m3u8 2>&1");
    }
    $piece = function (string $k, int $a, int $b) use ($w) { $x = $k === 'mp4' ? file_get_contents("$w/init.mp4") : ''; for ($i = $a; $i <= $b; $i++) $x .= file_get_contents("$w/$k$i.$k"); return $x; };
    foreach (['mp4', 'ts'] as $rec) foreach (['mp4', 'ts'] as $vod) {
        $r = temp_dir(); mkdir("$r/parts");
        put("$r/parts/001.ts", $piece($rec, 1, 2)); put("$r/parts/002.ts", $piece($rec, 4, 5));   // 4-12 s and 16-24 s: two holes of 4 s
        foreach ([['000_fill.ts', 0, 0], ['001_fill.ts', 3, 3]] as [$name, $a, $b]) {
            put("$r/in", $piece($vod, $a, $b));
            exec(gaps_cut_command($ff, "$r/in", 0, 4, "$r/parts/$name", gaps_mp4_scales($r)) . ' 2>&1', $o, $rc);
            same($rc, 0, "$vod VOD into a $rec recording: cut");
            if ($rec === 'mp4') same(gaps_time_scales((string)file_get_contents("$r/parts/$name")), gaps_time_scales($piece('mp4', 1, 1)), "$vod VOD: the same time scales as the recording");
        }
        put("$r/meta.json", json_encode(['recorded_seconds' => 24, 'timeline' => [[0, ''], [4, ''], [12, ''], [16, '']]]));
        put("$r/l.txt", concat_list($r, video_sources($r)));
        $err = (string)shell_exec("$q -f concat -safe 0 -i " . escapeshellarg("$r/l.txt") . ' -c copy ' . escapeshellarg("$r/out.mp4") . ' 2>&1');
        $len = media_duration($ff, "$r/out.mp4");
        $dec = (string)shell_exec("$q -i " . escapeshellarg("$r/out.mp4") . ' -f null - 2>&1');
        check($len > 23.8 && $len < 24.3 && trim($dec) === '' && stripos($err, 'invalid') === false, "$vod VOD into a $rec recording: 24 s that play without errors (got $len s; $err $dec)");
    }
}

// ---- load log
$mb = 1048576;
$smp = [['record' => 5 * $mb, 'convert' => 20 * $mb, 'other' => 0, 'dt' => 5], ['record' => 5 * $mb, 'convert' => 35 * $mb, 'other' => 5 * $mb, 'dt' => 5]];
$at = strtotime('2027-01-02 01:09:00');
same(load_log_line($at, $smp, 6.9, 5.865, ['kinds' => ['conversion'], 'allow' => 4.5, 'held' => 12.4]), '2027-01-02 01:09,6.90,5.87,7.00,9.00,1.00,7.00,1.00,conversion,4.50,12,5', 'a minute with a peak over the limit');
same(load_log_line($at, [], 6.9, 5.9, []), null, 'nothing measured: no line');
$f = temp_dir() . '/log.csv';
foreach ([0, 60] as $k) load_log_add($f, load_log_line($at + $k, [$smp[$k ? 0 : 1]], 6.9, null, []));
same(substr_count((string)file_get_contents($f), "\n"), 3, 'a heading and two lines');
same(load_log_summary($f, $at - 1), ['minutes' => 2, 'over' => 1, 'peak' => 9.0, 'peak_at' => $at], 'the summary on the dashboard');
same(load_log_summary($f, $at + 30)['minutes'], 1, '... from a given time');
file_put_contents($f, str_repeat("2027-01-01 00:00,1,1,1,1,1,1,1,,,0,0\n", 60000)); load_log_add($f, '2027-01-02 01:10,x');
clearstatcache();
check(filesize($f) < 1500000 && strpos((string)file_get_contents($f), LOAD_LOG_HEAD) === 0 && substr((string)file_get_contents($f), -19) === "2027-01-02 01:10,x\n", 'an old log is cut at the front');

// ---- moments: two rules with one label that find the same message
$d = temp_dir();
put("$d/meta.json", json_encode(['video_start' => '2027-01-01 20:00:00.000', 'timeline' => [[0, '2027-01-01 20:00:00.000']]]));
put("$d/chat.txt", "[2027-01-01 20:00:10] Ann: clip it now\n");
$rule = function ($id, $v, $l) { return ['id' => $id, 'enabled' => true, 'channel' => '', 'type' => 'text', 'value' => $v, 'label' => $l]; };
same(count(moments_scan($d, [$rule('a', 'clip', 'Clip'), $rule('b', 'clip it', 'Clip')], 'x')['moments']), 1, 'same label, same message: one moment');
same(count(moments_scan($d, [$rule('a', 'clip', 'Clip'), $rule('b', 'now', 'Now')], 'x')['moments']), 2, 'other labels stay (the pages put them on one line)');

// ---- models and the upload's wait
$b = temp_dir();
put("$b/summary_settings.json", '{"model":"claude-sonnet-5-5"}');
same(summary_settings($b)['model'], 'claude-sonnet-5-6', 'Sonnet 5.5 chosen before: its successor');
same(summary_cost('claude-sonnet-5-5', 1000000, 0), 1.0, 'older summaries keep their price');
$d = temp_dir();
put("$d/ai_summary.json", json_encode(['state' => 'submitted', 'submitted' => time() - 600]));
check(ai_holds_upload($d, time() - 7300), 'sent 10 minutes ago after waiting for another job: the upload still waits');
put("$d/ai_summary.json", json_encode(['state' => 'submitted', 'submitted' => time() - 7300]));
check(!ai_holds_upload($d, time() - 7400), 'sent over 2 hours ago: no longer');
put("$d/ai_summary.json", json_encode(['state' => 'queued']));
check(!ai_holds_upload($d, time() - 21700), 'never longer than 6 hours');

// A missed start that lies before the VOD too (18:08:51 - 18:08:57, VOD from 18:08:57): nothing to take from it.
same(gaps_vod_range(['from' => 1000.0, 'to' => 1006.2], 1006, 3600.0), null, 'the VOD starts when the hole ends: nothing to fill');
