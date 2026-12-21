<?php
// 2.4: quality per streamer (which rendition is recorded), and the disk budget.

$m = "#EXTM3U\n"
    . "#EXT-X-MEDIA:TYPE=VIDEO,GROUP-ID=\"2k\",NAME=\"1440p60 (source)\"\n#EXT-X-STREAM-INF:BANDWIDTH=8000000,RESOLUTION=2560x1440,CODECS=\"hvc1.1.6.L150.90,mp4a.40.2\",VIDEO=\"2k\",FRAME-RATE=60.000\nhttps://x/2k\n"
    . "#EXT-X-MEDIA:TYPE=VIDEO,GROUP-ID=\"up\",NAME=\"1920p60 portrait\"\n#EXT-X-STREAM-INF:BANDWIDTH=9500000,RESOLUTION=1080x1920,CODECS=\"avc1.64002A,mp4a.40.2\",VIDEO=\"up\",FRAME-RATE=60.000\nhttps://x/up\n"
    . "#EXT-X-MEDIA:TYPE=VIDEO,GROUP-ID=\"1080\",NAME=\"1080p60\"\n#EXT-X-STREAM-INF:BANDWIDTH=9000000,RESOLUTION=1920x1080,CODECS=\"avc1.64002A,mp4a.40.2\",VIDEO=\"1080\",FRAME-RATE=60.000\nhttps://x/1080\n"
    . "#EXT-X-MEDIA:TYPE=VIDEO,GROUP-ID=\"720p60\",NAME=\"720p60\"\n#EXT-X-STREAM-INF:BANDWIDTH=3400000,RESOLUTION=1280x720,CODECS=\"avc1.4D401F,mp4a.40.2\",VIDEO=\"720p60\",FRAME-RATE=60.000\nhttps://x/720\n"
    . "#EXT-X-MEDIA:TYPE=VIDEO,GROUP-ID=\"480p30\",NAME=\"480p\"\n#EXT-X-STREAM-INF:BANDWIDTH=1400000,RESOLUTION=852x480,CODECS=\"avc1.4D401F,mp4a.40.2\",VIDEO=\"480p30\",FRAME-RATE=30.000\nhttps://x/480\n"
    . "#EXT-X-MEDIA:TYPE=VIDEO,GROUP-ID=\"audio_only\",NAME=\"Audio Only\"\n#EXT-X-STREAM-INF:BANDWIDTH=160000,CODECS=\"mp4a.40.2\",VIDEO=\"audio_only\"\nhttps://x/audio\n";
foreach (['max' => ['2k', 'hevc'], 'best' => ['1080', 'h264'], '720' => ['720', 'h264'], '480' => ['480', 'h264'], '720p60' => ['720', 'h264'], 'audio_only' => ['audio', 'h264']] as $want => [$url, $codec]) {
    $n = '';
    same(pick_variant($m, $n, (string)$want), "https://x/$url", "quality '$want' takes $url");
    same($GLOBALS['hlsCodec'], $codec, "quality '$want': its format is noted");
}
$n = '';
same(pick_variant($m, $n, '160p30'), 'https://x/1080', 'a name that is not offered: the best that plays everywhere');
same($n, '1080p60 (wanted 160p30, not offered)', '... and it says so');
same(pick_variant($m, $n, 'max', '720p60'), 'https://x/720', 'a running recording keeps the rendition it has');
$GLOBALS['recordCodec'] = 'hevc';
same(pick_variant($m, $n, 'max', '1080p60'), 'https://x/2k', '... but not one of the same name in another format');
unset($GLOBALS['recordCodec']);
$only = "#EXTM3U\n#EXT-X-STREAM-INF:BANDWIDTH=6000000,RESOLUTION=1920x1080\nhttps://x/a\n#EXT-X-STREAM-INF:BANDWIDTH=4000000,RESOLUTION=1600x900\nhttps://x/b\n";
same(pick_variant($only, $n, '480'), 'https://x/b', 'nothing small enough: the smallest');
same(codec_name('hev1.1.6.L153.B0'), 'hevc', 'HEVC'); same(codec_name('av01.0.12M.08'), 'av1', 'AV1'); same(codec_name('vp09.00.51.08'), 'vp9', 'VP9'); same(codec_name(''), 'h264', 'nothing stated');

