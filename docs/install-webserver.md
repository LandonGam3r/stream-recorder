# Install on a web server

Works on ordinary shared hosting (cPanel, DirectAdmin, Plesk…) as well as on a VPS. You need PHP 8.3+ with `curl` and `openssl`, cron jobs, and PHP's `exec()` allowed.

The examples use cPanel and the home folder `/home/you/`. Replace `you` with your account name (cPanel shows the home directory in the sidebar).

## 1. The recorder

1. In the **File Manager**, create a folder `twitch-recorder` in your **home folder**: next to `public_html`, **not inside it**, so recordings and secrets can never be downloaded from the web.
2. Upload every `.php` file of `server/` into it: `record.php`, `platforms.php`, `archive.php`, `streamdata.php`, `gaps.php`, `moments.php`, `scan.php`, `summary.php`, `ai.php` and `config.example.php`.
3. Optional: copy `config.example.php` to `config.php` and change settings. Every setting is explained in the file and in [configuration.md](configuration.md). Common ones:
   - `QUALITY`: `best` ≈ 2.8 GB per hour at 1080p60, `480p30` ≈ 0.6 GB per hour.
   - `TIMEZONE`: e.g. `'Europe/Amsterdam'`.
   - `CONVERT_SPEED`: `4` on shared hosting with an IO limit (see step 3).

## 2. The cron job

cPanel → **Cron Jobs** → Common settings "Once Per Minute" (`* * * * *`). Command:

```
REC_KEY=YourLongPassphrase123 /usr/bin/php -q /home/you/twitch-recorder/record.php >> /home/you/twitch-recorder/cron_output.txt 2>&1
```

- **The PHP path matters.** On many hosts the plain `php` in cron is an old version.
  - Use the full path of PHP 8.3 or newer, e.g. `/opt/alt/php83/usr/bin/php` (CloudLinux) or `/usr/local/bin/php`. Your host's documentation or support can tell you which.
  - If `cron_output.txt` shows `Parse error` or `unexpected '?'`, cron is using an old PHP.
- **`REC_KEY`** is a passphrase of your choice (16+ letters and digits, no spaces, no `%`). It encrypts the optional Twitch and YouTube tokens. It lives only in the cron line, never in a file next to the tokens.
  - Keep a copy somewhere safe: if you change it, stored tokens have to be set up again.
  - You can leave it out if you don't use the token or YouTube.
- One line for everything: the recorder reads its streamer list from `channels.json`, which you edit on the dashboard.

Within a minute, `twitch-recorder/` contains `recordings/`, `secret/` (with your dashboard key) and `channels.json`.

Not sure about the PHP path or the passphrase? Do step 4 first: until the recorder has run once, the dashboard shows a page with the exact cron line for your folders and a new random `REC_KEY` made in your browser. Later, **Setup check** in the dashboard's header shows what the cron job's PHP has and whether everything works.

## 3. ffmpeg (for MP4)

Each recording's first log lines say `MP4 conversion: ffmpeg found at …` or `NOT available - <reason>`.

If your host has no ffmpeg:
1. Download the Linux static build from https://johnvansickle.com/ffmpeg/ (`ffmpeg-release-amd64-static.tar.xz`).
2. Extract it on your PC (e.g. with 7-Zip) and upload just the `ffmpeg` file to `twitch-recorder/bin/`.
3. Set its permissions to `755`.

**Disk IO limits:** many shared hosts limit disk traffic per account (often a few MB/s; cPanel → *Resource Usage* shows it).
- A conversion reads and writes the whole recording, so by default conversions only start while nothing is recording (`CONVERT_WHEN_IDLE`), at the lowest priority.
- Fill in the limit on the dashboard: Settings > Recording > *Your host's limit*. All heavy work together then stays under it ([how](dashboard.md#settings-recording)), and the IO graph shows it as a line.

## 4. The dashboard

1. Create a folder in `public_html` with a name that's hard to guess, e.g. `rec-7f3k9q`.
2. Upload `dashboard/index.php`, `dashboard/player.html`, `dashboard/scan.html` and `dashboard/text.html` into it.
3. Open `https://your-site/rec-7f3k9q/`.
   - The dashboard finds the recorder by itself when it's at `/home/you/twitch-recorder` (two levels up from the dashboard folder).
   - Elsewhere: copy `config.example.php` to `config.php` next to `index.php` and set `RECORDER_DIR`.
4. Log in with the key from `twitch-recorder/secret/dashboard_key.txt`. Your browser stays logged in for 180 days. Once all your browsers are logged in you may delete `dashboard_key.txt` (keep `dashboard_key.hash`).

## 5. Add streamers

On the dashboard: type a Twitch name, or paste a link to the channel on Twitch, Kick or YouTube (`twitch.tv/name`, `kick.com/name`, `youtube.com/@name`), tick *record right away* and click **Add streamer**. Done. See [dashboard.md](dashboard.md) and, for Kick and YouTube, [platforms.md](platforms.md).

Optional extras: [ad-free recording with your Twitch login](twitch-token.md) and [YouTube upload](youtube.md).

## Updating

Upload all `.php` files of the new `server/` folder and all files of the new `dashboard/` folder over the old ones (see [CHANGELOG.md](../CHANGELOG.md) for what changed). Your settings (`config.php`), streamers, recordings and keys are untouched. It's safe while recording: the next run uses the new files. The dashboard says so when the two folders are at different versions, and once a day it checks GitHub for a newer release.

**From 2.0 to 2.1:** upload both folders as above; `home.php` is a new file in `server/`.

**From 1.x to 2.0:** upload both folders as above; the new files (`platforms.php`, `archive.php`, `streamdata.php`, `gaps.php`, `ai.php`, `text.html`) are needed. Nothing else changes: Twitch streamers keep their names and folders, and old recordings work in the player, the text view and search.

## Stopping

Switch streamers off on the dashboard, or remove the cron job to stop everything.
