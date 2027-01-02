# How Stream Recorder™ came together

This is the story of Stream Recorder from the first idea to version 2.0.0: less than two weeks in November 2026, built by Landon together with Claude (Anthropic's AI) in one long working session. Landon decided what to build and tested every version on his own server; Claude wrote the code, the tests and the documentation. Private details (server addresses, accounts, keys) are left out.

## Why this project exists

Stream Recorder is two things. It is a tool Landon uses every day. It is also an experiment: how far can you get when an entire application is built with an AI, here Claude? Not a demo or a toy, but software held to professional standards: secure by default, tested, documented, maintained, and with far more functionality than a tool like this would normally get. Every feature, from relay recording on a cheap web host to AI summaries and face-cam Shorts, is part of finding out where that limit is.

## The idea

Landon wanted every stream of a few Twitch streamers recorded, with the chat, without leaving a PC on day and night. What he did have was a cheap shared web host: PHP, a cron job, a few gigabytes, and the usual limits. So the question was: can a shared web host record live video?

## Fighting the host (before 1.0)

Almost every first attempt ran into a limit of the host, and almost every design choice in the recorder comes from one of them:

- **The cron job ran PHP 5** by default. The cron line now names a modern PHP explicitly, and *Setup check* (later) shows which one runs.
- **Twitch chat's usual port was blocked.** Chat moved to Twitch's WebSocket address, which goes through like normal web traffic.
- **Long processes were killed**, and cron didn't start exactly on the minute. A single process can't record a three-hour stream there. The answer became **relay recording**: each cron run records for a while, and the next one takes over before the previous one stops, so nothing is lost in between. This is still the heart of the recorder ([how it works](how-it-works.md)).
- **A disk limit of about 7 MB/s** for everything the account does. Converting a big recording at full speed would choke the website, so conversion to MP4 runs paced, without re-encoding, in the background.
- **Email** was the first way to hear about new recordings. It was dropped on 22 November: the dashboard became the control centre, with alerts instead of mail.

The name got a ™ along the way, and it stayed.

**1.0.0 went public on 22 November**: relay recording, chat, lossless MP4, optional ad-free recording with your own Twitch login, optional YouTube upload, a dashboard with a disk IO graph, a player with chat replay, and documentation for web servers and local installs.

## A release a day (24–27 November)

Once the recorder ran reliably, Landon used it every day and every use brought ideas. Most days ended with one or more releases:

- **1.1–1.2:** the player got chat search, preview pictures on the seek bar and proper controls; **YouTube moments** rules find moments in a recording (a raid, a word in chat) and put them in the YouTube description.
- **1.3–1.4: the PC scan.** Speech recognition and translation run in Chrome on your own graphics card, so the server doesn't have to. A recording gets subtitles, translated subtitles and chat, and moments from what was said. A six-hour stream took about 0.7× its length, which was good enough.
- **1.5: a full security review.** Disk guard, a length cap, log rotation, *log out everywhere*, a frozen copy of the speech library with checksums, and a check in the GitHub workflow that fails if a key or a personal config is ever committed.
- **1.6–1.7: AI summaries with Claude.** The server sends what was said, the chat and a picture every few minutes to Anthropic's batch API (half price, and no long-running process, which the host wouldn't allow anyway). The very first real summary cost 12.5 cents with the larger model; with the small model it's well under a cent. 1.7 found why downloads to the PC got slower and slower: Chrome copies the whole file every time something is added, so at 20 GB every save copied 20 GB. The video is now saved in pieces and joined once.
- **1.8: the summary tool for any link.** A PC tool that summarises any YouTube or Twitch link. Then came the graphics card saga: five fix releases (1.8.2–1.8.6) for YouTube's formats, a library that dropped an option, NVIDIA libraries Windows couldn't find, and finally the discovery that Landon's card was simply too old for the speech engine. The tool now recognises such cards and goes straight to the processor.

## Planning version 2 (27 November)

Version 2 was planned as six phases, each built, tested and approved before the next. Just as important was the list of things *not* to build: Discord bots, podcasts, following raids, push notifications, cloud archives, viewer accounts. Docker was allowed only if it stayed in one tidy folder.

