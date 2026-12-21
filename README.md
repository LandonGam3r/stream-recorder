<p align="center">
  <img src="docs/images/icon.png" alt="Stream Recorder icon" width="112">
</p>

<h1 align="center">Stream Recorder™</h1>

<p align="center">
  <a href="https://github.com/LandonGam3r/stream-recorder/releases/latest"><img src="https://img.shields.io/github/v/release/LandonGam3r/stream-recorder?label=version&color=8f7cff" alt="Latest version"></a>
  <a href="https://github.com/LandonGam3r/stream-recorder/actions/workflows/check.yml"><img src="https://img.shields.io/github/actions/workflow/status/LandonGam3r/stream-recorder/check.yml?label=checks" alt="Checks"></a>
  <a href="LICENSE"><img src="https://img.shields.io/github/license/LandonGam3r/stream-recorder?color=3ccf91" alt="MIT license"></a>
  <img src="https://img.shields.io/badge/PHP-8.3%2B-777bb4" alt="PHP 8.3+">
</p>

<p align="center"><b>Your streams, saved, searchable, summarised.</b></p>

Stream Recorder watches the Twitch, Kick and YouTube channels you follow and records every stream the moment it starts: video, chat and viewer counts, all in step. Twitch ad breaks are filled in afterwards. Then it reads along: a summary, chapters and the best clips of every stream, a weekly digest, and a search box that finds any word said or typed. It runs on an ordinary web host, not a server farm or a subscription. Your recordings stay yours.

Plain PHP, no database, no framework, no build step. Upload two folders and add one cron line, run one script locally, or start it in Docker: [install in about 10 minutes](docs/install-webserver.md).

![Dashboard](docs/images/dashboard.png)

## Features

- **Hands-off recording.** Add a streamer, switch recording on, and every stream is recorded from the moment it starts. No video is lost between runs, even on hosts that only allow short-lived processes.
- **Twitch, Kick and YouTube Live.** Type a channel name (it finds where it exists) or paste a link; chat, viewer counts and everything after the recording work the same on all three ([details](docs/platforms.md)).
- **Chat included.** Chat is logged next to the video and replays in sync, also across ad breaks and stream hiccups.
- **Gap repair.** Holes in a Twitch recording (an ad break, a missed piece, a late start) are filled from the stream's VOD before the MP4 is made.
- **Lossless MP4.** Finished streams are converted to MP4 without re-encoding, in the background, at a speed your host can handle.
- **Web dashboard.** A home page with what's going on, a page per streamer with their picture and recordings (with preview pictures), alerts, disk IO and a **status page** with the last 60 days of every part. *Setup check* tells you what your host can do and what's missing.
- **Search everything.** One search over the chat, the spoken words, summaries, titles and bookmarks of every recording, with the moment one click away. Old video can be deleted by itself per streamer while the text stays searchable.
- **Clips and Shorts.** Claude picks the best moments; cut them as clips or as vertical Shorts with their own title and thumbnail, by hand or automatically, and send them to YouTube. While a stream is live, a burst in chat can become a clip on Twitch ([details](docs/clips.md)).
- **Ask about every stream.** One question over all your recordings, answered with links to the moments. Not happened yet? Claude checks every new stream and tells you when it does.
- **Up to 1440p and 4K.** Quality per streamer, including Twitch's newer high-resolution formats.
- **Player with chat and moments.** Chat docked, in a separate window or on the video; raids, gift subs, hype bursts, the viewer curve and your own bookmarks on one strip. Search chat by name or text, preview pictures on the seek bar, movable subtitles. Downloads to your PC first for smooth playback, or streams.
- **Text view.** Summary, spoken words, chat and moments of a stream as one readable page that opens instantly, even for long streams.
- **Optional YouTube upload.** Upload finished streams per streamer, resumable for files of any size. *Moments* rules tag the title and description with timestamps. Any recording can also be uploaded by hand.
- **AI summary of each stream (optional).** A written overview with a timeline and highlights, from what the streamer said, the chat and pictures from the video. Written by Claude (well under 1 cent per stream) or, free, by Chrome's built-in AI on your PC. With Claude it can also add YouTube chapters and a thumbnail, pick clips and cut them (or vertical Shorts with the streamer's face cam on top), answer questions about a stream, check in on live streams and write a weekly digest ([details](docs/ai-summary.md)).
- **Subtitles and translation (optional).** A PC scan recognises what the streamer says, in the browser on your own graphics card: subtitles, translated subtitles and chat, and spoken-word moments ([details](docs/pc-scan.md)).
- **Optional ad-free recording.** Uses your own Twitch login where your account is ad-free (subscriptions/Turbo).
- **Built for shared hosting.** Works within short process lifetimes, disk IO limits (one budget for all heavy work), memory limits and blocked ports; [details](docs/how-it-works.md).
- **Secure by default.** Login with a long random key, HTTPS forced, brute-force protection that also works behind Cloudflare, tokens encrypted with a passphrase that is never stored next to them. No tracking of any kind. See [docs/security.md](docs/security.md).

