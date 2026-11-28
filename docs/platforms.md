# Kick and YouTube Live

Besides Twitch, the recorder can record live streams on **Kick** and **YouTube**, with chat. On the dashboard, type the channel's name and click **Add streamer**: it looks the name up on Twitch, Kick and YouTube and lets you pick (it shows where the name exists and who is live). You can also paste a link to the channel:

| Platform | Paste | Folder name |
|---|---|---|
| Twitch | `name` or `twitch.tv/name` | `name` |
| Kick | `kick.com/name` | `kick-name` |
| YouTube | `youtube.com/@handle` or `youtube.com/channel/UC…` | `youtube-handle` or `youtube-UC…` |

Everything after the recording works the same for all three: MP4 conversion, the player and text view, search, YouTube upload with moments, PC scan and AI summaries. Old Twitch recordings and streamers are not renamed.

**Test Kick / YouTube access** in the dashboard's **Setup check** checks, from your server, whether Kick, YouTube Live and the emote services can be reached, and whether Twitch gives viewer counts.

## Kick

- **Live check and video:** through the same public channel information Kick's website uses (`kick.com/api/v2/channels/…`). Kick has no ads in the video, so nothing is cut.
- **Chat:** messages, subscriptions, gifted subs and hosts/raids, read anonymously the way kick.com's own page does: the recorder asks Kick which chat service to use (Centrifugo since October 2026, Pusher before), gets a guest token and joins the chat room. Nothing to set up.
- **Viewer counts and category** are recorded like on Twitch.
- **Cloudflare:** Kick sits behind Cloudflare, which sometimes blocks data-centre addresses. If the access test shows Kick as blocked from your host, recording Kick from that server won't work; from your own computer it usually does.

## YouTube Live

- **Live check:** from the channel's `/live` page, the way a browser sees it.
- **Video:** YouTube increasingly refuses its live video to anything that isn't its own player: the playlist loads, but every piece of video answers *403*. The fix is **yt-dlp**, which solves YouTube's player challenge (with the small program **deno**). When `bin/yt-dlp` is there, the recorder asks it for the video address; otherwise it tries the page's own playlist. When the video is refused, the recorder says so once (an alert), keeps recording the chat, and tries the video again every minute.
- **Picture and sound separately:** some streams are sent as two streams, one with the picture and one with the sound. The recorder then fetches both and joins each few-second piece with **ffmpeg** while recording, so the recording has sound as usual (the log says *Picture and sound come as separate streams*). Without ffmpeg such a stream is recorded without sound.
- **From the start:** YouTube keeps the last part of a stream (often 30 minutes or more) available, so a stream you add while it's live is recorded from up to that far back. The recorder catches up in short bursts, so the dashboard keeps showing its progress and switching off works right away.
- **Chat:** messages, Super Chats and memberships (new and gifted), read every few seconds the way the live chat window does.
- **A bot check:** YouTube sometimes asks servers in data centres to sign in. The access test shows *not sure* or *blocked* then, and the streamer's log says *YouTube asks this server to sign in*. That can come and go; when it stays, record that channel from your own computer instead.
- No categories (YouTube doesn't give them on that page), so category moments rules don't apply.

### Setting up yt-dlp on the server (for YouTube video)

1. Download **`yt-dlp_linux`** from https://github.com/yt-dlp/yt-dlp/releases/latest and rename it to `yt-dlp`.
2. Download **`deno-x86_64-unknown-linux-gnu.zip`** from https://github.com/denoland/deno/releases/latest and unzip it: it holds one file, `deno`.
3. Upload both into `bin/` in the recorder folder (next to `ffmpeg`), and set their permissions to `755`.
4. **Setup check** shows *yt-dlp: found*, and **Test Kick / YouTube access** tests the whole way down to a piece of live video.

Both are single files that need nothing else installed. yt-dlp is updated often as YouTube changes things: when YouTube video stops working, upload the newest `yt-dlp` first. On hosts with a tight memory limit per process, deno may not start; recording from your own computer (`start-local.sh`, where you can install yt-dlp and deno the usual way) then works instead.

## What only Twitch has

- **Gap repair** from the VOD ([how-it-works.md](how-it-works.md#gap-repair)).
- **Ad-free recording with your login** ([twitch-token.md](twitch-token.md)). Kick has no video ads; on YouTube the live HLS has none.

## Good to know

Kick and YouTube are read through their public web pages, without an official API, the same way as Twitch. Each can change that at any time; when something breaks, the streamer's log says what went wrong, and an update usually follows.