1. **More than Twitch.** Kick and YouTube Live, behind one platform layer, so everything after the recording (chat replay, MP4, upload, summaries) works the same. Plus storage rules: old video can delete itself while the text stays.
2. **Everything searchable.** One search over chat, spoken words, summaries and bookmarks of every recording, a text view that opens a six-hour stream instantly, viewer counts, moments and bookmarks in the player, and chat on the video.
3. **More from the summary.** YouTube chapters, a thumbnail with a few words on it, clips and vertical Shorts, questions about a stream, live check-ins and a weekly digest.
4. **Kick and YouTube chat**, and **gap repair**: holes in a Twitch recording (an ad break, a missed piece) are filled from the stream's VOD before the MP4 is made.
5. **Setup check, update notice and Docker.** What your host can do, in one list, with the exact cron line.
6. **A second security review, then the docs.** Every outgoing request now refuses private network addresses, emote pictures are off by default, and a separate HTTP test suite checks the dashboard from the outside.

Claude built each phase in a sandbox against stand-in servers that pretend to be Twitch, Kick, YouTube, Google and Anthropic, so the whole chain (a live stream with ad breaks, the VOD, the summary, the upload) could be tested end to end before Landon tried it for real.

## Meeting the real world (28 November)

The stand-ins were faithful, but the real internet had moved on:

- **Kick chat stayed silent.** Kick had retired its old chat service weeks earlier. The recorder now asks Kick which service to use and connects to the new one.
- **YouTube refused its video** to the server. The fix took four rounds: the free tool yt-dlp to get the video address; then the host refusing to run programs from its temporary folder, so yt-dlp got its own; then a format error, so the recorder now reads all formats and picks one itself. When YouTube still says no, the chat is recorded anyway.
- **A lesson about keys.** Setup check called a working encryption key "weak" and offered a new one. Changing it locked every stored token. Now a key that works is never questioned, and Setup check lists any stored secret the current key can't open.
- **A heart cut a check-in short.** `<3` in chat looked like the start of an HTML tag, and everything after it vanished. Only real tags are removed now.
- **Guides without pictures.** Cloudflare replaced error pages with its own, and pictures from GitHub couldn't be shown. The dashboard now passes the pictures through and answers errors in a way Cloudflare leaves alone.

Then Kick chat came in, YouTube recorded, and the keys were back.

**2.0.0 was released on 28 November**, six days after 1.0.0: 22 releases in all.

## A counter that wasn't built

On 28 November, with version 2 almost done, Landon wondered whether anybody was using Stream Recorder at all; GitHub showed no activity yet. He asked whether a small, hidden tick could show that someone had switched it on. Claude advised against hiding it: people run the recorder on their own servers, a public repository gets read, and a secret signal home would cost exactly the trust the project depends on (in the EU it could also count as personal data). It offered an honest alternative instead: a random install ID and a daily signal to Landon's own server, disclosed in the docs and easy to switch off.

Landon chose neither. People who don't want to be known would make sure they stay unknown anyway, he said, so he'd rather assume the tool is used than scare anyone with tracking features. That's why the README says *No tracking of any kind*. Interest shows up the honest way instead: stars, release downloads and GitHub's own traffic page.

## How it was made

- **Landon** set the direction, chose between options, and tested every version on his real server with real streams. His bug reports came with logs and screenshots, which made most fixes quick.
- **Claude** wrote the code, built a test setup with stand-in servers, and kept the documentation in step with every change. By 2.0.0 there were about 250 automated checks, run on every commit.
- **Nothing was built without a go.** Bigger changes started as a written plan with the decisions that needed making; small findings were fixed straight away.
- **Speed.** Landon worked in software development ten years ago; he reckons a project like this would have taken him months back then.
- **Plain language** in the dashboard and the docs: what something does and what to do about it, without jargon.

## Version 2.1: a new look (28 November, evening)

With 2.0.0 out, the dashboard had become one very long page. Landon asked for ideas, and Claude drew a few screens of a redesign first, as a canvas to react to: a home page with big buttons, a card per streamer with their picture, a page per streamer, and a status page like the ones big websites have. Landon approved it the same evening, with his own additions: the copyright line in the footer and the back-to-top button kept.

