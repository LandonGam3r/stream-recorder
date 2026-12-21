# Clips and Shorts

Everything about clips is on the streamer's page, tab **Clips**. Per recording it lists:

- **Claude's picks:** the 2 to 6 best moments of the stream, chosen with the [summary](ai-summary.md), the strongest first.
- **Live clips:** clips the recorder made on Twitch while the stream was live (Twitch only, off until you switch it on).
- What was made from each: clips, Shorts with their thumbnail, and whether they are on YouTube.

![The Clips tab](images/clips.png)

## Cutting and uploading

- **Cut clip** makes an MP4 of the moment as it was recorded: wide, no quality loss, within seconds.
- **Make Short** makes a vertical version (1080×1920) for YouTube Shorts: the streamer's face cam on top and the game below, or the middle of the picture. It is re-encoded, which takes a minute or two. The [face cam box](dashboard.md#face-cam-for-shorts) is at the bottom of the tab.
- **Rename** changes the title before you make or upload it. On YouTube the title becomes `your title - streamer #Shorts`; the description gets the stream's date, the moment's time and a link to the whole stream when that is on YouTube.
- **Upload to YouTube** can be chosen while making it, or later. Uploads are private, like the streams.
- **Thumbnail:** each Short gets its own. Claude picks the best of five pictures from the Short, the server puts the title on it, and it is set on YouTube once YouTube has finished processing the video. YouTube allows this only on [verified channels](https://www.youtube.com/verify). It follows the *Thumbnail* switch in Settings > AI.
- Clips are cut while nothing is recording.

**Automatic Shorts** (at the top of the tab) cuts the best 1, 2, 3 or 5 of Claude's picks after every stream, and uploads them if you want.

## Live clips on Twitch

Twitch makes a clip from the last seconds of a live stream, so these have to be made at the moment itself. The recorder already reads the chat; when something stands out, it asks for a clip.

**What can start one**
| Trigger | When |
|---|---|
| Chat burst | Chat is suddenly at least four times as busy as normal for this stream |
| Words in chat | Three different chatters use one of your words or emotes within 20 seconds |
| Raid | A raid arrives |
| Gift subs | Ten or more at once |
| Big cheer | 1,000 bits or more in one message |
| Viewer jump | Half again as many viewers as a few minutes ago, and at least 50 more |
| **Clip now** | Your own button on the Clips tab while the stream is live |

**Then:**
1. Claude looks first (you can switch that off): the last two minutes of chat and a fresh picture. Worth a clip? If so, it writes the title. This costs a small fraction of a cent. Without a Claude key the trigger decides, and Twitch names the clip.
2. Twitch makes the clip, 25 to 60 seconds long. There are at least three minutes between two moments, and at most as many clips per stream as you set (5 by default).
3. After the stream, the summary judges the live clips again, now with what the streamer said and how the moment ended: *worth keeping* or *weak*.

A live clip is also a moment in your recording, so you can make a Short of it.

**Good to know**
- The clips are **public**, on the streamer's channel, with your Twitch name as the maker. That's why it's off by default and set per streamer.
- Some streamers switch clips off, or keep them for followers or subscribers. The recorder then says so once and stops for that stream.
- Twitch makes the thumbnail of these clips itself.
- Clips of a stream that has ended can only be made by the channel's owner or editors; the recorder doesn't do that.

### Connecting Twitch (once)

This is a separate approval from the [Twitch login for ad-free recording](twitch-token.md). It can only make clips.

1. Open https://dev.twitch.tv/console/apps/create (Twitch asks you to switch on two-factor login first) and fill in:
   - **Name:** anything unique, such as `my recorder clips`
   - **OAuth Redirect URL:** `http://localhost`
   - **Category:** Other
   - **Client Type:** Public
2. Open the app with **Manage** and copy its **Client ID**. You don't need a secret.
3. On the dashboard: **Settings > Twitch clips**, paste the Client ID and press **Connect**.
4. Press **Approve on Twitch**, check that the code is the same, and approve. The page shows *Connected* within a minute.
5. On the streamer's **Clips** tab, switch **Live Twitch clips** on.

The approval is stored encrypted (`secret/twitch_clips.enc`) and renewed by itself. To withdraw it: **Disconnect**, and on Twitch under Settings > Connections.

## Files

In the recording's folder: `ai_extras.json` (Claude's picks), `live_clips.json` (live clips), `clips.json` and `clips/` (what was cut, with the thumbnails).
