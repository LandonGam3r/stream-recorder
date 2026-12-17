<?php
// Chat lines from Twitch's chat server, and text cleaning.

$m = format_chat_line('@display-name=Some_One;id=abc;tmi-sent-ts=1764237600000 :some_one!some_one@x PRIVMSG #chan :hello there');
same($m['text'] ?? null, 'Some_One: hello there', 'chat message');
same($m['id'] ?? null, 'abc', 'message id');
same($m['ts'] ?? null, 1764237600, 'sent time');
$m = format_chat_line("@display-name=A;id=b :a!a@x PRIVMSG #chan :\x01ACTION waves\x01");
same($m['text'] ?? null, '* A waves', '/me message');
$m = format_chat_line('@ban-duration=600;id=c :tmi.twitch.tv CLEARCHAT #chan :troll');
same($m['text'] ?? null, '** troll was timed out for 600s', 'timeout');
$m = format_chat_line('@display-name=<script>;id=d :evil!evil@x PRIVMSG #chan :x');
same($m['text'] ?? null, 'evil: x', 'odd display name falls back to the login');
same(format_chat_line(':tmi.twitch.tv 001 justinfan :Welcome'), null, 'server lines are skipped');

same(clean_text("a\x07b\r\nc \u{202E}d"), 'ab c d', 'control and direction characters removed');

// The server only fetches from the public internet (no local or private addresses, https only).
foreach (['https://127.0.0.1/x', 'https://10.1.2.3/', 'https://192.168.1.1:2083/', 'https://169.254.169.254/latest/meta-data', 'https://[::1]/', 'https://100.64.1.1/', 'https://0.0.0.0/'] as $u) {
    $x = $u; same(net_check($x), null, "refused: $u");
}
$x = 'http://8.8.8.8/'; same(net_check($x), null, 'plain http refused');
$x = 'https://user@8.8.8.8/'; same(net_check($x), null, 'user@ refused');
$x = 'https://8.8.8.8/x'; same(net_check($x), [], 'a public address is fine');

// A master playlist with a separate sound track (YouTube): the picture's playlist is chosen, the sound's is noted.
$GLOBALS['hlsAudio'] = null;
$chosen = '';
same(pick_variant("#EXTM3U\n#EXT-X-MEDIA:TYPE=AUDIO,GROUP-ID=\"aud\",NAME=\"English\",DEFAULT=YES,URI=\"audio.m3u8\"\n#EXT-X-STREAM-INF:BANDWIDTH=900000,RESOLUTION=640x360,AUDIO=\"aud\"\nvideo.m3u8\n", $chosen), 'video.m3u8', 'separate sound: the picture playlist');
same($GLOBALS['hlsAudio'], 'audio.m3u8', 'separate sound: its playlist is noted');
$GLOBALS['hlsAudio'] = null;
pick_variant("#EXTM3U\n#EXT-X-STREAM-INF:BANDWIDTH=900000,RESOLUTION=640x360\nboth.m3u8\n", $chosen);
same($GLOBALS['hlsAudio'], null, 'picture and sound together: nothing extra');