2.1 brought:
- **Pages** instead of one long page, each with its own address, so the browser's back button works.
- **Streamer pictures and banners** from Twitch, Kick and YouTube, and a **preview picture** of every recording.
- **A status page** with 60 days of history per part of the recorder, and the overall status in the header: *All Systems Operational*, or yellow and red with what's wrong.
- **Shorts with the streamer's face cam on top** and the game below. Claude looks at one picture of the stream to find the face cam, once per streamer; you can redraw the box by hand on the streamer's page.
- **This story**, linked from the README.

Landon then tested the new design side by side with the old one and sent a list: the header should follow the drawn concept more closely, the alerts card was too small, Twitch pictures didn't load, a sentence still pointed at a list that had moved to a tab, the footer button was a few pixels off, the page jumped on every refresh and closed whatever you had opened, and *Write now* for the weekly digest seemed to do nothing. His logs also showed a YouTube recording without sound: YouTube had offered a sharper picture-only version, and the recorder took it. All of it was fixed the same evening.

The sound took one more round. The next test recording came out silent again, and this time the log said why: YouTube sent that stream's picture and sound as two separate streams, with no version that had both. The recorder now fetches both and has ffmpeg join every five-second piece as it arrives, so everything after the recording stays the same. The same log showed a second problem: YouTube keeps the last 40 minutes of a stream available, and the recorder tried to fetch all of it in one go. While it did, the dashboard thought the recording had died and switching off took minutes. Catching up now happens in short bursts. The joined recordings then made the MP4 conversion fill its log at megabytes a minute: YouTube's sound pieces each restart their clock at zero, which the test pieces hadn't done. Each piece is now lined up at its own start, and a conversion log can't grow without limit anymore.

The next recording converted fine but still played without sound, and the browser player stayed black. A one-minute sample from the server answered it: YouTube had sent its low-rate HE-AAC sound, and the frames had lost the description that tells a player what they are. Every decoder guessed and got it wrong. Giving each frame its description back made the sample play perfectly, in Chrome too. The recorder now prefers YouTube's plain AAC sound, checks the first piece of every recording and repairs the sound itself when needed. A repair command fixes recordings made before that. The first recording with good sound then showed one more thing: its chat ran after the video had ended. The chat was right; the video was wrong. YouTube keeps the last half hour or so of a stream available, the recorder started at the oldest piece, and it never caught up with the live point. Recordings now start live, unless the stream has only just begun. With that, YouTube recording worked end to end: picture, sound, chat in step, and a PC scan that understood every word.

Then an email from the web host: its security scanner had found a "suspicious process" in the account, with a warning that the account could be suspended. It was yt-dlp, started by the recorder itself. The version recommended earlier unpacks itself into a folder and runs from there every time, and that morning's fix had moved where it unpacks, out of the folder where the host blocks running programs. To a scanner, that pattern looks like malware. Claude explained what had happened, owned the part its own fix had played, and laid out options without changing anything. Landon switched yt-dlp off and asked the host, who confirmed yt-dlp itself is fine. The recorder now uses the plain Python version of yt-dlp, which doesn't unpack anything; Setup check warns against the other one; and a setting switches yt-dlp off entirely. Two of the causes are typical of software in general: the Twitch pictures were read one level too deep in the answer, and the digest worked fine but found no streams in the week it was asked about, without telling anyone.

Twitch and Kick needed nothing more; Landon tested them again and called them ready. **2.1.0 was released on 29 November.**

From here on, this story is updated with every release. Next up is 2.2: the groundwork for maintaining the app for years, following a development framework Landon set up for all his projects, with one rule added along the way: experiments are free; the process is for what ships.

## Version 2.2: built to last (29 November)

2.2 has almost nothing new to look at, on purpose. Landon had written a development framework for all his projects, seven phases from planning to maintenance, with one demand running through it: an app has to survive its own updates and the world changing around it. He asked Claude to apply it to Stream Recorder and to say first what that would mean, before changing anything. The answer was a list: the documents a project of this size should have, the parts of the app that weren't ready for years of updates, and four questions only he could answer. He answered them in one message: raise the PHP minimum, keep the to-do list in GitHub Issues, and yes to static analysis and a weekly check against the real services.