| Player with chat and moments | Search all recordings |
|---|---|
| ![Player](docs/images/player.png) | ![Search](docs/images/search.png) |
| **Text view** | **Streamer page** |
| ![Text view](docs/images/text-view.png) | ![Streamer page](docs/images/streamer-card.png) |
| **Clips and Shorts** | **On a phone** |
| ![Clips](docs/images/clips.png) | ![On a phone](docs/images/phone.png) |

## Quick start

### On your own computer (Linux, macOS, or Windows with WSL)

```bash
git clone https://github.com/LandonGam3r/stream-recorder.git
cd stream-recorder
./start-local.sh
```

Open the address it prints, log in with the key it shows, and add a streamer. Needs PHP 8.3+ (with curl) and, for MP4 conversion, ffmpeg. → [docs/install-local.md](docs/install-local.md)

### In Docker

```bash
cp docker/example.env docker/.env    # set REC_KEY and TZ
docker compose -f docker/compose.yaml up -d --build
```

Everything included (ffmpeg, fonts), dashboard on http://localhost:8080. → [docker/README.md](docker/README.md)

### On a web server (shared hosting with cPanel, or any Linux server)

1. Upload the `.php` files in `server/` to a folder **outside** your public web root, e.g. `/home/you/twitch-recorder/`.
2. Upload `dashboard/` into your web root under a hard-to-guess name, e.g. `public_html/rec-7f3k9q/`.
3. Add one cron job, every minute:
   ```
   * * * * * REC_KEY=YourLongPassphrase123 /usr/bin/php -q /home/you/twitch-recorder/record.php >> /home/you/twitch-recorder/cron_output.txt 2>&1
   ```
4. Open `https://your-site/rec-7f3k9q/` and log in with the key from `twitch-recorder/secret/dashboard_key.txt`. (Open it before step 3 and it shows the exact cron line for your folders.)

→ Full guide with every detail: [docs/install-webserver.md](docs/install-webserver.md)

## Documentation

| | |
|---|---|
| [Install on a web server](docs/install-webserver.md) | cPanel/shared hosting step by step, ffmpeg, cron |
| [Install locally](docs/install-local.md) | The start script, running it permanently, options |
| [Configuration](docs/configuration.md) | Every setting of the recorder and the dashboard |
| [Install in Docker](docker/README.md) | One container with everything included |
| [Using the dashboard](docs/dashboard.md) | Pages, streamers, search, player, text view, status, storage, alerts |
| [Kick and YouTube Live](docs/platforms.md) | Adding them, what works how, server blocks |
| [Twitch token](docs/twitch-token.md) | Optional ad-free recording with your own login |
| [YouTube upload](docs/youtube.md) | Google project setup, accounts, limits |
| [AI summary](docs/ai-summary.md) | Claude or Chrome's built-in AI; chapters, thumbnails, clips, questions, digest; cost, privacy |
| [How it works](docs/how-it-works.md) | Architecture, relay recording, gap repair, conversion, files |
| [Security](docs/security.md) | What's protected how, and what to keep private |
| [Troubleshooting](docs/troubleshooting.md) | Log messages and common problems |
| [PC tools](pc-tools/README.md) | Stand-alone player, PC scan, AI summary of links or folders, YouTube folder uploader |
| [Changelog](CHANGELOG.md) | What changed in each version |
| [The story](docs/story.md) | How it came together, from the first idea to today |

## Requirements

- **PHP 8.3 or newer** with the `curl`, `openssl` and `mbstring` extensions, and `exec()` allowed (it is on most hosts). `gd` with FreeType for text on AI thumbnails (optional).
- **Linux or macOS** (Windows via WSL). The IO graph needs Linux's `/proc`.
- **ffmpeg** for MP4 conversion (optional; without it you keep `.ts` files, which VLC plays). On shared hosting you can upload a static build.
- **A browser** for the dashboard. Downloading recordings to your PC from the player needs Chrome or Edge; other browsers get plain download links.

## How it was made

Stream Recorder was built by Landon together with Claude, Anthropic's AI, in less than two weeks: from fighting the limits of a shared web host to Kick, YouTube and AI summaries. [Read the story](docs/story.md).

## Disclaimer

This is an independent hobby project, not affiliated with or endorsed by Twitch, Amazon, Kick, Google, YouTube or Anthropic. It reads streams the way the sites' own web players do, through their internal (undocumented) web interfaces, like other open-source stream recorders. That can change or break at any time, and automated access may not be allowed by the letter of their Terms of Service. Use it for personal archiving. Only re-upload or share someone else's stream with their permission.

## License

[MIT](LICENSE) © 2026 LandonGam3r