// Joining a piece of picture and a piece of sound (fMP4, as YouTube sends them) into one MPEG-TS piece.
$ff = trim((string)@shell_exec('command -v ffmpeg 2>/dev/null'));
if ($ff !== '' && exec_available()) {
    $d = temp_dir();
    @exec(escapeshellarg($ff) . ' -v error -f lavfi -i testsrc=size=320x180:rate=25 -f lavfi -i sine=frequency=440:sample_rate=48000 -t 4 -c:v libx264 -g 50 -c:a aac -shortest ' . escapeshellarg("$d/src.mp4"));
    foreach (['v' => '0:v', 'a' => '0:a'] as $k => $map) {
        mkdir("$d/$k");
        @exec(escapeshellarg($ff) . " -v error -i " . escapeshellarg("$d/src.mp4") . " -map $map -c copy -f hls -hls_time 2 -hls_segment_type fmp4 -hls_list_size 0 " . escapeshellarg("$d/$k/i.m3u8"));
    }
    $joined = '';
    foreach ([0, 1] as $i) {
        // The sound as YouTube can send it: pieces whose own clock restarts at 0 (raw AAC here).
        @exec(escapeshellarg($ff) . ' -v error -ss ' . ($i * 2) . ' -t 2 -i ' . escapeshellarg("$d/src.mp4") . ' -map 0:a -c copy -f adts ' . escapeshellarg("$d/a$i.aac"));
        $j = av_mux($ff, $d, file_get_contents("$d/v/init.mp4") . file_get_contents("$d/v/i$i.m4s"), file_get_contents("$d/a$i.aac"), $i * 2.0);
        check($j !== null && $j[0] === "\x47", "piece $i joined into MPEG-TS");
        $joined .= (string)$j;
        if ($i === 0) $firstPiece = (string)$j;
    }
    file_put_contents("$d/part.ts", $joined);
    $probe = (string)@shell_exec('ffprobe -v error -show_entries stream=codec_type -of csv=p=0 ' . escapeshellarg("$d/part.ts") . ' 2>/dev/null');
    same(array_values(array_unique(preg_split('/\s+/', trim($probe)))), ['video', 'audio'], 'the joined part has picture and sound');
    $conv = (string)@shell_exec(escapeshellarg($ff) . ' -hide_banner -loglevel warning -i ' . escapeshellarg("$d/part.ts") . ' -c copy -f mp4 -y ' . escapeshellarg("$d/out.mp4") . ' 2>&1');
    check(strpos($conv, 'discontinuity') === false && strpos($conv, 'corrupt') === false, 'joined pieces follow each other (no jumps, no "corrupt" boundaries)');
    $sp = av_sound_problem($ff, $d, $firstPiece); check($sp === null, 'the joined sound decodes cleanly' . ($sp ? ": $sp" : ''));
    // Rebuilt sound headers (the rescue for sound frames that lost their description): still the same, clean sound.
    $reb = av_mux($ff, $d, file_get_contents("$d/v/init.mp4") . file_get_contents("$d/v/i0.m4s"), file_get_contents("$d/a0.aac"), 0.0, 'rebuild');
    check($reb !== null && av_sound_problem($ff, $d, $reb) === null, 'sound with rebuilt headers decodes cleanly');
    $none = av_mux($ff, $d, file_get_contents("$d/v/init.mp4") . file_get_contents("$d/v/i0.m4s"), file_get_contents("$d/a0.aac"), 0.0, 'none');
    $nf = "$d/none.ts";
    check($none !== null && file_put_contents($nf, $none) > 0, 'picture-only piece');
    check(trim((string)@shell_exec('ffprobe -v error -select_streams a -show_entries stream=codec_type -of csv=p=0 ' . escapeshellarg($nf) . ' 2>/dev/null')) === '', 'picture-only piece has no sound track');
    check(av_mux($ff, $d, 'not a video', null) === null && ($GLOBALS['avError'] ?? '') !== '', 'a broken piece is reported, not written');
}

// Twitch parts in the MP4 piece format (2.3.2): the concat list states each part's length, because newer ffmpeg
// measures such a part as its END time on the stream's clock (a 18-minute part read as 4:49:54) and then puts the next
// part hours too late. TS parts are left to ffmpeg, as before.
$d = temp_dir();
@mkdir("$d/parts");
file_put_contents("$d/parts/001.ts", "\x00\x00\x00\x18ftypmp42" . str_repeat("\0", 20));
file_put_contents("$d/parts/002.ts", "\x00\x00\x00\x18ftypmp42" . str_repeat("\0", 20));
file_put_contents("$d/parts/003.ts", "\x47" . str_repeat("\0", 187));
file_put_contents("$d/meta.json", json_encode(['timeline' => [[0, 'a'], [1148.4, 'b'], [2290, 'c']], 'recorded_seconds' => 3000]));
$list = concat_list($d, video_sources($d));
check(strpos($list, "001.ts'\nduration 1148.400\n") !== false && strpos($list, "002.ts'\nduration 1141.600\n") !== false, 'MP4-type parts get their real length in the concat list');
check(substr_count($list, 'duration') === 2, 'a TS part and the last part get none');
file_put_contents("$d/meta.json", json_encode(['timeline' => [[0, 'a']], 'recorded_seconds' => 3000]));
check(strpos(concat_list($d, video_sources($d)), 'duration') === false, 'timeline and parts don\'t match: no lengths stated (as before)');
$ffT = trim((string)@shell_exec('command -v ffmpeg 2>/dev/null'));
if ($ffT !== '' && exec_available()) {
    // The real thing: two parts of init + MP4 pieces on a stream clock at 4:30:46, converted as the recorder does.
    $e = temp_dir();
    @exec(escapeshellarg($ffT) . ' -v error -f lavfi -i testsrc=size=160x90:rate=30 -f lavfi -i sine=sample_rate=48000 -t 20 -c:v libx264 -g 60 -c:a aac -output_ts_offset 16246 -f hls -hls_segment_type fmp4 -hls_time 2 -hls_list_size 0 -hls_fmp4_init_filename init.mp4 ' . escapeshellarg("$e/pl.m3u8"));
    $segs = glob("$e/pl*.m4s") ?: [];
    usort($segs, function ($a, $b) { return (int)preg_replace('/\D/', '', basename($a)) <=> (int)preg_replace('/\D/', '', basename($b)); });
    if (count($segs) >= 4) {
        @mkdir("$e/parts");
        $half = intdiv(count($segs), 2);
        foreach ([1 => array_slice($segs, 0, $half), 2 => array_slice($segs, $half)] as $n => $ss) {
            file_put_contents("$e/parts/00$n.ts", file_get_contents("$e/init.mp4") . implode('', array_map('file_get_contents', $ss)));
        }
        file_put_contents("$e/meta.json", json_encode(['timeline' => [[0, 'a'], [$half * 2.0, 'b']], 'recorded_seconds' => 20]));
        file_put_contents("$e/list.txt", concat_list($e, video_sources($e)));
        @exec(escapeshellarg($ffT) . ' -v error -y -fflags +genpts -f concat -safe 0 -i ' . escapeshellarg("$e/list.txt") . ' -map 0:v? -map 0:a? -c copy -bsf:a aac_adtstoasc -avoid_negative_ts make_zero ' . escapeshellarg("$e/out.mp4"));
        $len = (float)trim((string)@shell_exec('ffprobe -v error -show_entries format=duration -of csv=p=0 ' . escapeshellarg("$e/out.mp4") . ' 2>/dev/null'));
        check($len > 19 && $len < 21.5, "two MP4-type parts on a stream clock convert to their real length ($len s, should be ~20)");
    }
}
// A conversion that runs far past the recording's length is stopped (the timestamps jump) instead of crawling on for hours.
$d = temp_dir();
file_put_contents("$d/.convert_progress.txt", "out_time=21:27:22.000000\nprogress=continue\n");
check(conversion_runaway_check($d, 9218.0) && is_file("$d/.convert_runaway"), 'ffmpeg at 21:27:22 of a 2:33:38 recording is stopped');
file_put_contents("$d/.convert_progress.txt", "out_time=02:40:00.000000\nprogress=continue\n");
check(!conversion_runaway_check($d, 9218.0), 'a few minutes past the length is still normal');