First came a maintenance guide: everything the app depends on, when each of those stops getting security fixes, and what to check when. Landon read it through before saying go. Then Claude wrote down what had so far lived only in the conversation: a plan, the requirements, the design, and eight short records of the big decisions and why they were made.

The most important piece is the one you'll never see working. What the recorder stores, the streamer list and the state of every recording, now has a format number. When an update changes that format, the first cron run makes a backup and updates it step by step, before any recording starts. A test takes data as 2.1 left it, puts the new version on top, and checks that every streamer, setting and recording is still there. Around it came the rest of the groundwork: tests on three PHP versions, Dependabot to propose updates, a release that builds itself with a checksum, and every Monday a check that follows a real Twitch stream down to a piece of video and opens an issue when a service changes.

Static analysis, a program that reads all the code looking for mistakes, found nothing serious but a few untidy corners, and one fact about itself: it reported two variables as unused that the code clearly uses. Claude reproduced that in a ten-line file before believing either side. Writing the weekly check turned up something real too: the recorder assumed Twitch always gives full web addresses. It does today; now it doesn't have to.

## Version 2.3: looking outward (1–2 December)

With the groundwork done, Landon looked at the app from the outside: how would someone find it, and how does it compare? Claude looked up the best-known similar projects. There's a well-loved archiver for Twitch only that needs four containers and a database, a Twitch recorder with chat and metadata, a YouTube-only one, desktop apps, and a paid cloud service that records eleven platforms. None of them runs on an ordinary web host, records chat on Twitch, Kick and YouTube alike, fills in ad breaks afterwards, or reads every stream back with AI. The search also turned up a commercial service with almost the same name. Landon decided to keep the name: Stream Recorder stays a free hobby project, and if the name ever becomes a problem, it can change.

The first new features came from using the dashboard every day. Claude drew three ways to show what's running and what just happened in the header; Landon picked parts of each: the pill from the first, the progress line from the second, and for alerts the status pill that grows a second part. New alerts now stand out on Home and on the Alerts page in the same way, and the weekly digest got a place on Home instead of only a button in the settings.

Landon also asked whether live check-ins, which ask Claude every half hour during a stream, had to run when nobody was looking. They didn't: they're now made only while the dashboard is open, unless you choose *always*. It was also the first time the 2.2 groundwork was used for real: the old on/off setting needed a new form, so 2.3 ships the second data migration, tested on copies of both 2.1's and 2.2's data. **2.3.0 was released on 2 December.** Within the hour Landon noticed the header no longer stayed at the top when scrolling: one line added for the new progress bar had quietly replaced the header's own positioning. 2.3.1 fixed it the same night, with a check that would have caught it.

The next morning a real problem came in: a 2½-hour Twitch recording that wouldn't convert. Three attempts of three to six hours each, all stopped by the host, and a log of twenty thousand identical lines. The numbers in the log gave it away: the video's clock jumped forward by 4 hours 30 minutes, exactly how long the stream had been live when the recording started. Three commands Landon ran on the server showed why. Twitch had started sending this channel in a newer format, and the newer ffmpeg on the server measured each part's length as its end time on the stream's clock. Claude reproduced it with a 40-second test video that came out 17 minutes long, and 2.3.2 had the recorder tell ffmpeg each part's length itself.

Two weeks later, moving recordings to his PC, Landon found that they wouldn't play properly in MPC-HC or VLC, while the dashboard played them fine. The cause went back to an early decision: to keep ffmpeg's memory low on the host, every recording was written as a fragmented MP4, thousands of small blocks with no overall index. A small script that read only the file's structure counted 30,319 blocks in one 8-hour stream. Claude measured what a normal MP4 would cost in memory, about 570 MB for that stream, and Landon looked up his host's limit: 2.9 GB. So 2.3.3 makes normal MP4s whenever they fit in about a third of that. For the recordings already on his PC, Claude wrote a tool that gives a fragmented file a normal index in place, without copying the video, checked packet by packet against ffmpeg that nothing else changed, and made it undoable. The same release fixed live check-ins that stopped mid-sentence: the newer Claude models think before they answer, and that thinking had used up the room the answer was given.

