# 3. Design

How Stream Recorder is built, at a glance. The details are in [how-it-works.md](how-it-works.md) (recording, conversion, gap repair, files) and [security.md](security.md); the reasons behind the big choices are in [adr/](adr/).

## Components

```
cron (every minute)
  └─ server/record.php  (the manager)
       ├─ record.php <streamer>      relay recording runs, one per live streamer (≈1 min each, hand over)
       ├─ record.php --io-sampler    disk IO numbers for the dashboard
       ├─ record.php --ai            questions, live check-ins, weekly digest (Claude)
       ├─ detached ffmpeg            MP4 conversion, clips, sound for the PC scan, previews
       └─ uploads, gap repair, storage rules, status ticks, streamer pictures, migrations

web server
  └─ dashboard/index.php            login, pages, API for the pages, files and guides
       ├─ player.html, text.html     player and text view
       └─ scan.html                  PC scan (runs in the visitor's browser)

PC (optional)
  └─ pc-tools/                       player, scan, summarize, youtube-uploader
```

The recorder and the dashboard share nothing but the recorder folder: the dashboard reads the files the recorder writes and drops small request files the recorder picks up on its next run. The dashboard never runs recordings itself.

## Server files

| File | Role |
|---|---|
| `record.php` | manager, relay runs, Twitch access, chat, conversion, uploads, alerts |
| `platforms.php` | the platform layer for Kick and YouTube (live check, playlist, chat, viewers), yt-dlp |
| `streamdata.php` | viewers, emotes, bookmarks, search |
| `archive.php` | deleting video, storage rules |
| `gaps.php` | gap repair from the Twitch VOD |
| `summary.php`, `ai.php` | Claude: summaries, extras, questions, check-ins, digest, face cam |
| `scan.php` | sound pieces and results for the PC scan |
| `moments.php` | YouTube moments rules |
| `home.php` | status history, streamer pictures, recording previews |
| `migrate.php` | data format version and migration steps (from 2.2) |

## Data

No database: everything is JSON or text in the recorder folder (ADR 0002). Recordings are plain folders that stay readable by themselves.

| Data | File | Changes when |
|---|---|---|
| Streamers and their settings | `channels.json` | added/removed/switched on the dashboard |
| Live state per streamer | `recordings/<streamer>/state.json` | every run |
| A recording | `recordings/<streamer>/<folder>/` with `meta.json`, `parts/*.ts` → `video.mp4`, `chat.txt`, `viewers.txt`, `transcript.json`, `ai_summary.*` … | while and after recording |
| Queues | `recordings/.convert_queue.json`, `.upload_queue.json` | conversion and uploads |
| Settings for the dashboard | `recordings/.settings.json` (written by the cron PHP), `summary_settings.json`, `moments.json` | each run / on the dashboard |
| Alerts, status | `recordings/.notifications.json`, `.status.json` | as things happen / every minute |
| Secrets | `secret/*.enc` (encrypted with `REC_KEY`), `dashboard_key.hash` | on setup |
| **Data format version** | `recordings/.data-version` | when a migration runs (from 2.2) |

Recording folders (video, chat, text) are never migrated: their format stays the same, so old recordings keep working.

### Migrations (from 2.2)

`server/migrate.php` holds an ordered list of steps, each bringing the stored data from format *n−1* to *n*. On every manager run the recorder compares `recordings/.data-version` with the newest step. If it's behind, it:
1. copies the small settings and state files to `recordings/.backup-<from>-<to>/`;
2. runs each missing step in order (each step can safely run twice);
3. writes the new version and logs it.

A newer data version than the code knows (after a rollback) is left alone and reported in Setup check. Restoring the backup is the way back.

## Interfaces

- **Dashboard ↔ recorder:** files (above) and request files (`convert-again.txt`, `.facecam_find`, `.digests/.again` …).
- **Dashboard pages ↔ dashboard PHP:** JSON over `fetch`, with a CSRF token; the page is one HTML document with a hash router (`#home`, `#s/<name>` …).
- **Player / text view:** read the recording's files through the dashboard (`?ch=…&file=…`); they also open local folders on the PC.
- **Versions:** `RECORDER_VERSION` and `DASHBOARD_VERSION` (must match), the data format version, and release tags `vMAJOR.MINOR.PATCH`.

## Design for change

- **Platform layer:** Kick and YouTube live behind one set of functions (`platform_stream_info`, `platform_playlist`, chat connect/collect) so a platform change touches one file. Twitch still lives in `record.php` (backlog).
- **Outside programs** (ffmpeg, yt-dlp, Python) are found at run time, can be pointed at by settings, and are checked in Setup check.
- **Settings** live in `config.php` with defaults in code; endpoints, paths and versions are not hard-coded where a user might need to change them (`UPDATE_REPO`, `YTDLP_PATH`, `THUMBNAIL_FONT` …).
- **Switches for risky features:** `GAP_REPAIR`, `YTDLP`, `UPDATE_CHECK`, `CATCH_UP_MINUTES`, emote pictures off by default.
- **Test hooks:** `SR_TEST_BASE` sends every outside request to a stand-in server, so whole recordings can be tested without the real platforms.

- **2.4:** `load.php` is the one place that knows the host's limit; jobs ask it (`load_busy`, `load_conversion_speed`) and are held back from outside, so a new kind of job only needs a line in `load_job_kind()`. Twitch's official API (clips) lives in `clips.php`, apart from the web player's API that recording uses.

## Environments and CI

- **Development:** a sandbox with stand-in servers for Twitch, Kick, YouTube, Google and Anthropic, and a demo dashboard with invented streamers for screenshots.
- **Test:** GitHub Actions on every push: unit tests, HTTP tests, Python tests, PHPStan, secrets check, copies check, version check, Docker build, the upgrade test; on PHP 8.3 to 8.6. Weekly: a check against the real services.
- **Production:** the user's own host or PC. Releases are tags on `main`; a workflow builds the zip and its checksum.
