<?php
/**
 * Stream Recorder™ - recorder settings.
 *
 * Copy this file to config.php (same folder as record.php) and change what you need.
 * Every line is optional: anything you leave out (or comment out) uses the default shown here.
 * config.php is never overwritten when you update record.php.
 *
 * The passphrase that encrypts your tokens (REC_KEY) is NOT set here on purpose: it goes in
 * the cron line / start script, so the key never sits next to the files it protects.
 */

// ---------------------------------------------------------------- recording

// From 2.4 you choose the quality on the dashboard: Settings > Recording, and per streamer. This line counts until you
// do, and stops working in version 3.
// 'best' (source quality), or a rendition such as '1080p60', '720p60', '720p30', '480p30',
// '360p30', '160p30', 'audio_only'. Falls back to 'best' if a channel doesn't offer it.
// Rough sizes per hour: best/1080p60 ≈ 2.8 GB, 720p60 ≈ 1.6 GB, 480p30 ≈ 0.6 GB.
define('QUALITY', 'best');

// Also record the chat (chat.txt, synced to the video in the player).
define('RECORD_CHAT', true);

// Time zone used in logs, folder names and chat times, e.g. 'Europe/Amsterdam', 'America/New_York'.
// '' = the server's own setting.
define('TIMEZONE', '');

// Relay: a recording run hands over to the next run (started a minute later) once it has recorded
// MIN_RUNTIME seconds and the next one is ready, so no video is lost between runs. MAX_RUNTIME is a
// safety cap in case no next run shows up. MAX_RUNTIME = 0: one run records until the stream ends
// (only if your host lets a process live that long).
define('MIN_RUNTIME', 50);
define('MAX_RUNTIME', 300);

// Seconds between video playlist refreshes while recording.
define('POLL_INTERVAL', 2);

// While a switched-on streamer is offline, each run keeps checking every N seconds (for ~50 s) so a
// recording starts within ~N seconds of going live. 0 = check once a minute (less server load).
define('OFFLINE_CHECK_INTERVAL', 10);

// Recording pauses while the disk (or your hosting quota) has less than this many GB free, and
// continues by itself when there is room again; an alert warns at twice this value. 0 = no check.
define('MIN_FREE_GB', 5);

// Stop recording a stream after this many hours (the recording is finished as usual when the stream
// ends; the rest is not recorded). 0 = no limit.
define('MAX_RECORDING_HOURS', 0);

// ---------------------------------------------------------------- Twitch token (optional)

// Seconds between checks that your Twitch token still works (3600 = hourly). See docs/twitch-token.md.
define('TOKEN_CHECK_INTERVAL', 3600);

// ---------------------------------------------------------------- MP4 conversion

// Convert each finished recording to MP4 (lossless, needs ffmpeg).
define('AUTO_CONVERT', true);

// Path to ffmpeg. '' = auto-detect: the system's ffmpeg, or a static build placed at bin/ffmpeg
// next to record.php.
define('FFMPEG_PATH', '');

// Delete the original .ts parts after a successful, length-checked conversion.
define('DELETE_TS_AFTER_CONVERT', true);

// Only start conversions (and YouTube uploads) while nothing is recording. Recommended on shared
// hosting with a disk IO limit.
define('CONVERT_WHEN_IDLE', true);

// Speed cap as a multiple of real time (0 = as fast as possible). With your host's disk limit filled in on the dashboard
// (Settings > Recording) the speed is chosen per recording, and this is the most it may be. Without it: on shared hosting with a ~7 MB/s
// IO limit, 4 keeps a 1080p60 conversion just under the limit.
define('CONVERT_SPEED', 0);

// How often a conversion that crashes or is stopped by the host is retried.
define('CONVERT_ATTEMPTS', 3);

// MP4 type. A normal MP4 plays in every player (MPC-HC, VLC, the Windows player), but ffmpeg keeps its index in
// memory while converting: about 30 MB per half hour at 60 fps (570 MB for 8.5 h). A fragmented MP4 needs a flat
// ~50 MB, but desktop players load it slowly or show a wrong length (browsers don't mind).
//   'auto' (or true): a normal MP4 when the estimate fits CONVERT_MEMORY_MB, else fragmented (in larger blocks)
//   false: always normal          'always': always fragmented (how 2.3.2 and earlier worked)
// Already made fragmented MP4s: pc-tools/fix-mp4 gives them a normal index.
define('CONVERT_FRAGMENTED', 'auto');
// The most memory a conversion may use, in MB. About a third of your host's memory limit
// (cPanel -> Resource Usage -> Physical Memory Usage) leaves room for the website and the recordings.
define('CONVERT_MEMORY_MB', 1000);

