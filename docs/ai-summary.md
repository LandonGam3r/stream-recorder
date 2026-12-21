# AI summary of a stream

A written overview of a stream, so you know what happened without watching it all. It appears on the dashboard at the recording: **Summary** opens it. Every time in it (`0:18:48`) opens the player at that moment, so you can check.

**Read in a window** opens it large over the page (Esc closes it), with **Download** to save it as a text file.

There are two ways to make one:

| | Claude (default) | Chrome's built-in AI (free) |
|---|---|---|
| Where | Your server sends the material to Anthropic's API | In the browser on your PC (scan page) |
| Needs | An API key with a little prepaid credit | Chrome or Edge 138+, a strong PC |
| Reads | Speech (from the PC scan), chat, categories, moments **and pictures** | Speech and chat |
| Cost | Well under 1 cent per stream with Claude Haiku 5.5 | Free |
| Result | Headline, overview, timeline, highlights, chat, announcements | Headline, overview, timeline per 10 minutes |
| Automatic | Yes, after each stream (can be switched off) | No: you click *Summarize* |

Summaries are always written in English.

## Claude

### Set up (once)

1. Go to [platform.claude.com](https://platform.claude.com) (the Claude Console) and sign in or create an account. This is separate from a claude.ai subscription.
2. Under **Settings → Billing**, buy a little credit; $5 covers hundreds of summaries with Haiku. Max and Team plans include monthly API credits that you can claim there. You can also set a monthly spend limit.
3. Under **Settings → API keys**, click **Create key**, name it "Stream Recorder" and copy it.
4. On the dashboard, open the **AI summaries** card, paste the key and click **Save key**.

Within a minute the recorder encrypts the key into `secret/anthropic.enc`, the same way as the Twitch token: `REC_KEY` must be in your cron line or start script. It then deletes the plain copy and checks the key with Anthropic. The card shows the result (*key …abcd works*). The dashboard never shows the key again; **Remove key** deletes it.

### Settings (on the card)

- **Summarize each stream automatically** (on): after a stream ends, and after the MP4 conversion, Claude writes the summary. If the PC scan is set to *Ask me*, it waits for your choice (at most `SCAN_WAIT_HOURS`), so it can use what the streamer said. With *Skip* it's made from the chat, categories and pictures.
- **Include pictures from the video** (on): a picture every few minutes, plus one shortly after each category change. At most 48, 768 pixels wide. They let Claude see what game or scene was on screen.
- **Length:** Claude may write up to 16,000 tokens (about 40 pages of text; a summary is usually far shorter). Only what it writes is paid for.
- **Model:**
  - **Claude Haiku 5.5** (default): cheapest.
  - **Claude Sonnet 5.5**: writes better, and costs about 20 times as much (still around 10–20 cents per stream).

Any recording can also be summarised by hand: **Summarize** at the recording, or **Summarize again** under an existing summary.

### How it's made

1. **Waits** until the stream has ended, the MP4 conversion is done and the PC-scan choice is made.
2. **Pictures:** a short ffmpeg job takes them, seeking to each point, so only a few MB of the video are read, not the whole file.
3. **Sends** the material as one Anthropic *Message Batch*: a job that's processed within minutes (at most a day) at half price. The server doesn't have to wait for it, which suits hosts that end long processes.
4. **Collects** the result: every 2 minutes the recorder checks; when it's ready, it saves `ai_summary.md`, deletes the pictures and shows an alert with the cost.

The material:
- **Stream details:** title, start, length, category over time, and moments found by your rules.
- **Pictures**, each with its time in the video.
- **What the streamer said:** from the [PC scan](pc-scan.md)'s `transcript.json`, with times.
- **Chat:** with a time mark per minute. Links become `[link]`.

A 3–4 hour stream is about 60,000–80,000 tokens. Very long streams are trimmed to fit: every 2nd (4th, …) chat message is used, then fewer pictures.

### Cost

The cost of each summary is shown under it, and the card shows the total. Prices used for the estimate (batch, USD per million tokens, November 2026):

| Model | Input | Output |
|---|---|---|
| Claude Haiku 5.5 | $0.05 (prompts up to 100,000 tokens), $0.25 above | $0.25, $1.25 above |
| Claude Sonnet 5.5 | $1 | $5 |

The real charge is on your Console's usage page.

### Privacy

The material above goes to Anthropic. Under Anthropic's [commercial terms](https://www.anthropic.com/legal/commercial-terms) for the API, Anthropic may not train models on it. The chat is public on the streaming site anyway; the summary itself stays on your server.

## More from the summary (Claude)

These build on a Claude summary. Switch them on under *Also* on the AI summaries card.

| | What | Cost |
|---|---|---|
| **YouTube chapters** | 3 or more chapters (at least a minute apart) at the top of the YouTube description. The upload waits for the summary, at most 2 hours; without one it goes ahead without chapters. | none extra |
| **Thumbnail on YouTube** | Claude picks the most eye-catching picture and 2–4 words; the server puts the words on it in big letters and sets it on the video after the upload. YouTube only allows custom thumbnails on [verified channels](https://www.youtube.com/verify). Text needs PHP's GD with a font (Setup check shows it). | none extra |
| **Clips** | 2 to 6 moments of 15–60 s are listed on the streamer's [Clips tab](clips.md), where you can also rename them, let the best ones become Shorts by themselves, and switch on live clips on Twitch. *Cut clip* makes an MP4 in the recording's `clips/` folder without re-encoding; *Make Short* makes a vertical 1080×1920 version (re-encoded, a minute or two each): the streamer's face cam on top and the game below (Claude finds the face cam once per streamer from one picture; you can correct it, see [dashboard.md](dashboard.md#face-cam-for-shorts)), or the middle of the picture. Either can go to a YouTube account, private like the streams. Cut on the server while nothing records. | none |
| **Ask Claude** | Questions about one recording in its [text view](dashboard.md#the-text-view), answered from the summary, spoken words and chat. The answer arrives at the next cron run (a minute or two). | a fraction of a cent (Haiku) |
| **Ask about every stream** | One question over all recordings, and saved questions that are checked against every new stream ([dashboard.md](dashboard.md#ask-about-every-stream)). | about a cent or less per question; a saved question much less per stream |
| **Live check-ins** | Every 30 minutes while a streamer is live, a few sentences on what's going on, from the last half hour of chat, on Home, their card and in the text view's Moments. Choose *only while the dashboard is open* (the default from 2.3: no cost while nobody reads them), *always* (every stream gets them, also kept with the recording) or *off*. | about $0.001–0.01 each |
| **Weekly digest** | Every Monday, last week's streams in one overview made from their summaries, on the AI card. | about a cent |

Ask, check-ins and the digest use the normal (not batch) API, so they cost twice the batch prices below, still a fraction of a cent.

## Chrome's built-in AI (no API key)

With no API key set, **Summarize** at a recording opens the scan page in summary mode; click **Write summary**. You can also tick *also write a summary* on the scan page, so it's made right after a scan. The stand-alone `pc-tools/scan/scan.html` offers the same tick box and writes `ai_summary.md` into the folder.

- **Needs:** Chrome or Edge 138 or newer on Windows, macOS or Linux, a graphics card with more than 4 GB memory (or 16 GB RAM and 4 CPU cores), and about 22 GB free disk space. The first time, Chrome downloads its model (Gemini Nano; Phi in Edge), once.
- **How:** the model only reads a few pages at a time, so the stream is summarised per 10 minutes, then those notes become the overview and the headline.
- **Languages:** it reads English, German, Spanish, French and Japanese. For other languages it uses the English translation from the PC scan.
- **No pictures**, and less detail than Claude. Nothing leaves your PC.

## Any link or folder, from your PC

The PC tool `pc-tools/summarize` makes the same kind of summary for a YouTube video or past live stream, a Twitch VOD, or any recording folder, without the server. It recognises the speech on your PC when there are no captions, and uses Claude (key kept in Windows Credential Manager) or prepares the folder for the free summary in the scan page. See [pc-tools/README.md](../pc-tools/README.md#ai-summary-of-a-link-or-folder-summarize).

## Files

In the recording folder:
- `ai_summary.md`: the summary (Markdown).
- `ai_summary.json`: state, model, cost and source.
- `ai_frames/`: the pictures, only while a summary is being made.
- `ai_extras.json`: chapters, clips and the thumbnail choice; `thumbnail.jpg`; `clips.json` and `clips/` with cut clips.
- `ai_ask.json`: questions and answers; `checkins.json`: live check-ins; `live_clips.json`: clips made on Twitch during the stream.

In the recorder folder:
- `summary_settings.json`: the card's settings.
- `recordings/.digests/`: the weekly digests.
- `recordings/.asks.json`: questions over all recordings.
- `secret/anthropic.enc`: the encrypted key.
- `secret/anthropic_status.json`: the key check.

## When it goes wrong

The recording's line shows the state:
- *waiting*, with the reason;
- *taking pictures from the video*;
- *Claude is writing it*;
- *failed*, with the reason and **try again**.

| Message | What to do |
|---|---|
| Anthropic rejected the API key | Copy the whole key again, or create a new one. |
| waits for an API key | The key was removed, or `REC_KEY` is missing from the cron line (the system log says so). |
| Claude returned an error: … credit … | Add credit under Billing in the Console. |
| Anthropic did not get to it within a day | Rare (very busy); use **Summarize again**. |
