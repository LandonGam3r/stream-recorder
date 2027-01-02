# Using the dashboard

![Dashboard](images/dashboard.png)

## Logging in

Open the dashboard's address and paste the key from `secret/dashboard_key.txt` (in the recorder folder; the local start script also prints it). The browser stays logged in for 180 days, and a password manager can save the key.

- **New key / log out every browser:** delete both `dashboard_key.txt` and `dashboard_key.hash`. The next recorder run creates a new key.
- After logging in on all your devices you may delete `dashboard_key.txt`; the dashboard only needs the `.hash`.

## Pages

Since 2.1 the dashboard has pages, in the menu at the top:

| Page | What's on it |
|---|---|
| **Home** | A greeting with what's going on, the tiles, big buttons (*Streamers & recordings*, *Add a streamer*, *Search everything*), who is live now (only while someone is), the [weekly digest](#ai-summaries) for a week after it's written, the newest alerts next to the Disk IO graph. |
| **Streamers** | A card per streamer with their picture, platform, number of recordings and status. Filter by *Live*, *On*, *Off* or platform; add a streamer at the top. Click a card to open the streamer's page. |
| **Streamer page** | The streamer's banner and picture, the on/off switch, and four tabs: **Recordings** (with a preview picture of each), [**Clips**](clips.md) (from 2.4), **Settings** (quality, YouTube account, Twitch login, PC scan, storage, remove) and **Log**. Less common actions of a recording are under its **⋯** button. |
| **Search** | [Ask Claude about every stream](#ask-about-every-stream), and [search all recordings](#search). |
| **Status** | Whether each part works right now, and the last 60 days ([below](#status)). |
| **Settings** | **Recording** ([quality and disk budget](#settings-recording)), **AI** (Claude), **YouTube** (accounts and moments rules), **Twitch clips** ([connecting](clips.md#connecting-twitch-once)), **Setup check** and **Account** (log out, log out everywhere, the dashboard key). |

Each page has its own address (`#streamers`, `#s/name/settings`, `#status` …), so the browser's back button and bookmarks work. Streamer pictures and banners are fetched from Twitch, Kick or YouTube once a day.

**Header:** the name, the overall status, and the menu with **Guides** and **Log out**.
- **Status:** *All Systems Operational* in green when everything works. It turns yellow when a part has trouble (for example *Kick Degraded*) and red when something needs attention (for example *Recorder Not Running* when the cron job stopped for 3 minutes, or a Twitch login that stopped working). Click it for the [status page](#status); hover for which parts.
- **What's running** (from 2.3, not on Home, which shows it itself): a purple pill in the middle with the conversion or YouTube upload that's running now, how far it is and the time left; *+2 more* counts the rest (hover for the list). A thin line along the bottom of the header grows with it. Click the pill to open that streamer.
- **New alert** (from 2.3, on every page): when an alert comes in, a yellow part joins the status pill. It says *New alert* (or *3 new alerts*), then widens and scrolls the alert's text once, and folds away. Click it for the alerts. Each alert is announced once per browser; alerts that were already there when you first open the dashboard aren't.
- **Guides** opens these guides inside the dashboard: pick one at the top; links between them work. They're fetched from GitHub for your version and kept on the server for a day (no internet from the server: read them on GitHub).
- **Log out** asks first, so a stray click doesn't end your login.

**On a phone** (from 2.4) the header is one short row and the pages are in a floating bar at the bottom: Home, Streamers, Alerts (a yellow dot means new ones), ⋯ for Status, Settings, Guides and Log out, and Search. The bar steps aside while you scroll down and comes back when you scroll up. The thin line above it is a running conversion or upload. The player shows the picture, its controls and the chat below each other; turn the phone, or go full screen, for a larger picture.

![On a phone](images/phone.png)

**Footer:** links to Setup check, Guides and Status, the version and when the page was last updated; on the right the copyright line and the ↑ button that brings you back to the top.

**Setup check** (Settings → Setup check, or the footer) shows, in one list, what the cron job's PHP has (version, `exec()`, ffmpeg, GD and a font), whether `REC_KEY` is set, whether the cron job runs, and which optional parts (Twitch login, YouTube, Claude) are set up. Anything that needs doing says how, and the exact cron line for your folders is at the bottom.

**Notices** under the header:
- **Key copy:** a reminder to delete the plain-text key copy once you've saved the key (button included).
- **Folder warning:** a red warning when the recorder folder is inside the website's folder.
- **New version:** once a day the dashboard asks GitHub whether a newer release is out (`UPDATE_CHECK`), and links to it. Nothing about you or your setup is sent.
- **Versions differ:** the dashboard and recorder folders are at different versions (one was updated, the other not).

![Setup check](images/setup-check.png)

## Tiles

One row that adapts to what's going on:
- **Recording now**: how many streamers are live.
- **Alerts**: new alerts, shown when there are any.
- **YouTube**: accounts and queue.
- **Converting / Uploading**: shown while those run.
- **Server processes**: running conversions and recorder runs. Red if two conversions ever run at once.
- **Storage**: space used, and free space.

## Disk IO

![IO graph](images/io-graph.png)

- **What it shows:** how much the account's processes read and write per second, split into recording, converting and other (your website, other tools), over 1 h, 6 h or 24 h.
- **The dashed line** is your host's limit (Settings > Recording, or `IO_LIMIT_MB` in the dashboard config).
- **Details:** hover for exact numbers, or switch to *Table*.
- **Load log** (from 2.4.1): the line above the graph gives the highest 5 seconds of the last day and how many minutes went over your limit. The link downloads a file with one line a minute for about two weeks: average, highest, what recording, jobs and the rest used at that moment, which job ran and how long it was held back. Useful to find out what caused a spike.
- **Accuracy:** measured every 5 seconds from Linux's per-process disk counters. Very short processes (single web requests) can be missed, so your host's own statistics may show a little more.

## Alerts

Everything worth knowing, newest first, with the full text under *Details*:
- a recording started (from 2.4; switch it off in Settings > Recording) or a stream ended, with its summary;
- a [saved question](#ask-about-every-stream) was answered, or a [Twitch clip](clips.md#live-clips-on-twitch) was made: the alert leads straight to the moment or the clip;
- Twitch token problems;
- conversion or upload problems, and successful uploads with a link;
- low disk space;
- a streamer name that doesn't exist.

There is no email: the dashboard is the place to look. New alerts stand out on Home and on this page: the card gets a purple edge and a count, new rows are tinted and bold, and the rest is dimmed until you press **Mark as read** (remembered per browser). The weekly digest's alert names the week and its headline, and **Read the digest** opens it.

## Ask about every stream

On the Search page, **Ask Claude about every stream** answers a question from all your recordings, or one streamer's: "When did she first beat the last boss?". Claude names words to look for, the recorder searches the chat, spoken words, summaries and titles for them, and Claude answers from what it found. Each moment in the answer is a link. It takes a minute or two and costs about a cent or less with Haiku; it needs an API key (Settings > AI).

![Ask Claude about every stream](images/ask-all.png)

**Not found? Look in every new stream.** The question then stays on the list. After each new stream, when its summary is ready, Claude checks that stream for it. When the answer is there, you get an alert that leads to the moment, and the question stops looking; **Keep looking** starts it again. All saved questions go into one request per stream, so ten cost hardly more than one. At most 20 questions look at the same time.

## Search

![Search](images/search.png)

**Search all recordings** finds a word or a name in everything that was written down: chat, what was said (after a PC scan), summaries, titles and bookmarks. Pick *in the text* or *from a user*, one streamer or all, and untick what you don't want. Each hit shows a few lines around it; its time opens the player there, and **Text** opens the recording's text view. Text stays searchable after a video is deleted.

## Streamers

![Streamer page](images/streamer-card.png)

- **Add:** type the channel's name and click **Add streamer**. A small window shows where that name exists (Twitch, Kick, YouTube) and who is live; click the one you mean. A link (`twitch.tv/name`, `kick.com/name`, `youtube.com/@name`) is added straight away. With *record right away* ticked, recording is switched on immediately. Kick and YouTube work a little differently; see [platforms.md](platforms.md). **Test Kick / YouTube access** in *Setup check* tests whether your server can reach them.
- **Switch on/off:** the switch in front of each name.
  - **Switching off a live streamer** asks first; the recording so far is kept and handled like any finished recording (chat sync, MP4, upload, alert).
  - **Switching on during a stream** starts recording within a minute.
- **Quality** (from 2.4): *Default* follows Settings > Recording. *Best, including 1440p and 4K* asks Twitch for the newer video formats, the only way it hands out more than 1080p. See [below](#settings-recording). A change counts from the next stream on.
- **Upload to YouTube:** choose an account, or no upload ([youtube.md](youtube.md)).
- **Your Twitch login:**
  - *Auto*: use your token only on channels where your account is ad-free.
  - *Always*: always use it.
  - *Never*: record anonymously.
- **PC scan after each stream:** *Ask me* shows a Scan/Skip question after each stream, and a YouTube upload waits for your choice ([pc-scan.md](pc-scan.md)). *Off*: no question; you can still scan any recording with its **Scan** button.
- **Video storage:** *Keep video forever*, delete video after 7/30/90/365 days, or keep only the newest 5/10/25. Only the video goes; chat, the spoken words and the summary stay, so the recording stays searchable and readable as text. Recordings marked **Keep video** are never touched, nor anything still recording, converting or uploading.
- **AI check-in:** with live check-ins on (AI card), the card of a live streamer shows what's going on, refreshed every 30 minutes.
- **Remove streamer:** available when switched off. Recordings stay until you delete them.
- **Order:** switched-on streamers first (live ones on top), switched-off ones below. Click a name bar to fold a card to one line.

## Status

The **Status** page works like the status page of a big website, for your own recorder. At the top: all good, or which parts need a look. Below, one row per part (the recorder itself, Twitch, Kick, YouTube, YouTube video, conversion, YouTube uploads, Twitch login, Claude and disk space) with 60 bars, one per day: green when everything worked, yellow or red when there were warnings or problems, grey before it was measured. Hover a bar for that day's numbers. At the bottom are the incidents of the last 14 days, taken from the alerts.

![Status page](images/status.png)

The recorder notes the state every minute in `recordings/.status.json` (a few kilobytes, kept 60 days). Minutes in which the cron job didn't run count as a problem for *Recorder*. Nothing leaves your server.

## Face cam for Shorts

A Short can be made two ways (the list next to **Make Short**):
- **face cam + game:** the streamer's face cam on top (1080×720) and the middle of the game below it (1080×1200);
- **middle of the picture:** a 9:16 slice from the middle, as before.

The first time you make a face-cam Short of a streamer, the server takes one picture of the recording and asks Claude where the face cam is (a fraction of a cent). The streamer's page, tab **Clips**, shows that picture with the box. If it's off, drag on the picture to draw it yourself and click **Save this box**; **Find again with Claude** looks at the newest recording; **No face cam** makes Shorts of that streamer use the middle of the picture. Without a Claude key, draw the box yourself (press *Find* once to get the picture). The box is stored in `recordings/<streamer>/.facecam.json`.

Badges: **Recording**, **Waiting for stream** (on, streamer offline), **Not found** (check the spelling), **Off**, **Stopping…** (switched off, last recording being wrapped up).

## Settings: Recording

![Recording settings](images/recording.png)

**Quality** for every streamer (each can have its own):
- **Best, including 1440p and 4K:** Twitch sends more than 1080p only as HEVC (H.265). The recording then is HEVC too. Chrome and Edge play that when the computer's graphics card can; Firefox often can't. The player says so when it can't, and VLC and MPC-HC always play it. A stream without 1440p is recorded in its best quality as usual. [Gap repair](how-it-works.md#gap-repair) leaves holes in an HEVC recording as they are, because pieces of another format can't go into the same MP4.
- **Best that plays everywhere:** up to 1080p on Twitch, in H.264. The default.
- **Up to 720p** or **480p:** smaller files.

A recording keeps the quality it started with.

**Disk budget:** many shared hosts limit how much an account may read and write per second. Fill in your host's limit (cPanel > Resource Usage > I/O Usage) and conversions, clips, sound for scans, pictures and uploads together stay under 85% of it. One heavy job runs at a time, a conversion's speed follows from the recording's bitrate, and a job is held back for a moment when a recording or the website needs the room. The bar shows what is used now. Without a limit everything works as before.

## Recordings

Each recording shows its title, date, length, files, size and status. Running conversions and uploads show a progress bar with the time left.

- **▶ Play** opens the player in a new tab:
  - **Download to this PC, then play** (Chrome/Edge). The speed is capped below your host's disk IO limit (`DOWNLOAD_LIMIT_MB`, default 80% of `IO_LIMIT_MB`), so it runs steadily instead of hitting the limit in bursts:
    - The first time, pick a folder (e.g. Videos); it's remembered.
    - Each recording gets a subfolder with `video.mp4`, `chat.txt` and `meta.json`. It downloads with automatic retries, can be paused and continues where it stopped, then plays from your PC.
    - The video is saved in 256 MB pieces (a `video-parts` folder) that are joined into `video.mp4` at the end. So the speed stays the same however big the recording is. Joining needs free space for a second copy for a moment.
    - While it downloads, a YouTube upload on the server waits (both read big files and share your host's IO limit); it continues by itself afterwards.
  - **Stream from the server**: plays right away, but can stutter on long or high-quality streams.
  - Other browsers get plain download links.
- **Text** opens the [text view](#the-text-view): summary, spoken words, chat and moments as readable, searchable text.
- **Gap repair:** when a Twitch recording had holes (an ad break, a missed piece, a late start), the line says how many were filled from the VOD before the MP4 was made ([details](how-it-works.md#gap-repair)).
- **Logs:** the *Recent log* box shows the last lines. *Full log* opens the whole log in a new tab, without the routine "offline" lines; *everything* includes them, and *download* saves it as a file. A log rotates at `LOG_MAX_MB`; *older part* opens the previous one.
- **YouTube** uploads a finished recording by hand, for example when the streamer's upload setting was off. Pick the account and press *Upload*:
  - It goes in the same queue as the automatic upload, with the same title, description and moments. It starts at the next cron run while nothing records.
  - A recording still waiting for its MP4 conversion is uploaded right after the conversion.
  - *Cancel upload* takes it out of the queue again. *Upload again* appears for a recording that's already on YouTube.
  - For a stream that's still being recorded, set the account in the streamer's settings instead: it's uploaded when the stream ends.
- **Scan** opens the [PC scan](pc-scan.md) for subtitles, translation and spoken-word moments. While a scan runs, the recording shows its progress, with *Open scan* to continue and *cancel*. Afterwards the line lists the subtitles and chat translations it has; *Scan again* adds, for example, another translation.
- **Summary** opens the [AI summary](ai-summary.md) of the stream under its line; its times open the player at that point. *Summarize* (when there's none yet) lets Claude write one, or opens the scan page to write it with Chrome's built-in AI when no API key is set. While one is being made, the line shows its progress and *cancel*.
- **Keep video** protects this recording's video from the streamer's storage rule. **Video only** deletes just the video and keeps the text (the recording then shows *text only*).
- **Delete** asks for confirmation, then removes the whole recording folder. It's not possible while that stream is still recording, converting, uploading or cutting a clip.

![Player](images/player.png)

### The player

- **Activity strip:** above the seek bar, how busy chat was and how many people watched, with dots for moments. Hover for numbers; click to jump.
- **Moments** (★ or B): one list of everything worth jumping to: title and category changes, raids and gift subs, chat bursts, the most viewers, what your YouTube moments rules found, and your own **bookmarks**. Type a note and press *Bookmark* (or press B) to mark the current time; bookmarks are saved with the recording on the server, so they show up on every device and in search.
- **Chat on the video:** *off*, *full screen only* or *always*. Drag the chat box anywhere on the picture and resize it from its corner; the place is remembered.
- **Emotes:** ⚙ in the chat bar can show emote pictures (Twitch, Kick, YouTube, 7TV, BTTV, FFZ) instead of their names. Off by default, because the pictures load from those services.
- **Seek bar:** hover it for a preview picture and the time; click or drag to jump. Previews are made in your browser from the video file, for recordings on your PC or downloaded through *Play*. When streaming from the server you see only the time, so no extra video is pulled from your host.
- **Chat search:** type in the bar above the chat to see every message from a user (switch to *Message* to search the text instead). Usernames autocomplete.
  - Click a result to jump to that moment.
  - Hits are also shown as yellow ticks on the seek bar.
  - **Me** shows your own messages. Clear the box (or press Escape) to get the live chat back.

- **Your name:** your own messages get a purple marker, and messages that mention you get a yellow one.
  - Opened from the dashboard, the player knows your name from the Twitch token.
  - Otherwise set it with ⚙ in the chat bar (remembered per browser).
- **Subtitles and translated chat** after a [PC scan](pc-scan.md): a subtitles menu next to the speed control, and a *Translated* button in the chat bar (hover a message for the original).
- **Subtitle style:** drag the subtitles anywhere on the picture, and drag their corner to make them bigger or smaller. **Aa** next to the subtitles menu sets the size, font, text colour, outline (thin, thick or shadow) and background (none, per line or a box, with colour and opacity). It's remembered in this browser, also in full screen; *Reset* puts it back.
- **Chat sync ±** nudges chat if it feels early or late. Click a chat timestamp to jump there.
- **Pop out chat** opens chat in its own window for a second screen, with the same search.
- **Keys:** Space or K (play/pause), ←/→ (5 s), M (mute), F (fullscreen, also double-click), C (chat window).

### The text view

![Text view](images/text-view.png)

Everything that was written down about a recording, on one page that loads instantly, also for long streams: **Summary**, **Spoken words** (after a PC scan), **Chat**, **Moments** and **Ask Claude**. The activity graph at the top and every time link open the player at that moment. Search within the recording filters the tab you're on.

**Ask Claude** answers a question about the stream from its summary, spoken words and chat, with times you can click (a fraction of a cent with Haiku; needs the Claude key).

![Ask Claude](images/ask.png)

## AI summaries

![Summary with extras](images/summary.png)

The **AI summaries** card holds the API key for Claude, the model, and whether every stream is summarised automatically and with pictures. It shows whether the key works and what the summaries have cost so far. Under *Also*:
- **YouTube chapters** and **Thumbnail on YouTube**: from the summary, Claude picks chapters for the description and the best picture plus a few words for the thumbnail.
- **Live check-ins** on the streamer's card while they're live: *only while the dashboard is open* (default), *always* or *off*. "Open" means a dashboard page asked for news in the last 10 minutes.
- **Weekly digest**: every Monday, last week's streams in one overview. *Write last week's now* and *This week so far* ask for one by hand; the line next to the buttons says when Claude is writing it and what came of it (for example *no recorded streams in that week*). The digests are the week buttons in the same place. From 2.3 the newest one is also on Home for a week: its headline, the first lines and which streamers it covers, with **Read the digest**.

The moments Claude picked as clips are on the streamer's [Clips tab](clips.md). Step-by-step setup, costs and the free alternative are in [docs/ai-summary.md](ai-summary.md).

## YouTube moments

![YouTube moments](images/moments.png)

Rules that look for specific moments in a recording and tag its YouTube upload:

| Rule | Finds |
|---|---|
| Chat message contains | A message (including raid/sub announcements) with that word or phrase |
| Message from user | Every message from that user |
| Chat burst | At least N messages (optionally containing a word, e.g. `LUL`) within S seconds: hype moments |
| Category or title contains | The stream's category or title, at the start or after a change |
| Streamer says (PC scan) | A word or phrase the streamer said, in the original or the translation. Needs a [PC scan](pc-scan.md) of the recording |

- **Scope:** each rule is for all streamers or one.
- **Labels:** each rule has a label; tick *in title* to also add it to the title.
- **When found:**
  - the title becomes `Streamer - Title (date) | Label | …`; the stream title is shortened if needed to stay within YouTube's 100 characters;
  - the description gets a *Moments* list with a timestamp per moment (clickable on YouTube).
- **When the scan runs:** right after the stream ends and again just before the upload, so rules you add later still apply to recordings waiting for upload. The PC uploader uses the last scan result.
- **Every hit or one per minute** (from 2.4): a rule normally counts at most once per minute, so thirty times "GG" is one moment. Click *one per minute* behind a rule to list every hit. There's no limit of 50 per rule anymore; only the YouTube description stays short (60 lines, at most 20 per label when there are more).
- **Test first:** *Test on this recording* runs the current rules on any recording and shows the title and description it would get. **Show these in the recording** also puts them in the Moments list of that (older) recording.

The scan works on chat, stream info and, after a [PC scan](pc-scan.md), what the streamer said. It doesn't look at the picture.