// ---------------------------------------------------------------- YouTube upload (optional)

// Privacy of uploaded videos: 'private', 'unlisted' or 'public'. Google forces 'private' for upload
// apps that haven't passed their audit, which a personal Google project hasn't. See docs/youtube.md.
define('YOUTUBE_PRIVACY', 'private');

// YouTube category id (20 = Gaming).
define('YOUTUBE_CATEGORY', '20');

// Seconds of uploading per cron run (the upload continues in the next run), and piece size.
define('UPLOAD_BUDGET', 45);
define('UPLOAD_CHUNK_MB', 16);

// YouTube moments that come from chat quote the message (links are always replaced by "[link]").
// false = show only who wrote it, so nothing viewers type ends up in your description.
define('MOMENTS_QUOTE_CHAT', true);

// ---------------------------------------------------------------- gap repair (Twitch)

// Holes in a recording (ad breaks when you get ads, missed segments, short drops) are filled from the
// stream's Twitch VOD right after the stream, before the MP4 conversion. Needs the streamer to keep VODs
// (most do; subscriber-only VODs work with your Twitch login when you are subscribed). false = leave holes.
define('GAP_REPAIR', true);

// ---------------------------------------------------------------- where a new recording starts

// A recording starts at the live point. YouTube keeps the last 15-40 minutes of a stream available: when a stream started
// at most this many minutes ago, the recorder reaches back and records it from its first second. 0 = always start live.
define('CATCH_UP_MINUTES', 5);

// ---------------------------------------------------------------- Kick

// Kick's chat: the recorder asks Kick which realtime service to use (Centrifugo since October 2026).
// define('KICK_PUSHER_KEY', '34bf7a0ff419a2a775b9');   // only used if Kick offers Pusher again

// ---------------------------------------------------------------- YouTube Live

// YouTube hands its live video to servers less and less; yt-dlp (with deno next to it) solves the player
// challenge so the video comes through. Put both in bin/ next to record.php (see docs/platforms.md), or say
// where yt-dlp is. Not needed for Twitch and Kick.
// define('YTDLP_PATH', '/home/you/bin/yt-dlp');
// Use the file called "yt-dlp" (it runs with the server's Python 3.11 or newer). The "yt-dlp_linux" file unpacks
// itself into a folder and runs from there every time, which shared hosts' security scanners can report as a
// suspicious process. The recorder finds a suitable Python by itself; or say which one:
// define('YTDLP_PYTHON', '/opt/alt/python311/bin/python3.11');
// false = never run yt-dlp (YouTube Live then records the chat, and the video when YouTube gives it without).
define('YTDLP', true);

// ---------------------------------------------------------------- PC scan

// When a streamer's "PC scan" setting is "ask", its YouTube upload waits for your Scan/Skip choice
// and for the scan itself. After this many hours without an answer or progress it uploads anyway.
// The sound for the scan is cut at 2 x CONVERT_SPEED (only reading counts towards the IO limit), or at
// CONVERT_SPEED while a stream records (with CONVERT_SPEED 0 it then waits until nothing records).
define('SCAN_WAIT_HOURS', 24);

// ---------------------------------------------------------------- AI thumbnails

// The thumbnail's text needs a bold TrueType font. Most servers have one (DejaVu, Liberation, FreeSans)
// and it is found by itself. If the dashboard says "without text", put a .ttf file of your choice
// next to record.php as thumbnail-font.ttf, or give its full path here.
// define('THUMBNAIL_FONT', '/home/you/fonts/MyFont-Bold.ttf');

// ---------------------------------------------------------------- logging

// true = log every run, including routine "offline" checks and handovers (useful while setting up).
define('DEBUG', false);

// A log larger than this (MB) becomes recorder.log.1 (one old copy is kept) and a new log starts.
define('LOG_MAX_MB', 5);
