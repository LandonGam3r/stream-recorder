# Troubleshooting

Start with the dashboard: the **Cron** chip, the **Alerts**, and each streamer's **Recent log**. For more detail, set `DEBUG` to `true` in `server/config.php`. The full logs are in the recorder folder:

| File | Contains |
|---|---|
| `cron_output.txt` | PHP errors (syntax errors, crashes) |
| `last_run.txt` | One line per run: proof that cron runs, and which PHP |
| `recordings/.system.log` | The manager: token checks, setup files |
| `recordings/<streamer>/recorder.log` | Everything about that streamer |
| `recordings/<streamer>/<recording>/conversion.log` | ffmpeg's warnings for that conversion |

## Common problems

**A YouTube recording plays without sound (or the dashboard player stays black)**
- Recordings made with the 2.1 test builds could store YouTube's HE-AAC sound without the description players need. Repair one in the cPanel Terminal, from the recorder folder: `php record.php --repair-sound <streamer folder>/<recording folder>` (for example `youtube-somechannel/2026-11-28_205509_abc`). Use the same PHP as in your cron line. The old file is kept as `video.before-repair.mp4`; delete it once the repaired one plays. It shows each step with the number of sound errors before and after. When a recording's sound changes kind halfway (for example two recording sessions of the same broadcast), the sound is re-encoded once as one AAC track; this takes a few minutes for a long recording.
- **A downloaded recording loads for a long time in MPC-HC or VLC, plays only partly, or the Windows player shows a wrong length** (while it plays fine in the dashboard): it's a fragmented MP4, which the recorder made until 2.3.3. Drag the folder onto `pc-tools/fix-mp4/Fix MP4.bat`. From 2.3.3 new recordings are normal MP4s.
- **A live check-in or another AI answer that stops mid-sentence** (before 2.3.3): current Claude models think before they answer, and that thinking used up the room for the answer. 2.3.3 gives every request room for both.
- **A conversion that runs for hours, or a conversion.log full of "pts has no value" / "Packet duration … is out of range"** (Twitch recordings in the MP4 piece format, before 2.3.2): update to 2.3.2, then put an empty `convert-again.txt` in the recording's folder. From 2.3.2 a conversion whose position runs far past the recording's length is stopped with a log line saying the timestamps jump.
- **After an update (2.2 and later)** the first cron run updates the stored data and says so in the system log (dashboard → Status): `Updating the stored data from format 0 to 1 - backup in recordings/.backup-0-1`. To do it by hand: `php record.php --migrate`. If it ever fails, recording goes on with the data as it was, you get an alert, and the backup stays where it is.
- **Is it Twitch, Kick or YouTube?** `php record.php --service-check` tests each service the whole way (for Twitch: a live stream down to a piece of video) and prints a table. *refused this server* means the service turns your server away (Kick's Cloudflare, YouTube's bot check); **broken** means it answers, but differently than the recorder expects, which needs a new version.
- New recordings check their sound on the first piece and fix it themselves; the streamer's log says what it did.

**Cron chip red / nothing happens**
- Check `last_run.txt`. If it's empty or old, the cron job doesn't run: check the command, and that the path to `record.php` is right.
- If `cron_output.txt` shows `Parse error` / `unexpected '?'`, cron uses an old PHP. Use the full path to PHP 8.3 or newer in the cron line. From 2.2, an older PHP stops with "Stream Recorder needs PHP 8.3 or newer" in `cron_output.txt`.
- `PHP cURL extension is required`: enable `curl` for that PHP version.

**Alert "Recorder cannot start recordings"**
- Your host has disabled PHP's `exec()`, so the manager can't start runs (and ffmpeg can't run either). Ask your host to allow it, or use one cron line per streamer instead: `... record.php STREAMERNAME ...` (same command with the streamer's Twitch name at the end). Each such line records that streamer and puts it on the dashboard's list.

**"Recorder folder not found" on the dashboard**
- Set `RECORDER_DIR` in `dashboard/config.php` to the folder containing `record.php`.

**Streamer shows "Not found"**
- Check the spelling: it's the part after `twitch.tv/`. Remove the streamer and add the right name.

**Log signals**

