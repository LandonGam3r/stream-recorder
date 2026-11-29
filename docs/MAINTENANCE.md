# Maintaining Stream Recorder

How Stream Recorder stays healthy as it gets older: what it depends on, how those things tend to change, how the app updates itself and its data, and what to check when. This is the starting point for any maintenance work. The plan, requirements and design are in [01-plan.md](01-plan.md), [02-requirements.md](02-requirements.md) and [03-design.md](03-design.md); the reasons behind big choices are in [adr/](adr/).

**Project size:** medium. One maintainer, a public repository, people running it on their own servers. Process is scaled to that: short documents, automated checks, no ceremony.

**Working agreement:** experiments are free. Ideas, spikes and prototypes can be tried on their own branch with no paperwork. Once something is chosen for a release, it gets a short requirements note, tests, a changelog entry and (when it changes stored data) a migration.

## What it depends on

### On the server

| Dependency | Used for | Minimum | How it tends to change | If it breaks |
|---|---|---|---|---|
| **PHP** (CLI for cron, web for the dashboard) | everything | **8.3** from 2.2 (8.0 until 2.1) | yearly releases, 4 years of support each | Setup check shows the cron PHP; the cron line names the PHP binary |
| PHP extensions `curl`, `openssl`, `mbstring` | network, encryption, text | required | rarely | Setup check marks them |
| PHP extension `gd` with FreeType | thumbnail text, pictures | optional | rarely | thumbnails without text |
| `exec()` allowed | background ffmpeg, parallel runs | required for full use | host policy | alert "Recorder cannot start recordings" |
| **ffmpeg** (static build in `bin/`) | MP4 conversion, clips, sound for the scan, previews, joining YouTube picture and sound | 4.4+; tested with 6.x and 7.x | options get renamed now and then (e.g. `-readrate`) | Setup check; conversion errors in `conversion.log` |
| **yt-dlp** (the Python `yt-dlp` file in `bin/`) | YouTube Live video address | latest (always) | weekly; follows YouTube's changes | YouTube records chat only; Setup check shows its error |
| **Python** (on the server, for yt-dlp) | runs yt-dlp | **3.11+** (yt-dlp raises this as versions reach end of life) | yearly | Setup check: "needs Python 3.11 or newer" |
| **deno** (in `bin/`) | solves YouTube's player challenge for yt-dlp | 2.3+ | frequent releases | yt-dlp errors about the JavaScript runtime |

### On your PC (optional tools)

| Dependency | Used for | Notes |
|---|---|---|
| Chrome or Edge (current) | player download to PC, PC scan (speech recognition on the graphics card), built-in translation and AI | built-in AI needs Chrome/Edge 138+ |
| Speech model and library (transformers.js, ONNX runtime) | PC scan | the server keeps a copy pinned by checksum |
| Python 3.11+ with faster-whisper, PyAV, yt-dlp, keyring | `pc-tools/summarize` | yt-dlp: always latest |
| Python with google-api-python-client | `pc-tools/youtube-uploader` | |

### Outside services