The fix tool had a flaw of its own. Within the hour, Windows Explorer crashed whenever Landon right-clicked a fixed recording. The tool had left the file labelled as fragmented and full of unused blocks; VLC didn't mind, but Windows' own reader did. 2.3.4 made the result indistinguishable from a normal MP4 that ffmpeg writes itself, down to the order of its tables, and checked that byte for byte. The lesson was an old one: comparing with the reference beats "it plays here".

Three days later Landon noticed that gap repair hadn't filled a single second in three streams, while the log blamed subscriber-only VODs on a channel that had none. The holes were all the first seconds of the stream, before the recorder joined, and Twitch dates its VOD a few seconds after the stream's official start. To the repair, the hole began before the VOD existed, so it skipped it quietly. 2.3.5 starts such a hole at the VOD's first second, keeps trying a VOD that isn't ready yet instead of giving up at once, and logs Twitch's real answer instead of a guess.

A bigger idea went on the list for later: if the platforms ever make direct recording impossible, record through a real browser on a rented server, the way Landon used to do by hand with a screen recorder.

## Version 2.4: more to do with a stream (21–22 December)

2.4 began as three things and ended as eight. Landon's own list kept growing while he used the app: choose the quality per streamer, because he had found a channel that streams in 1440p and the recorder only ever got 1080p; ask one question over every stream; and then a twist on that. If the answer is "that hasn't happened yet", why not keep the question and let every new stream answer it? It costs almost nothing, because a new stream is read once for all waiting questions together.

The clips took the most thinking. Landon wanted clips on Twitch without lifting a finger. Twitch allows that only while a stream is live, and decides what's in it: the last seconds before you ask. So there's no time to think, while the good picks after a stream come precisely from having seen all of it. He asked whether a live decision could come close, and the answer became two steps. The recorder notices that something stands out, in the chat it is reading anyway; Claude gets a few seconds, two minutes of chat and one fresh picture to say yes or no. After the stream, with hindsight, it judges its own live choices again.

Two older complaints turned out to have one-line causes. The clip buttons that "did nothing" were rebuilt by the page in the very moment they were pressed. And the missing moments in an old recording were a limit of 50 from version 1.2, made for a YouTube description that had long since got its own.

The disk budget had been waiting since the day a host stopped three conversions in a row. Every job had its own speed limit, and nobody added them up. Now one part of the recorder does: it picks a speed that fits, and once a second it checks what a job really uses and holds it for a moment when a recording or the website needs the room.

For phones Claude had drawn three ways to get around and recommended the tab bar everyone knows. Landon picked the floating one.

A test caught the best mistake of this version: with live clips switched on halfway a stream, perfectly normal chat looked like an explosion, because the recorder didn't know yet what normal was. It now listens for three minutes first.

Landon tested 2.4 over the holidays, and on New Year's Day he missed one line of his own: "hahahhaa", typed at 17:23:47, there in someone else's chat log and not in his. It was the only chat message missing out of 2,161. That one laugh led to a flaw as old as the recorder itself. Since the first version a fresh run takes over about every minute, and it said "ready" as soon as it had asked to enter the chat room, not once it was in. In a test with a slow chat room, 72 of 403 messages fell into that crack; after the fix in 2.4.1, none. The same round turned up a way gap repair could fail without saying why: it did not know the newer format in which Twitch now also stores VODs.

## In numbers (at 2.4.1)

| | |
|---|---|
| From first question to 2.4.1 | about six weeks (first public release 22 November, 2.4.1 on 2 January) |
| Releases | 32 (1.0.0 … 1.8.6, 2.0.0 … 2.4.1) |
| Commits | about 95 |
| Code | about 20,500 lines: PHP ~15,100 (including the dashboard and the tests), player and scan pages ~3,300 (HTML, CSS, JavaScript), Python ~2,100 (PC tools) |
| Documentation | about 38,000 words: 21 guides, 8 decision records, the changelog and this story |
| Automated checks | 424 unit checks, 82 HTTP checks and 38 upgrade checks (from 2.1's and 2.2's data), on PHP 8.3 to 8.6 with every commit, plus static analysis and a weekly check of the real services |
| Platforms | Twitch, Kick, YouTube Live |
| Conversation | one long working session of about 300 turns between Landon and Claude |

This table is updated with every release.