// The setting: the streamer's own, the dashboard's default, config.php; Kick and YouTube never get the newer formats.
$GLOBALS['recordQuality'] = null;
same(quality_wanted('nobody_here'), 'best', 'no setting anywhere: config.php');
$GLOBALS['recordQuality'] = '720';
same(quality_wanted('nobody_here'), '720', 'a recording that has begun keeps its quality');
$GLOBALS['recordQuality'] = null;

$b = temp_dir();
same(recording_settings($b), ['quality' => '', 'io_limit' => null, 'budget' => true, 'start_alert' => true], 'recording settings: defaults');
put("$b/recording_settings.json", '{"quality":"1080p; rm","io_limit":"-4","budget":false,"start_alert":0}');
same(recording_settings($b), ['quality' => '', 'io_limit' => 0.0, 'budget' => false, 'start_alert' => false], 'recording settings: odd values are not taken over');
same(load_budget($b), null, 'no limit: no budget');
put("$b/recording_settings.json", '{}');
put("$b/recordings/.dashboard_limits.json", '{"io_limit_mb":6.9}');
same(round((float)load_budget($b), 3), 5.865, 'the limit from the dashboard\'s config.php');
put("$b/recording_settings.json", '{"io_limit":0}');
same(load_budget($b), null, '0 on the dashboard switches it off');

// A 7.4 Mbit/s stream of 8 hours on a 6.9 MB/s host: at 4x it would use 7 MB/s.
$bytes = 7.4e6 / 8 * 28800;
same(load_speed($bytes, 28800, 5.37, 4), 3.0, 'conversion speed from the bitrate');
same(load_speed($bytes, 28800, 0.3, 4), 1.0, 'never slower than real time');
same(load_speed($bytes / 10, 28800, 5.37, 4), 4.0, 'never above the cap');
same(load_speed(0, 0, 5, 4), 4.0, 'unknown size: the cap');

same(load_job_kind('/usr/bin/ffmpeg -i a -c copy /r/x/video.part.mp4'), 'conversion', 'a conversion');
same(load_job_kind('ffmpeg -y /r/x/clips/abcdef01.mp4'), 'clip', 'a clip');
same(load_job_kind('ffmpeg -y /r/x/audio/part%03d.ogg'), 'sound', 'the sound for a scan');
same(load_job_kind('ffmpeg -i /r/x/.av/v -c copy /r/x/.av/o.ts'), null, 'joining live pieces is never held back');

// The bucket: runs ahead at most 3 seconds, stops when over, goes on when half a second is there again.
$s = load_step([], 4.0, 1, 2.0);
same($s['stopped'], false, 'within the head start: runs');
$s = load_step($s, 5.0, 1, 2.0);
same($s['stopped'], true, 'over it: held');
$held = 0;
while ($s['stopped'] && $held < 50) { $s = load_step($s, 0, 1, 2.0); $held++; }
check($held >= 1 && $held <= 3, "goes on after a moment ($held s)");
$used = 0.0; $s = [];
for ($i = 0; $i < 600; $i++) { $u = empty($s['stopped']) ? 7.0 : 0.0; $used += $u; $s = load_step($s, $u, 1, 2.0); }
check($used / 600 > 1.8 && $used / 600 < 2.1, sprintf('a job that takes 7 MB/s keeps to its 2 MB/s on average (%.2f)', $used / 600));
same(load_step(['tokens' => 0], 1e6, 1, 1.0)['tokens'], -60.0, 'a wrong count can hold a job for a minute at most');
