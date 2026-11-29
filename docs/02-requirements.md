# 2. Requirements

What Stream Recorder must do, as of 2.2. Each item has a way to check it. New features add an item here before they're built for a release (experiments don't need one).

Priority: **M** must, **S** should, **C** could.

## Functional

| ID | Requirement | Acceptance | P |
|---|---|---|---|
| FR-1 | Record a switched-on streamer's live stream on Twitch, Kick or YouTube Live, video and chat, without manual action. | A stream that starts is recorded within ~1 minute; the log says "Run started - channel is LIVE". | M |
| FR-2 | Keep recording across host-stopped processes. | A recording made of many cron runs has no gaps from hand-overs (gaps = 0 in the end-of-stream summary). | M |
| FR-3 | A new recording starts at the live point; a stream that started at most `CATCH_UP_MINUTES` ago is recorded from its beginning. | The video's start matches the live picture at switch-on; chat lines fall inside the video. | M |
| FR-4 | Convert finished recordings to MP4 without re-encoding, paced below the host's IO limit. | `video.mp4` appears with the recorded length; the IO graph stays under the limit line. | M |
| FR-5 | Repair holes in a Twitch recording from the stream's VOD. | Holes listed in `gaps.json` are filled before the MP4 is made. | S |
| FR-6 | YouTube streams that come as separate picture and sound are recorded with both. | The MP4 has a sound track that plays in Chrome and MPC-HC. | M |
| FR-7 | A dashboard behind a login shows streamers, recordings, alerts, status and settings, and lets you switch streamers on and off. | All pages load; switching off ends the recording within seconds. | M |
| FR-8 | Play a recording with chat in sync, in the browser or downloaded to the PC. | Chat lines appear at the moment they were written. | M |
| FR-9 | Search chat, spoken words, summaries, titles and bookmarks of all recordings. | Results within seconds; each opens the player at that moment. | S |
| FR-10 | Delete video by hand or by a per-streamer storage rule, keeping the text. | Text view and search still work after the video is gone. | S |
| FR-11 | Upload recordings, clips and Shorts to YouTube (optional). | The upload resumes after interruptions and ends with a link. | S |
| FR-12 | AI summaries, chapters, thumbnails, clips, questions, check-ins and a weekly digest with the user's Claude key (optional). | Summary appears after a stream; costs shown. | C |
| FR-13 | PC scan: subtitles, translation and spoken moments, run in the browser. | `subtitles.vtt` and `transcript.json` appear; chat translation reports how many were translated. | C |
| FR-14 | Alerts for anything that needs attention (failed conversion or upload, token stopped working, platform refusing, disk low). | An alert with a clear text appears on the dashboard. | M |
| FR-15 | Status of every part, now and over 60 days. | Header pill and Status page reflect a stopped cron within 3 minutes. | S |

## Non-functional

| ID | Requirement | Acceptance | P |
|---|---|---|---|
| NFR-1 | Security: login with a long random key, HTTPS forced, brute-force protection, CSRF tokens, strict content security policy; tokens and keys stored encrypted with a passphrase that isn't stored next to them. | HTTP tests in CI; secrets check in CI. | M |
| NFR-2 | Privacy: no tracking, no data sent anywhere except to the services the user configures; outgoing requests refuse private network addresses. | Code review; `net_check()` tests. | M |
| NFR-3 | Fits shared hosting: runs from one cron line, no process longer than a few minutes except detached ffmpeg, stays under the disk IO limit. | Runs on the reference host (cPanel, PHP 8.3). | M |
| NFR-4 | Plain language in the dashboard and docs. | Docs and texts reviewed for jargon. | S |
| NFR-5 | Accessibility basics: keyboard use, labels, sufficient contrast. | Manual check per release. | S |
| NFR-6 | Logs explain what happened and what to do. | Each failure in the log names a cause or next step. | S |

## Technical requirements and constraints

- **Server:** PHP 8.3 or newer (CLI for cron and the web server's PHP for the dashboard), extensions curl, openssl, mbstring; `exec()` for full use; ffmpeg for MP4s. Linux or macOS (Windows via WSL).
- **Optional:** GD with FreeType; yt-dlp (the Python `yt-dlp` file) with Python 3.11+ and deno 2.3+ for YouTube video.
- **Browser:** a current Chrome or Edge for the player's PC download, PC scan and built-in translation; other browsers for everything else.
- **No database:** JSON and text files only (ADR 0002).

## Update requirements

| ID | Requirement | Acceptance |
|---|---|---|
| UR-1 | Updating means uploading the new files over the old ones; it's safe while recording. | Upgrade test in CI. |
| UR-2 | Settings in an old `config.php` keep working; new settings have defaults. | Upgrade test with an old config. |
| UR-3 | Stored data (streamers, recording state, meta, queues, settings) carries a format version and is migrated by ordered, repeatable steps, after a backup. | Migration tests; upgrade test from the previous release's data. |
| UR-4 | Old data formats stay readable for at least one MAJOR version. | Upgrade test. |
| UR-5 | Recordings never change format; text, chat and video from older versions keep working. | Upgrade test opens an old recording in the text view and player. |
| UR-6 | Runtime versions are dropped deliberately and announced one release ahead (see the support matrix in [MAINTENANCE.md](MAINTENANCE.md)). | Release notes. |
| UR-7 | The dashboard tells the user when a newer release exists, without sending anything about them. | Update notice. |