| Service | How it's used | Official? | How it tends to break |
|---|---|---|---|
| **Twitch** web GraphQL, `usher` playlists, chat over WebSocket | live checks, video, chat, VODs for gap repair | no (the web player's own access) | query or field changes; integrity checks; a changed client ID |
| **Kick** web API and realtime service (Centrifugo) | live checks, video, chat | no | moved from Pusher to Centrifugo in October 2026; Cloudflare blocks |
| **YouTube** live page, innertube chat, yt-dlp | live checks, video, chat, viewers | no | page JSON changes; refusing video to servers; bot checks |
| **Google** OAuth and YouTube Data API | uploads, thumbnails | yes | API versions, quota rules |
| **Anthropic** Messages and Batches API | summaries, clips, chapters, questions, check-ins, digest | yes | model names and prices change; old models are retired |
| **7TV, BetterTTV, FrankerFaceZ** | emote pictures (off by default) | yes (public) | API paths change |
| **GitHub** (releases API, raw files) | update notice, guides in the dashboard | yes | rate limits |

The unofficial services are the biggest risk: they can change without notice. That's why the access test exists (Settings → Setup check → *Test Kick / YouTube access*), and why a weekly check against the real services runs in CI (from 2.2).

## Support matrix

End of security support, as published by the PHP and Python projects (checked November 2026):

| Runtime | Supported by Stream Recorder | Security support ends |
|---|---|---|
| PHP 8.2 | until 2.1 | 31 December 2026 |
| PHP 8.3 | **minimum from 2.2** | 31 December 2027 |
| PHP 8.4 | yes | 31 December 2028 |
| PHP 8.5 | yes | 31 December 2029 |
| Python 3.10 | no (yt-dlp dropped it) | ended October 2026 |
| Python 3.11 | minimum for yt-dlp | October 2027 |
| Python 3.12 / 3.13 / 3.14 | yes | October 2028 / 2029 / 2030 |

**Policy:** a runtime version is dropped deliberately, announced in the release notes one release before, and never later than its end of security support. Hosting providers often keep old PHP versions available; that is not a reason to keep supporting them.

## How the app updates itself

- **Versions:** MAJOR.MINOR.PATCH. MAJOR = something you must act on (a removed setting, a raised minimum), MINOR = new features, PATCH = fixes. Recorder and dashboard carry the same version (`RECORDER_VERSION`, `DASHBOARD_VERSION`); CI fails if they differ.
- **Getting it:** a GitHub release with a zip, its SHA-256 checksum in the release notes, and paste-ready release notes for users. The dashboard checks GitHub once a day and shows a notice when a newer release exists (`UPDATE_CHECK`); nothing about you is sent.
- **Installing:** upload the files of `server/` and `dashboard/` over the old ones. Safe while recording: the next cron run uses the new files. The dashboard warns when the two folders are at different versions.
- **Settings:** new settings always get a default in `record.php` / the dashboard, so an old `config.php` keeps working. A removed or renamed setting is a MAJOR change and is listed in the release notes.
- **Stored data:** the JSON files the recorder keeps (streamer list, recording state, meta, queues, settings) get a format version and ordered migration steps from 2.2. Each step runs once, can safely run twice, and is tested. Before migrating, the small settings files are backed up. Old formats stay readable for at least one MAJOR version.
- **Deprecation:** announce in the release notes → warn in Setup check or the log → remove in the next MAJOR.

## Rolling back

1. Upload the previous release's `server/` and `dashboard/` files.
2. From 2.2: if the new version migrated stored data, restore the backup it made (`recordings/.backup-<version>/`), as listed in its release notes.
3. Recordings themselves (video, chat, text) are plain files and never change format; they are safe either way.

## Monitoring: how you know something is wrong

| Signal | Where |
|---|---|
| Header status pill (green / yellow / red) and the Status page with 60 days of history | dashboard |
| Alerts (conversion or upload failed, token stopped working, platform refusing, disk low, digest written) | dashboard → Alerts |
| "Cron stopped?" / *Recorder Not Running* (no cron run for 3 minutes) | header pill |
| Per-streamer log (`recordings/<streamer>/recorder.log`) and `conversion.log` per recording | dashboard → streamer → Log |
| Setup check (versions, ffmpeg, yt-dlp + Python, keys, HTTPS) | Settings → Setup check |
| CI failing on a push, the weekly service check opening an issue (from 2.2) | GitHub |
| A host's security or resource warning by email | your inbox: check processes with `ps -u <user> -o pid,etime,args` |

## Maintenance rhythm

- **Before each release:** tests green; changelog, story and version numbers updated; migrations included and tested; upgrade test from the previous release; release zip with checksum.
- **Monthly (or when the weekly check fails):** update yt-dlp in `bin/`; look at Dependabot pull requests; read the alerts and error logs.
- **Twice a year:** go through the support matrix and end-of-life dates; check Anthropic model names and prices; check that the outside services still behave as described above; small cleanups.
- **Yearly:** raise runtime minimums where needed, review the design, and ask whether every feature is still worth its upkeep.

## Known risks and technical debt

Tracked as GitHub Issues (label `tech-debt` or `risk`). The main ones today:
- `record.php` has grown to about 3,000 lines; Twitch isn't behind the platform layer the way Kick and YouTube are.
- Recording relies on unofficial web access to Twitch, Kick and YouTube.
- YouTube offers 1440p and 4K only as DASH, which the recorder can't record yet (it records HLS, up to 1080p60).
- A recording whose sound changes kind halfway can only be repaired by hand (`php record.php --repair-sound`).