// A conversion log that ffmpeg floods with the same warning is kept short: its start and its newest lines.
$d = temp_dir();
$GLOBALS['logFile'] = "$d/recorder.log";
file_put_contents("$d/conversion.log", "FIRST: what went wrong\n" . str_repeat("[aost#0:1/copy] Non-monotonic DTS; changing to 86017.\n", 60000) . "LAST line\n");
conversion_log_trim($d);
$t = file_get_contents("$d/conversion.log");
check(filesize("$d/conversion.log") < 200000, 'flooded conversion log shortened');
check(strpos($t, 'FIRST: what went wrong') === 0 && strpos($t, 'LAST line') !== false && strpos($t, 'left out by the recorder') !== false, 'its start, a note and its newest lines are kept');
$h = fopen("$d/conversion.log", 'a'); fwrite($h, "after trim\n"); fclose($h);
check(substr(file_get_contents("$d/conversion.log"), -11) === "after trim\n", 'ffmpeg goes on writing at the new end');

// Rebuilding sound headers decides per frame: a recording can mix HE-AAC (2048 samples a frame) and plain AAC (1024).
same(av_frame_cores([0, 2048, 4096, 6144, 7168, 8192, 9216], 44100, [1, 44100]), [22050, 22050, 22050, 44100, 44100, 44100, 44100], 'sound frames: HE-AAC then plain AAC');
same(av_frame_cores([0, 1024, 90000, 91024], 44100, [1, 44100]), [44100, 44100, 44100, 44100], 'sound frames: a jump keeps the kind before it');
same(av_frame_cores([0, 655360 * 2, 655360 * 4], 44100, [1, 28224000]), [22050, 22050, 22050], 'sound frames: times in another time base');

// A new recording starts near the live point, not at the start of YouTube's long backlog.
$segs = array_map(function ($i) { return ['seq' => 100 + $i, 'dur' => 5.0]; }, range(0, 179));   // 15 minutes of 5-second pieces
same(catch_up_start($segs, 30), 174, 'live point: the last 30 seconds');
same(catch_up_start($segs, 4 * 60 + 60), 120, 'a stream that started 4 minutes ago: from (about) its beginning');
same(catch_up_start(array_slice($segs, 0, 4), 30), 0, 'a short window (Twitch, Kick): everything');

// Normal or fragmented MP4 (2.3.3): normal plays in every player, but its index costs memory while converting.
$d = temp_dir();
file_put_contents("$d/meta.json", json_encode(['quality' => '1080p60 (source)']));
[$fr, $mb] = convert_fragmented($d, 2 * 3600);
check(!$fr && $mb > 150 && $mb < 300, "2 h at 60 fps: a normal MP4 (~$mb MB)");
[$fr, $mb] = convert_fragmented($d, 8.5 * 3600);
check(!$fr && $mb > 500 && $mb <= CONVERT_MEMORY_MB, "8.5 h at 60 fps: still a normal MP4 within " . CONVERT_MEMORY_MB . " MB (~$mb MB)");
[$fr, $mb] = convert_fragmented($d, 24 * 3600);
check($fr, "24 h at 60 fps: fragmented, a normal one would need ~$mb MB");
file_put_contents("$d/meta.json", json_encode(['quality' => '1080p30']));
check(convert_fragmented($d, 8.5 * 3600)[1] < $mb, 'fewer frames per second, less memory');
