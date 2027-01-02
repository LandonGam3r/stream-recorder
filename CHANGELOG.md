# Changelog

All notable changes to Stream Recorder™. Dates are release dates; versions follow [semantic versioning](https://semver.org/).

## [2.4.1] - 2027-01-02

### Added
- **Load log:** one line a minute for about two weeks with the average and highest disk use, what caused it and how long a job was held back. The Disk IO card shows the highest 5 seconds of the last day, how many minutes went over the limit, and the download link.
- **Claude Sonnet 5.6** takes the place of Sonnet 5.5 for the AI tools, at the same price. If you had chosen Sonnet 5.5, you get 5.6 by itself.

### Fixed
- **A few chat messages were missing.** The recorder changes to a fresh run about once a minute. The new run said it was ready before the chat room had let it in, so anything said in that moment was lost. It now waits for the room's confirmation. Messages that arrive right before a connection closes are no longer thrown away, and a lost connection is restored at once instead of after up to 30 seconds.
- **Gap repair failed on VODs in Twitch's newer format.** Their pieces need a header that was left out, so every hole ended as "cutting failed". Fills now also get the format and time scale of the recording they go into, without which the whole MP4 could be damaged.
- **Gap repair gave up on a VOD that wasn't complete yet,** and on muted parts of a VOD. Both now work, and the log gives the exact reason when a hole can't be filled, also when the VOD itself starts later than the hole.
- **The AI summary could wait hours for another recording's conversion or sound job** before it took its pictures, a job of about a minute. It no longer waits.
- **No YouTube thumbnail when the AI summary took long.** The thumbnail is now set afterwards when the video was uploaded first. Time the summary spends waiting for another job no longer counts towards the 2 hours the upload waits for it (6 hours at most).
- **Moments listed twice.** A raid, gift or title change that one of your rules also finds, and a message that several rules find, are now one line with the rules' labels in front.

## [2.4.0] - 2026-12-22

### Added
- **Quality per streamer, up to 1440p and 4K.** Choose it on the streamer's Settings tab, with a default in Settings > Recording. *Best, including 1440p and 4K* asks Twitch for its newer formats (HEVC), the only way it gives more than 1080p. The player tells you when a browser can't show such a recording.
- **Clips tab** on every streamer's page: Claude's picks, live clips, and what was cut and uploaded, in one place ([docs/clips.md](docs/clips.md)).
- **Live clips on Twitch** (off by default, per streamer): a chat burst, your words, a raid, gift subs, a big cheer or a viewer jump can become a clip while the stream is live, plus a **Clip now** button. Claude looks at the chat and a fresh picture first and writes the title; after the stream the summary says which ones are worth keeping. Needs your own free Twitch app and one approval.
- **Shorts with their own title and thumbnail.** Rename a clip before making or uploading it. Claude picks the best picture from the Short and the title goes on it; it is set on YouTube once the video has been processed.
- **Automatic Shorts:** the best 1 to 5 clips after every stream, uploaded if you like.
- **Ask Claude about every stream,** on the Search page, with links to the moments. A question without an answer can look in every new stream; an alert leads to the moment when it finds one.
- **Alert when a recording starts** (can be switched off). Alerts about a moment, a clip or a streamer now lead there.
- **Disk budget:** with your host's limit filled in, all heavy work together stays under 85% of it. One job at a time, a conversion speed that fits the recording, and jobs that step back within seconds when a recording or the website needs the room.
- **Phones:** one short header row and a floating bar with the pages that hides while you scroll down, larger buttons, settings that fit, and a player that puts picture, controls and chat below each other (the chat used to cover the picture).
- PHP 8.6 is supported and tested.

### Changed
- **Moments:** no more limit of 50 hits per rule. A rule can list every hit instead of one per minute, and *Show these in the recording* refreshes the moments of an older recording. The YouTube description stays short.
- The face cam box moved from the Settings tab to the Clips tab.
- `QUALITY` in `config.php` counts until you choose a quality on the dashboard. It stops working in version 3.
- Without an `IO_LIMIT_MB` or a limit on the dashboard, nothing changes in how fast jobs run. With one, conversions of streams with a high bitrate can take longer than before, on purpose.

### Fixed
- **Clips: the face cam and upload choices jumped back, and the button didn't react.** The page rebuilt the row every 10 seconds and at the moment you clicked. Choices are now remembered and nothing is rebuilt under a press, anywhere on the dashboard.

## [2.3.5] - 2026-12-21

### Fixed
- **Gap repair filled nothing when the start of the stream was missing.** Twitch dates the VOD a few seconds after the stream's official start (22:27:59 vs 22:27:54), so a hole beginning at the stream's start looked like it was before the VOD and was skipped without a word ("0 of 1 hole(s) filled"). A hole that begins up to a minute before the VOD is now filled from the VOD's first second.
- **"Could not open the VOD (subscribers only?)" after a single try.** Right after a long stream Twitch may still be finishing the VOD. Opening it is now tried again every 5 minutes for up to an hour, and the log says what actually failed (no access token, or Twitch's HTTP answer) instead of guessing.

### Changed
- The log has one line per hole with its outcome ("start of the stream, 13 s: filled" or the reason), and a late start is described as "start missed (13 s)" rather than "ad breaks, drops", in the log and in the stream's summary.

## [2.3.4] - 2026-12-18

### Fixed
- **Windows Explorer crashed on recordings fixed with 2.3.3's Fix MP4** (right-click, or after opening one in MPC-HC). The tool left the file labelled as fragmented (`iso5`/`iso6`) and kept tens of thousands of unused blocks at the top level; Windows' file reader trusted the label. Fix MP4 now gives the file exactly the layout of a normal MP4 written by ffmpeg: one data block, the index at the end, a normal label, its tables in ffmpeg's order (and byte for byte the same). Files fixed by the 2.3.3 version are put back and fixed again automatically. Only `pc-tools/fix-mp4` changed (and the version number).

## [2.3.3] - 2026-12-18

### Fixed
- **Recordings opened slowly in MPC-HC and VLC, played only partly, or showed a wrong length in the Windows player.** The recorder wrote every recording as a *fragmented* MP4 (`CONVERT_FRAGMENTED`): thousands of small blocks without an overall index, and a header saying the video is 0 seconds long. Browsers don't mind; desktop players do. Recordings are now normal MP4s whenever ffmpeg's estimated memory fits the new `CONVERT_MEMORY_MB` (default 1000 MB: a normal MP4 needs about 30 MB per half hour at 60 fps). Only very long streams stay fragmented, now in larger blocks. The log says which type each conversion makes ([configuration.md](docs/configuration.md)).
- **Live check-ins (and other AI answers) stopped mid-sentence.** Current Claude models think before they answer, and that thinking counts towards the answer's room, which for check-ins was only 300 tokens. Every request now has room for both (only what's used is paid for), and an answer that still runs out ends at its last whole sentence.

### Added
- **`pc-tools/fix-mp4`:** gives recordings you already downloaded a normal index, in place: drag a folder onto `Fix MP4.bat`. Only the small block headers are read and one index is added; the video isn't copied, so it takes seconds to minutes, and `--undo` puts a file back exactly as it was ([PC tools](pc-tools/README.md)).

### Updating from 2.3.2
Upload `server/record.php`, `server/ai.php`, `server/summary.php`, `server/config.example.php` and `dashboard/index.php`, and copy the `pc-tools/fix-mp4` folder to your PC. Your `config.php` keeps working: `CONVERT_FRAGMENTED` `true` now means "decide per recording". Set `CONVERT_MEMORY_MB` there if your host's memory limit is far from 3 GB.

## [2.3.2] - 2026-12-03

### Fixed
- **Twitch recordings in the new MP4 piece format didn't convert.** Twitch now serves some channels as MP4 pieces instead of MPEG-TS. Newer ffmpeg versions measure such a part's length as its end time on the stream's clock, so every next part was placed hours too late: the conversion crawled on for hours, filled its log with "pts has no value", and was stopped by the host three times. The recorder now tells ffmpeg each part's real length.
- **A conversion whose position runs far past the recording's length is stopped** within a minute, with the reason in the log, instead of running for hours.
- Updating: upload `server/record.php` and `dashboard/index.php`. For a recording whose conversion gave up, put an empty `convert-again.txt` in its folder; the next cron run converts it again.

## [2.3.1] - 2026-12-02

### Fixed
- The header scrolled away with the page instead of staying at the top (since 2.3.0). Updating: upload `dashboard/index.php` (and, to keep the versions equal, `server/record.php`).

## [2.3.0] - 2026-12-02

The dashboard tells you more at a glance: what's running, what just happened, and this week's digest. Updating from 2.2: upload both folders; nothing new to add. The first cron run updates the stored data to format 2 (live check-ins setting), with a backup in `recordings/.backup-1-2/`.

### Added
- **What's running, in the header:** on every page but Home, a pill in the middle shows the conversion or YouTube upload that's running now (how far, time left, how many more), with a progress line along the bottom of the header ([dashboard.md](docs/dashboard.md#pages)).
- **New alerts, in the header:** on every page, a yellow part joins the status pill, says *New alert*, then widens and scrolls the alert's text once.
- **Weekly digest on Home:** for a week after it's written, the newest digest's headline, first lines and streamers, with *Read the digest*.

### Changed
- **Live check-ins** have three choices: *only while the dashboard is open* (the new default: Claude is only asked while someone can read them), *always*, or *off*. After the update, check-ins that were on become *only while the dashboard is open*; off stays off ([ai-summary.md](docs/ai-summary.md)).
- **Alerts stand out:** on Home and on the Alerts page (now in the same style), new alerts are tinted and bold with a count and a purple edge; the rest is dimmed until *Mark as read*.
- The weekly digest's alert names the week and the headline ("Weekly digest ready (2026-W48): Reactor floods, a new base and a record raid") and opens the digest.

### Fixed
- Notices at the top of the page (versions differ, setup) had no space between them.
- The Guides showed the previous version's screenshots after an update (the browser kept them for a day); picture addresses now carry the version.

## [2.2.0] - 2026-11-29

Built to last: updates that look after your data, and checks that notice when something changes. **Needs PHP 8.3 or newer** (it was 8.0): look at Settings → Setup check → *Cron PHP* before updating. Updating from 2.1: upload both folders; `server/migrate.php` is new.

### Changed
- **PHP 8.3 or newer** for the recorder and the dashboard. PHP 8.0 to 8.2 no longer get security fixes (8.2's end in December 2026). An older cron PHP now stops with a clear message in `cron_output.txt`, and Setup check names the PHP to use ([MAINTENANCE.md](docs/MAINTENANCE.md#support-matrix)).
- The **PC summary tool** needs Python 3.11 or newer, and installs fixed, tested versions of its packages (yt-dlp stays the newest, because it follows YouTube's and Twitch's changes).

### Added
- **Your data updates itself safely.** What the recorder stores (streamer list, state, queues, settings) has a format number now. After an update, the first cron run backs it up to `recordings/.backup-<from>-<to>/` and brings it up to date, before any recording starts. If that ever goes wrong, recording goes on with the data as it was and you get an alert. Setup check shows the format; `php record.php --migrate` does it by hand ([MAINTENANCE.md](docs/MAINTENANCE.md#how-the-app-updates-itself), [rolling back](docs/MAINTENANCE.md#rolling-back)).
- `php record.php --service-check`: tests Twitch (a live stream down to a piece of video), Kick, YouTube, viewer counts and emotes from your server, and tells *refused this server* apart from **broken** ([troubleshooting](docs/troubleshooting.md)).
- Release zips come with a **SHA-256 checksum** (in the notes and as a `.sha256` file), so you can check a download before installing.
- For the project: plan, requirements and design documents with decision records ([docs/](docs/01-plan.md)), a maintenance guide, tests on PHP 8.3, 8.4 and 8.5, static analysis (PHPStan), an upgrade test from 2.1's data, Dependabot, and a weekly check against the real services that opens an issue when one changes.

### Fixed
- Twitch playlists with a relative address for the chosen quality are now followed (Twitch gives full addresses today).
- Small cleanups found by static analysis (no change in behaviour).

## [2.1.0] - 2026-11-29

A new look: the dashboard is now made of pages, with a status page and pictures of your streamers. Updating from 2.0: upload both folders; `server/home.php` is new.

### Added
- **Pages** instead of one long page: Home, Streamers, a page per streamer (tabs Recordings, Settings, Log), Search, Alerts, Status and Settings (AI, YouTube, Setup check, Account). Each has its own address, so back and bookmarks work ([dashboard.md](docs/dashboard.md#pages)).
- **Home** with a greeting, the tiles, big buttons, who's live now, the newest alerts and Disk IO.
- **Streamer pictures and banners** from Twitch, Kick and YouTube, refreshed once a day.
- **Preview pictures** of recordings (a frame from the video) in the recordings list.
- **Status page:** each part of the recorder now and over the last 60 days, with incidents from the alerts ([dashboard.md](docs/dashboard.md#status)).
- **Face cam Shorts:** a Short can put the streamer's face cam on top and the game below. Claude finds the face cam once per streamer from one picture; you can draw it yourself on the streamer's Settings tab ([dashboard.md](docs/dashboard.md#face-cam-for-shorts)).
- Footer with the copyright line and the back-to-top button on the right.
- **Status in the header:** *All Systems Operational*, or yellow/red with what has trouble; click it for the status page. It replaces the Twitch token and cron chips.
- **Weekly digest:** *This week so far*, and a line that says when Claude is writing a digest and what came of it (a week without recordings used to give no answer at all).

### Changed
- Less common actions of a recording (delete, keep video, scan, upload …) are under a **⋯** button; Play and Text stay visible.
- Setup check is a settings page instead of a pop-up.
- The menu is on the right and includes **Guides** and **Log out**; Log out asks first.
- Home: *Live now* only shows while someone is live, across the whole width; the alerts sit next to Disk IO.
- Refreshing every 10 seconds no longer moves the page or closes an alert's details.

### Fixed
- **YouTube recordings without sound.** YouTube also lists picture-only versions of a live stream, and the recorder picked the sharpest one. It now picks the best version with sound. Streams that YouTube only sends as separate picture and sound are recorded with both: each few-second piece is joined by ffmpeg while recording, lined up at the piece's start (YouTube's sound pieces restart their clock at 0, which at first made the MP4 conversion flood its log). Plain AAC sound is preferred over YouTube's low-rate HE-AAC, and the first piece of every recording is checked: sound that doesn't decode cleanly gets its description back (or is re-encoded), so a recording never ends up with sound no player can read. `php record.php --repair-sound <streamer>/<recording>` repairs a recording made by a 2.1 test build ([troubleshooting.md](docs/troubleshooting.md)). The PC scan of an older recording without sound now says plainly that there is nothing to scan.
- **Chat translation stopped after a long scan.** On a 75-minute scan of a Russian stream, only 2 of about 100 chat messages were translated. When Chrome's translator fails, the scan page now makes a fresh one and tries again, and the outcome (how many were translated, and why not) is saved with the translation (`chat_translation.<language>.json`). To translate the chat of a scanned recording again, start the scan again with *also translate the chat* ticked: the speech is reused, only the chat is translated.
- **YouTube recordings started 15–40 minutes behind the live stream.** The recorder began at the oldest piece YouTube still offered and never caught up, so the video didn't show what you watched and the chat came after the video's end. A recording now starts at the live point; a stream that started at most `CATCH_UP_MINUTES` (5) minutes ago is still recorded from its beginning.
- **YouTube streamer names were the stream's title** (the live page's title), so alerts said "🔴LIVE | … streamed: 🔴LIVE | …". The channel's own name is used now.
- **Recordings switched on during a long stream all got the stream's start as their name and date** (e.g. 01:12 for every recording of a broadcast that began at 01:12), so a new one could take a deleted one's name and overwrite your downloaded copy. Such recordings are now named and dated after their own start; the end-of-stream summary adds "Recorded from".
- **The log lists the qualities YouTube offers** (as HLS, the kind the recorder records), e.g. "YouTube offers 144p, …, 1080p60 - recording 1080p60". 1440p and 4K that YouTube only shows in the browser (DASH) can't be recorded yet.
- **YouTube chat** is read from "Live chat" (all messages) instead of YouTube's default "Top chat", which leaves part of them out. The log says when the chat is connected.
- **Stream length** in the end-of-stream summary showed at most 24 hours (a 24/7 stream running for weeks said "01:15:47").
- **YouTube viewer counts** were never read; they are now ("1,234 watching now" on the live page), every minute like Twitch and Kick.
- **Home: the alerts card** shows what happened and the streamer on top, the title on one line below, and the time in its own column. The log names the YouTube quality it records (e.g. 1080p60) instead of "source".
- **A conversion log could grow by megabytes a minute** when ffmpeg repeats a warning on every packet. Past 2 MB the recorder now keeps only its start and its newest lines.
- **yt-dlp could trigger a host's security warning.** The recommended `yt-dlp_linux` file unpacks itself and runs from a folder in your account every time it starts, which a host's security scanner reported as a suspicious process. The recorder now runs the plain `yt-dlp` file with the server's Python instead (found by itself, or `YTDLP_PYTHON`), Setup check marks `yt-dlp_linux` red with what to do, and `YTDLP = false` switches yt-dlp off entirely. If yt-dlp ever hangs, it is stopped after 90 seconds on more servers.
- **Catching up a long backlog froze the dashboard status.** YouTube can offer the last 40 minutes or more of a stream. The first run downloaded all of it in one go: meanwhile the streamer showed *No sign of life*, the next runs couldn't take over, chat wasn't read and switching off took minutes. The backlog is now fetched in short bursts in between all of that.
- **Twitch profile pictures and banners** didn't load (the answer was read one level too deep). Streamers without a picture are tried again right away after updating.

## [2.0.0] - 2026-11-28

The biggest update so far: more platforms, everything searchable, and much more from the AI summary. Updating from 1.x: upload both folders as usual; the new files are listed in [install-webserver.md](docs/install-webserver.md#updating). Your streamers, recordings, settings and keys stay as they are.

### Added
- **Kick and YouTube Live.** Type a channel name: the dashboard looks it up on Twitch, Kick and YouTube and lets you pick (links work too). Video and chat (with subs, raids, Super Chats and memberships) are recorded, and everything after works the same as for Twitch. Kick chat uses Kick's current chat service (Centrifugo). YouTube video comes through yt-dlp when it's in `bin/`; when YouTube refuses the video, the chat is still recorded. **Test Kick / YouTube access** in Setup check tests the whole way down to a piece of video ([platforms.md](docs/platforms.md)).
- **Gap repair.** Holes in a Twitch recording (ad breaks you were shown, missed pieces, a late start of up to 10 minutes) are filled from the stream's VOD before the MP4 is made (`GAP_REPAIR`).
- **Search all recordings.** Chat, spoken words, summaries, titles and bookmarks of every recording at once, by text or by user, with the lines around each hit and a link to the moment.
- **Text view.** A readable page per recording with the summary, spoken words, chat and moments, an activity graph and search within; it opens instantly, also for long streams.
- **Player:**
  - an activity strip with chat activity, viewers and moment dots above the seek bar;
  - a **Moments** list (★ or B) with title changes, raids, gift subs, chat bursts, the most viewers, what your YouTube moments rules found, and your bookmarks;
  - **bookmarks** with a note, saved on the server, shown on every device and found by search;
  - **chat on the video**, off / full screen only / always, which you can drag and resize;
  - optional **emote pictures** from Twitch, Kick, YouTube, 7TV, BTTV and FFZ (off by default).
- **Viewer counts** every minute while recording (`viewers.txt`).
- **Storage rules per streamer:** delete old video after a number of days, or keep only the newest few. Chat, spoken words and the summary stay, so old streams remain readable and searchable. **Keep video** protects a recording; **Video only** deletes just the video by hand.
- **AI extras with Claude** (switch them on on the AI card):
  - **YouTube chapters** from the summary at the top of the description; the upload waits for the summary (at most 2 hours).
  - **Thumbnail:** Claude picks the best picture and a few words, the server puts the words on it and sets it on YouTube.
  - **Clips:** the best 15–60 second moments listed under the summary. Cut them on the server, or as vertical **Shorts**, and upload them to YouTube.
  - **Ask Claude** about a stream in its text view.
  - **Live check-ins:** every 30 minutes a few sentences on a live stream, from the chat.
  - **Weekly digest** of last week's streams, every Monday.
- **Guides** in the header: the documentation, readable inside the dashboard (fetched from GitHub for your version, kept a day).
- **Setup check** in the header: PHP, cron, `exec()`, ffmpeg, GD and font, `REC_KEY`, HTTPS and the optional parts, with the exact cron line for your folders.
- **First-run page:** before the recorder has run, the dashboard shows the cron line to add, with a new random `REC_KEY` made in your browser.
- **Update notice:** once a day the dashboard asks GitHub whether a newer release is out (`UPDATE_CHECK`), and warns when the dashboard and recorder folders are at different versions.
- **Docker:** an optional container with the recorder, the dashboard, ffmpeg and fonts ([docker/README.md](docker/README.md)).
- **Tests:** automated checks of the server code, the dashboard's pages and the PC summary tool run on every change.

### Changed
- The recorder is split into a few files next to `record.php` (`platforms.php`, `archive.php`, `streamdata.php`, `gaps.php`, `ai.php`); upload them all.
- A summary that ends up without pictures (a very short stream) no longer waits forever.
- A recording can't be deleted while a clip is being cut or a gap repair runs.
- Fragmented-MP4 (CMAF) playlists are recorded correctly (their init segment starts every part).
- A conversion that fails because one part can't be read sets that part aside (renamed, not deleted) and converts the rest.
- Kick and YouTube recordings no longer split into `_part` folders when the site briefly reports the stream offline.
- No AI summary for a recording with less than a minute of video.
- yt-dlp gets a temporary folder of its own (shared hosts often don't allow running programs from /tmp).
- The first live check-in comes ~15 minutes after recording began (not after the stream began).
- A new `secret/token_setup.txt` is taken in within a minute (it used to wait for the hourly token check).
- Setup check: a REC_KEY that works is never marked as a problem, and stored keys that the current REC_KEY can't unlock are listed (with an alert).
- Requests to addresses that come from outside (video links, emote pictures, redirects) are checked so they can never reach your own server or home network, and are capped at 128 MB.

## [1.8.6] - 2026-11-27

### Fixed
- **Summary tool: older NVIDIA cards.** Cards that offer only float32 (roughly older than the GTX 10 series) fail in the speech engine with "invalid device ordinal". The tool now recognises them, says so once and goes straight to the processor, instead of trying the card and suggesting libraries that can't help. `--gpu-check` explains the same.

## [1.8.5] - 2026-11-27

### Fixed
- **Summary tool: the graphics card was still not used after installing NVIDIA's libraries.**
  - **Loading:** the tool now loads the libraries straight from where pip put them, by their full path, instead of relying on how Windows searches for them. It also looks in every place this Python installs packages.
  - **Same Python:** `Summarize.bat` offers to install the libraries itself when it sees an NVIDIA card, with the same Python the tool runs on. Libraries installed for another Python on the same PC were never seen.
  - **Why not:** when the card can't be used, the tool shows the full reason, which Python it runs on and which NVIDIA libraries it found. `Summarize.bat --gpu-check` tests the card on its own in under a minute.

## [1.8.4] - 2026-11-27

### Fixed
- **Summary tool: "Speech recognition failed: Library cublas64_12.dll is not found".**
  - **Cause:** the graphics-card check only loaded the model and never made it work, so missing NVIDIA libraries showed up only during the real work.
  - **Fix:** the check now has the card recognise a short piece of sound. If the card isn't usable, or stops working halfway, the tool continues on the processor from where it was, and explains how to install the libraries (`pip install nvidia-cublas-cu12 "nvidia-cudnn-cu12==9.*"`).
  - **Libraries found automatically:** libraries installed that way are found by the tool without a separate CUDA install.

## [1.8.3] - 2026-11-27

### Fixed
- **Summary tool: "Speech recognition failed: open() got an unexpected keyword argument 'metadata_errors'".**
  - **Cause:** the newest PyAV dropped an option that faster-whisper still uses to read the sound.
  - **Fix:** the tool now reads the sound itself, in 10-minute pieces. It uses far less memory on long streams, and a stopped run continues from the last finished piece.
- **Summary tool: graphics card not used.** When the card can't do float16 (common on older cards), the tool now tries the formats it does support (int8, float32) before falling back to the processor.
- **Summary tool: Twitch chat "failed integrity check".** The chat is now fetched page by page by position in the video, like Twitch's own player, instead of with cursors, which trigger Twitch's check. If Twitch still refuses, the summary goes ahead without chat, as before.
- **Summary tool:** Hugging Face's warnings during the model download (symlinks on Windows, no login) are hidden.

## [1.8.2] - 2026-11-27

### Fixed
- **Summary tool: YouTube links failed with "Requested format is not available".**
  - **Cause:** the tool asked for one file with picture and sound, which YouTube often doesn't offer anymore. yt-dlp also needs the program Deno (and its yt-dlp-ejs part) for most YouTube formats.
  - **Formats:** with ffmpeg, picture and sound are joined into one video. Without it, they're downloaded separately.
  - **Failed video download:** the summary goes ahead with the captions and chat, without pictures, and the tool explains how to fix it. It only stops when there are neither captions nor sound.
  - **Setup:** `yt-dlp[default]` is installed (with yt-dlp-ejs), and `Summarize.bat` offers once to install Deno and ffmpeg with winget.
  - **Other errors:** a link that can't be read gives a short message instead of a long error.

### Changed
- **Scan page:** the *let Claude write a summary* tick box from 1.8.1 is gone again. With an API key, Claude makes summaries automatically after each stream (AI summaries card) or with **Summarize** at a recording; without a key the scan page still offers Chrome's free summary. The layout fixes stay.

## [1.8.1] - 2026-11-27

### Added
- **Scan page: let Claude write the summary after the scan.** With a Claude API key on the dashboard, the tick box now reads *also let Claude write a summary afterwards*. When the scan is done, your server's Claude writes the summary with what was said, and it appears at the recording a few minutes later. It's ticked unless the stream already has a summary. Without a key it's still Chrome's free built-in AI.

### Fixed
- **Scan page layout:** with an API key set, the summary tick box showed up without its label and pushed the rest of the settings out of line. Its text also no longer wraps under the tick box.
- **Scan page on phones:** the settings no longer run off the screen.

## [1.8.0] - 2026-11-26

### Added
- **AI summary of any YouTube or Twitch link, or a recording folder, on your PC** (`pc-tools/summarize`, double-click `Summarize.bat`). It's the same kind of summary as on the dashboard, in English, saved as `ai_summary.md`.
  - **What was said:** YouTube's captions when there are any, otherwise recognised on your PC with faster-whisper (graphics card with CUDA when available; resumes if stopped). A scanned folder's `transcript.json` is used as it is.
  - **Chat:** YouTube's chat replay, the Twitch VOD's chat, or `chat.txt`.
  - **Also:** chapters/categories, and a picture every few minutes from a low-quality download.
  - **Claude (default):** the API key is asked once and kept in Windows Credential Manager (macOS Keychain). About 1 cent per few hours of stream with Claude Haiku 5.5; the cost is shown.
  - **Free:** `--free` (or choice 2) prepares the folder for the scan page, where Chrome's built-in AI writes the summary.
  - **Folders for links** are in the recorder's format (`chat.txt`, `meta.json`, `transcript.json`), so the player and the scan page open them too.
- **Scan page:** a folder that already has `transcript.json` offers **Write summary** right away, without scanning again.

### Changed
- **`pc-tools` has one folder per tool:**
  - `player/`
  - `scan/`
  - `summarize/`
  - `youtube-uploader/`

  The YouTube uploader moves its sign-ins and settings from the old place into its own folder on its first start.

## [1.7.1] - 2026-11-26

### Changed
- **The player's download shows where the time goes:**
  - **Speed:** over the last 30 seconds next to the average (the average alone hid dips).
  - **Server:** how long your server takes per request.
  - **Retries:** how many requests failed and were retried, with the last error.
- **Under the speed cap, 4 requests are in flight instead of 2**, so a server that answers slowly can still reach the cap. The cap itself still limits the rate.

## [1.7.0] - 2026-11-26

### Added
- **Subtitle style in the player.** Drag the subtitles anywhere on the picture and drag their corner to resize them. **Aa** sets the size, font, text colour, outline (thin, thick, shadow) and background (none, per line or box, with colour and opacity). Remembered per browser, works in full screen. The player now draws the subtitles itself instead of the browser.
- **AI summary: Read in a window.** Opens the summary large over the dashboard, with **Download** to save it as a text file.

### Fixed
- **"Download to this PC" got slower and slower on big recordings.**
  - **Cause:** Chrome copies the whole file every time something is added to it. The player saved every 256 MB into `video.mp4`, so at 5 GB each save meant copying 5 GB first, and at 20 GB, 20 GB. Measured: each save took about 4 seconds longer for every GB already downloaded.
  - **Fix:** the video is now saved as separate 256 MB pieces, joined into `video.mp4` once at the end, so the speed stays the same throughout. A download started with an older version continues as usual.
- **A YouTube upload slowed down a PC download of the same server.** Both read big files and share the host's IO limit. The upload now waits while a recording is being downloaded to a PC (it continues by itself afterwards, and the log says so).
- **AI summary cut off on long streams.** Claude could write at most 4,000 tokens, which a detailed summary of a 6-hour stream outgrew. It now may write up to 16,000, with a slightly more compact timeline (about one point per 10–15 minutes). Use **Summarize again** for a summary that was cut off.

## [1.6.1] - 2026-11-26

### Fixed
- **PC scan looked stuck on long recordings.** While a piece is being recognised, the scan page now shows a running clock ("This piece: 3 min 20 s so far"). The time left only appears after a piece finished in the same session, so a scan that continues from an earlier one had no sign of life for minutes.
- **Sound labels in subtitles.** Labels like "(upbeat music)", "(laughs)" or "*Applaus*" are now removed, not only ones starting with "music". With word timing a label could also be split over two lines ("(upbeat" … "music)"); those words are left out too.

## [1.6.0] - 2026-11-26

### Added
- **AI summary of a stream** ([docs/ai-summary.md](docs/ai-summary.md)): a written overview to catch up on a missed stream. It has a headline, a short overview, a timeline, highlights, the chat's mood, and announcements. On the dashboard, **Summary** at a recording opens it; every time in it opens the player at that point.
  - **Claude (default):** the server sends what the streamer said (from the PC scan), the chat, categories, moments and a picture every few minutes to Anthropic's Message Batches API (half price; result within minutes), and collects the result on a later cron run.
    - **Cost:** well under 1 cent per stream with Claude Haiku 5.5; Claude Sonnet 5.5 is optional. The cost is shown per summary, and in total on the card.
    - **Automatic:** after each stream (after the MP4 conversion and your PC-scan choice), or by hand with **Summarize**.
  - **Free on your PC:** without an API key, the scan page writes the summary with Chrome's built-in AI (Chrome/Edge 138+), in 10-minute parts and without pictures. The stand-alone `pc-tools/scan.html` writes `ai_summary.md` into the folder.
  - **AI summaries card:**
    - **Key:** paste the API key; it's stored encrypted by the next cron run, like the Twitch token, and checked daily.
    - **Settings:** model, automatic on/off, pictures on/off.
    - **Help:** step-by-step setup, cost and privacy notes.
- **Player:** opening it with `#t=<seconds>` starts at that point (used by the summary's times).
- **Footer** on the dashboard with © year and a ↑ back-to-the-top button.

### Changed
- **The dashboard header stays at the top while scrolling.** On phones it's compact, about two short rows.
- **The secrets check in the GitHub workflow** also looks for Anthropic API keys.
- **pc-tools/README.md:** the uploader takes the description from `meta.json` (`summary.txt` hasn't been used since 1.5.0).

## [1.5.1] - 2026-11-26

### Fixed
- **PC scan failed to load the speech model** ("no available backend found … Failed to fetch dynamically imported module …/ort-wasm-simd-threaded.jsep.mjs"). The speech engine treats a file location as a folder and dropped the `?lib=` of the server copy introduced in 1.5.0. It now gets each file's full address. The checksum lock still applies.
- **Player: "Download to this PC, then play" could hang without a message** when Chrome couldn't use the saved download folder (moved, renamed, or access not confirmed after a restart). It now says what's wrong and asks you to pick the folder again with *Change folder*. While Chrome waits for you to allow folder access, the player says so. A recording that's already on the PC is still not downloaded again; only the small files (chat, subtitles, translations, text version) are refreshed.
- **Phone layout:**
  - **Recordings list:** a recording's status and buttons now go under its title instead of squeezing the title to one letter per line.
  - **YouTube moments card:** a long recording title in the test picker no longer makes the card wider than the screen.
- **Browser console:** removed `bluetooth` from the Permissions-Policy header, which Chrome flagged as unrecognised.

## [1.5.0] - 2026-11-25

Security and reliability release, from a full review of the application ([docs/security.md](docs/security.md)).

### Added
- **Disk guard.** Recording pauses when free space (disk or hosting quota) drops below `MIN_FREE_GB` (default 5 GB) and continues by itself when there is room again. An alert warns at twice that value. A long or non-stop stream can no longer fill the hosting account, which would also break your website and email.
- **Length cap.** `MAX_RECORDING_HOURS` (default 0 = off) stops recording a stream after that many hours.
- **Log rotation.** A log larger than `LOG_MAX_MB` (default 5) becomes `recorder.log.1` (one old copy kept); the dashboard links the *older part*.
- **Log out and Log out everywhere** on the dashboard. The login cookie now carries its issue time and a session generation: the server rejects it after `COOKIE_DAYS`, and *Log out everywhere* ends every login at once.
- **Delete the plain-text key copy** from the dashboard once you've saved the key; only its hash remains.
- **Warning when the recorder folder is inside the website folder**, from the recorder (alert) and the dashboard (red notice). `.htaccess` only protects on Apache/LiteSpeed.
- **Word-level subtitle timing.** The PC scan uses speech models with word timing, so each subtitle appears when it's spoken. Lines break at pauses, sentence ends or about two lines of text. The plain models are the fallback.
- **`SECURITY.md`** with how to report a problem privately.
- **Secrets check** in the GitHub workflow: fails if a key, token or personal `config.php` is ever committed.

### Changed
- **The PC scan's speech library is pinned.**
  - **Where it comes from:** your server downloads it once from jsDelivr, records each file's checksum and serves this frozen copy.
  - **Checksums:** the page declares them in an import map, so the browser refuses a file that differs.
  - **Result:** the scan page loads no code from other sites, and jsDelivr is gone from its security policy.
  - **Its own key:** the scan page no longer receives the dashboard's action token. It gets a key that only works for that one recording's scan steps, for 24 hours.
- **The YouTube description is public-safe:** title, categories (with times), date, length and moments only. It used to include the internal summary with the server folder path, which shows the hosting username. This applies to the server and the PC uploader.
- **Links in YouTube moments** (from chat messages) become "[link]". `MOMENTS_QUOTE_CHAT = false` shows only the writer's name.
- **Only the app's own scripts run:**
  - **Nonce:** every page gets a random nonce per load instead of allowing any inline script.
  - **New headers:** `Permissions-Policy`, `Cross-Origin-Opener-Policy`, `Cross-Origin-Resource-Policy`.
  - **Error display:** PHP errors are never shown on a page.
- **Server downloads** use https only, and requests carrying the Twitch or Google token never follow redirects.
- **Text from Twitch is cleaned on arrival.** Control characters and invisible text-direction characters are removed from titles, categories, names and chat. Alert colours are set by the recorder, never by words in a title.
- **Checked IDs:** the stream number in folder names (digits only) and YouTube's video ID.
- **Browser cache:** chat, subtitles and texts are never stored in it; video only briefly.
- **`record.php` refuses web requests before writing anything.**
- **`HOST=0.0.0.0 ./start-local.sh`** warns that the dashboard is then plain HTTP on your network and asks first.
- **GitHub workflow:** read-only token; actions pinned to exact commits.

### Fixed
- **Chat translation translated almost nothing.**
  - **Cause:** it relied on Chrome's language detector to recognise each message. Twitch chat is short slang with emotes, which it rarely recognises, so 1.4.0 still translated only a handful of messages per stream.
  - **Fix:** every message is now translated from the streamer's language unless the detector is sure it's another one.
  - **Scan log:** shows how many messages took each path, and any translator errors.
- **Overlong subtitles.**
  - **The problem:** speech recognition stretched lines over music, up to 9 minutes for "[Musik] [Musik] …".
  - **Fix:** sound tags are removed, and each line is on screen as long as it takes to read (1.5–7 s) where the speech is. In two real recordings, 222 lines longer than 12 seconds went to none.
  - **Older scans:** **Scan again** rebuilds their subtitles without redoing the speech recognition.
- **Phone layout.** Long text without spaces (a link in a title) widened the whole dashboard; it now wraps.

## [1.4.0] - 2026-11-25

### Added
- **Readable text version of a scan: `transcript.txt`.** Everything the streamer said and the whole chat, in order, with times in the video and the translation (→) under each line. It's linked as *text version* on the recording's line on the dashboard. The stand-alone scan writes it into the folder; *Download to this PC, then play* takes it along.

### Fixed
- **Chat translation translated hardly anything.** Chat messages are short, so Chrome's language detection is rarely sure about them, and the scan skipped every message it wasn't at least 70% sure of. Now, when the stream's own language is among the likely ones, the message is translated from that language. The scan log also says how many messages were skipped. Scan a recording again to redo its chat; the speech part is reused, so only the chat is translated again.
- **Scan page stretched wider than the window** when speech recognition produced one very long "word" (a glitch on noise or music). Long text now wraps.
- **Speech-recognition glitches are cleaned up:** the same word or phrase repeated over and over is cut to two times plus "…", runs of one repeated character are dropped, and very long lines are cut.

### Changed
- **The player's *Translated* button** shows how many chat messages have a translation, and says so when there are none.
- **The PC player's file picker** also accepts `.vtt` subtitle files.

## [1.3.3] - 2026-11-24

### Changed
- **The scan page says when it's waiting for the speech model.** It used to keep showing "downloading sound" while the model was still loading onto the graphics card. If loading takes over 4 minutes, it explains why and offers *Switch to "Good" and restart* (for *Best*) or *Reload and restart*. It also notes in the log when *Best* needs its full-size 2.7 GB version because the graphics card has no 16-bit support in the browser.

## [1.3.2] - 2026-11-24

### Changed
- **Progress while the server prepares the sound for a PC scan.** The scan page shows how far it is, the time left and the speed cap (e.g. *0:56:00 of 2:40:00 (35%) · ~25 min left · reads at most 4× real time*); the dashboard shows the percentage too. Before, it only said "preparing" for as long as it took.
- **Clearer speech-model status:** after the download it says the model is being loaded onto the graphics card, which takes a while for the large model.
- **Best quality** now states its real download size (1.5–3 GB).
- **"Scan on your PC?" card:** tidier layout with padding, the streamer above the title, a highlighted *Scan on this PC* button, and the YouTube-wait note in colour.

## [1.3.1] - 2026-11-24

### Added
- **Stand-alone PC scan: `pc-tools/scan.html`.** The same scan page, opened from disk: choose a recording folder on your PC, and it reads the sound straight from the MP4 file in the browser (AAC or Opus; normal and fragmented MP4) and writes subtitles, translations and translated chat into that folder for the PC player. For older footage that's not on the server. Resumable per 10-minute piece, like the dashboard version.

### Changed
- **The sound for a PC scan is also prepared while a stream records**, at `CONVERT_SPEED` (half the normal speed) to leave room for the recording. With `CONVERT_SPEED` 0 it still waits until nothing records.
- **The scan page says why it's waiting** (a stream is recording, a conversion is running, or the next cron run), and shows the speech model's download and status on a separate line.

## [1.3.0] - 2026-11-24

### Added
- **PC scan: subtitles, translation and spoken-word moments.** Speech recognition (Whisper) and translation run in Chrome/Edge on your own PC, on its graphics card; the server only prepares the sound ([docs/pc-scan.md](docs/pc-scan.md)).
  - **Asked after each stream:** with the streamer setting *PC scan after each stream: Ask me*, the dashboard asks *Scan on your PC?* when a stream ends. *Skip* uploads as before. Any recording can also be scanned later with its *Scan* button.
  - **Light on the host:** the server cuts only the sound track into 10-minute pieces (about 2 MB each), at twice `CONVERT_SPEED`, while nothing records.
  - **Resumable:** the scan page saves after every piece and continues where it stopped.
  - **Player:** subtitles menu (spoken language or translated) and a *Translated* switch for the chat. *Download to this PC, then play* includes these files.
  - **YouTube:** new moments rule *Streamer says*. A waiting upload holds until the scan is done or skipped (at most `SCAN_WAIT_HOURS`, default 24, without progress), so its title and description can include spoken-word moments.
- **Manual YouTube upload.** A *YouTube* button next to each finished recording uploads it to a chosen account, for streams recorded while the automatic upload was off. Same queue, title, description and moments as the automatic upload; waits for the MP4 conversion when one is pending. *Cancel upload* takes a queued upload out again; *Upload again* for recordings already on YouTube.

### Changed
- A queued upload that hasn't started yet shows as *upload queued* instead of *uploading 0%*.

## [1.2.0] - 2026-11-24

### Added
- **YouTube moments.** Rules on the dashboard scan a recording for specific moments:
  - **Rule types:** a chat message containing a word, a message from a user, a chat burst (at least N messages, optionally with a word, within S seconds), or the category/title containing a word.
  - **When it runs:** right after the stream and again just before the YouTube upload, so new rules also apply to recordings waiting for upload.
  - **What it changes:** matching labels are added to the YouTube title (`Title | Label`, shortened to fit 100 characters). The description gets a *Moments* list with timestamps, which YouTube makes clickable.
  - **Test:** *Test on this recording* shows the resulting title and description first.
  - **Where it's used:** the server upload and the PC uploader. Rules live in `moments.json`, the scanner in `server/moments.php`.
- **Full log per streamer.** *Full log* (without the routine offline lines), *everything* and *download* links on each streamer card. Behind the login like everything else.
- **Download speed cap.** Downloading a recording to your PC in the player is capped at `DOWNLOAD_LIMIT_MB` (default: 80% of `IO_LIMIT_MB`). It uses small evenly-paced pieces, so the server reads at a steady rate instead of in bursts that hit the host's IO limit.
- **Title and category changes are kept** (`meta.json` → `changes`, and in the end-of-stream summary), and can trigger YouTube moments.

### Fixed
- **Empty stream title.** When Twitch reported an empty title/category right at the start of a stream, the recording kept that empty title (and the alert showed a blank title). Every run now takes the latest title and category, logs changes, and alerts fall back to "(no title)".
- **Your Twitch name in the player** was only known after the next hourly token check; it's now fetched within minutes when missing.
- The player's download no longer waits for each group of pieces before starting the next (a steady pipeline instead).

## [1.1.0] - 2026-11-24

### Added
- **Player: chat search.**
  - **Search:** a search bar above the chat (docked and in the pop-out window) finds every message from a user across the whole recording, or every message containing a word (switch *User* / *Message*). Usernames autocomplete.
  - **Results:** each hit shows its timestamp, and clicking it jumps the video there. Matches are marked in the text, and every hit is shown as a tick on the seek bar.
  - **Shortcuts:** *Me* shows your own messages. Escape clears the search.
- **Player: preview pictures on the seek bar.** Hovering the seek bar shows a frame from that moment plus the time, like on YouTube. The pictures are made in the browser from the video file itself (nothing extra on the server) and remembered, so hovering back is instant. Available for recordings opened from your PC or downloaded through the dashboard. When streaming from the server only the time is shown, so no extra video is downloaded from your host.
- **Player: new controls.** Play/pause, ±10 s, mute and volume, playback speed (0.5×-2×), fullscreen, and a seek bar that grows on hover. The controls hide while playing. New keys: K (play/pause), M (mute). Double-click the video for fullscreen.
- **Player: your name highlighted in chat.** Your own messages get a purple marker, and messages mentioning you (with or without @) get a yellow one. When the player is opened from the dashboard, your name comes from the Twitch token. You can also set it by hand with ⚙ in the chat bar (remembered per browser), which also works in the stand-alone PC player.
- **Ad-free check explains itself.** At the start of a stream the log now records:
  - which account Twitch saw;
  - what Twitch reported (`subscriber`, `turbo`, `show_ads`);
  - the result of a second, direct check whether your account is subscribed to the channel (including tier and Prime).

  This tells apart "not subscribed", "subscribed but Twitch still serves ads", and "Twitch didn't recognise the login".
- **Ad-free re-check during a stream.** A "gets ads" decision is checked again every 30 minutes. If you subscribe mid-stream, the recording switches to your account for the rest of the stream, without restarting the video. A re-check that changes nothing isn't logged (unless `DEBUG`).
- The streamer card's *Watching as* shows the reason when your account isn't used: not subscribed, subscribed but Twitch still shows ads, or login not recognised.
- The token check stores your Twitch login name (used for the chat highlight).
- `CHANGELOG.md`.

### Changed
- The player uses its own controls instead of the browser's built-in ones (needed for the previews and search markers).
- Fullscreen now includes the controls.

## [1.0.0] - 2026-11-22

First public release.

- **Recorder:**
  - relay recording that survives hosts stopping long processes;
  - chat over WebSocket;
  - lossless MP4 conversion in the background (fragmented MP4, IO-friendly);
  - optional ad-free recording with your own Twitch token (encrypted);
  - optional resumable YouTube upload;
  - one cron line manages all streamers.
- **Dashboard:**
  - add, switch on/off and remove streamers;
  - alerts instead of email;
  - disk IO graph and server processes;
  - player with chat sync and download-to-PC;
  - deleting recordings;
  - login form, forced HTTPS and Cloudflare-aware brute-force protection.
- **Local mode:** `start-local.sh` for Linux, macOS and WSL.
- **PC tools:** a stand-alone player and a YouTube folder uploader.
- **Documentation** for web servers and local installs, configuration, security and troubleshooting.

[2.1.0]: https://github.com/LandonGam3r/stream-recorder/compare/v2.0.0...v2.1.0
[2.0.0]: https://github.com/LandonGam3r/stream-recorder/compare/v1.8.6...v2.0.0
[1.8.6]: https://github.com/LandonGam3r/stream-recorder/compare/v1.8.5...v1.8.6
[1.8.5]: https://github.com/LandonGam3r/stream-recorder/compare/v1.8.4...v1.8.5
[1.8.4]: https://github.com/LandonGam3r/stream-recorder/compare/v1.8.3...v1.8.4
[1.8.3]: https://github.com/LandonGam3r/stream-recorder/compare/v1.8.2...v1.8.3
[1.8.2]: https://github.com/LandonGam3r/stream-recorder/compare/v1.8.1...v1.8.2
[1.8.1]: https://github.com/LandonGam3r/stream-recorder/compare/v1.8.0...v1.8.1
[1.8.0]: https://github.com/LandonGam3r/stream-recorder/compare/v1.7.1...v1.8.0
[1.7.1]: https://github.com/LandonGam3r/stream-recorder/compare/v1.7.0...v1.7.1
[1.7.0]: https://github.com/LandonGam3r/stream-recorder/compare/v1.6.1...v1.7.0
[1.6.1]: https://github.com/LandonGam3r/stream-recorder/compare/v1.6.0...v1.6.1
[1.6.0]: https://github.com/LandonGam3r/stream-recorder/compare/v1.5.1...v1.6.0
[1.5.1]: https://github.com/LandonGam3r/stream-recorder/compare/v1.5.0...v1.5.1
[1.5.0]: https://github.com/LandonGam3r/stream-recorder/compare/v1.4.0...v1.5.0
[1.4.0]: https://github.com/LandonGam3r/stream-recorder/compare/v1.3.3...v1.4.0
[1.3.3]: https://github.com/LandonGam3r/stream-recorder/compare/v1.3.2...v1.3.3
[1.3.2]: https://github.com/LandonGam3r/stream-recorder/compare/v1.3.1...v1.3.2
[1.3.1]: https://github.com/LandonGam3r/stream-recorder/compare/v1.3.0...v1.3.1
[1.3.0]: https://github.com/LandonGam3r/stream-recorder/compare/v1.2.0...v1.3.0
[1.2.0]: https://github.com/LandonGam3r/stream-recorder/compare/v1.1.0...v1.2.0
[1.1.0]: https://github.com/LandonGam3r/stream-recorder/compare/v1.0.0...v1.1.0
[1.0.0]: https://github.com/LandonGam3r/stream-recorder/releases/tag/v1.0.0