| Message | Meaning |
|---|---|
| `Took over recording (waited Ns)` | Normal handover between runs. |
| `GAP: missed N segment(s)` | Video was lost: a run started too late or Twitch didn't deliver. |
| `WARNING: previous run did not exit cleanly` | The host killed a run (it's counted under *Cron runs → killed*). |
| `Auto: ...` | Whether your Twitch login is used for this stream, and why. The table in [twitch-token.md](twitch-token.md#why-isnt-my-account-used-on-a-channel-im-subscribed-to) explains each case. |
| `MP4 conversion: NOT available - ...` | No ffmpeg: see the reason, and [install-webserver.md](install-webserver.md#3-ffmpeg-for-mp4). |
| `Not enough disk space to convert` | Free some space; it retries every 30 minutes. |
| `ffmpeg is gone ... without reporting back` | ffmpeg's watcher was stopped; the result is checked anyway and kept if complete. |
| `MP4 is SHORTER than the recording` | Both files are kept; `conversion.log` says why. |

**Conversions are slow or the website gets sluggish during conversions**
- Your host's IO limit is being reached. Fill it in under Settings > Recording (from 2.4) and keep `CONVERT_WHEN_IDLE` on. Check with the dashboard's IO graph.

**A recording is black or doesn't play in the browser, only the sound does**
- It was recorded in 1440p or 4K, which Twitch sends as HEVC. Use Chrome or Edge on a computer whose graphics card supports it (on Windows also install *HEVC Video Extensions* from the Microsoft Store), or download it and play it in VLC or MPC-HC. To get recordings that play everywhere, choose *Best that plays everywhere* for the streamer.

**A few chat messages are missing from a recording** (before 2.4.1)
- At every change from one run to the next (about once a minute), what was said in the moment the new run was still entering the chat room got lost. 2.4.1 hands over only once the room has confirmed it. Messages already missing can't come back by themselves.

**No Twitch clips are made**
- The streamer's Clips tab shows moments it looked at but didn't clip, with the reason, and the streamer's log has a line per attempt (`Live clip: ...`).
- *Twitch does not let you clip here*: the streamer switched clips off, or keeps them for followers or subscribers.
- *Twitch did not accept it* while connecting: the app's Client Type must be *Public* ([clips.md](clips.md#connecting-twitch-once)).

**A conversion keeps failing**
- Create `STOP-CONVERSIONS.txt` in the recorder folder to stop everything, look at `conversion.log`, delete the file again, and put `convert-again.txt` in the recording's folder to retry.
- The `.ts` parts are never deleted unless the MP4 checked out. You can also convert on your PC: `ffmpeg -i video.ts -c copy video.mp4`.

**The player can't download to my PC**
- Saving into a folder needs Chrome or Edge. Other browsers get plain download links.
- If a download was interrupted, click *Download* again: it continues where it stopped.

**Too many redirects on the dashboard**
- Something between the browser and PHP turns HTTPS into HTTP without saying so. The dashboard recognises `X-Forwarded-Proto` and Cloudflare's `CF-Visitor` headers. If your setup sends neither, set `FORCE_HTTPS` to `false` in `dashboard/config.php` and enforce HTTPS in your host's settings instead.

**Locked out after wrong keys**
- Wait an hour, or delete `secret/dashboard_fails.json` in the recorder folder.

**Twitch changed something**
- The recorder uses the same internal requests as Twitch's web player. If Twitch changes those, recording stops with errors in the log, and the code needs an update.

**Kick or YouTube don't record from the server**
- Open **Setup check** and press **Test Kick / YouTube access**. *Blocked* or *not sure* means the site refuses or questions your server (Kick's Cloudflare, YouTube's bot check), common for data-centre addresses. Recording that channel from your own computer usually works. See [platforms.md](platforms.md).
- YouTube with *403* on every video piece: YouTube refuses the video (not the playlist) to plain servers. Put yt-dlp and deno in `bin/` ([platforms.md](platforms.md#setting-up-yt-dlp-on-the-server-for-youtube-video)).

**Twitch login, YouTube upload or Claude key stopped working after changing REC_KEY**
- Everything stored encrypted was locked with the old REC_KEY. Put the old one back in the cron line, or set them up again: a new `secret/token_setup.txt` ([twitch-token.md](twitch-token.md)), export the YouTube account again from the PC uploader ([youtube.md](youtube.md)), and paste the Claude key on the AI card. Setup check lists which ones can't be read.

**Something else is off**
- **Setup check** in the dashboard's header lists what the cron job's PHP can do and what's missing, with what to do about it.
