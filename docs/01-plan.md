# 1. Plan

Written after the fact (at 2.2) for a project that started in November 2026. It records what Stream Recorder is for and what it deliberately isn't.

## Problem

Streams on Twitch, Kick and YouTube are gone once they end, or only kept for a short time and sometimes muted or edited. Recording them yourself usually means a PC that stays on, or a server where you can run long-lived programs. Most people have neither; many do have a cheap web host.

## Goal

Record live streams with their chat automatically, on an ordinary shared web host or your own computer, and make the recordings easy to use afterwards: watch, search, read, summarise, clip and upload.

Success looks like this:
- a streamer goes live and is recorded from (nearly) the first second, without anyone doing anything;
- nothing is lost while the host stops and starts processes;
- one dashboard shows what's going on and what needs attention;
- it runs within a shared host's limits (process lifetime, disk IO, blocked ports);
- it's secure by default and doesn't track anyone.

## Scope

**In:**
- Recording Twitch, Kick and YouTube Live (video and chat) with relay runs from cron.
- Converting to MP4 without re-encoding; repairing gaps from the Twitch VOD.
- A web dashboard: streamers, recordings, player, text view, search, alerts, status, settings.
- Optional extras: YouTube upload, AI summaries and extras (Claude), PC scan (speech recognition and translation in the browser), PC tools.
- Running locally or in Docker as alternatives to a web host.

**Out, on purpose:**
- Tracking anyone: no usage counter, no analytics, nothing sent home (see the story, "A counter that wasn't built").
- Recording platforms where performers' income depends on live-only access.
- Discord bots, podcasts, following raids, push notifications, cloud archives, viewer accounts (decided 27 November 2026; may be revisited).

## Constraints and budget

- **Hosting:** shared hosting (cPanel, PHP 8.3, cron every minute, about 7 MB/s disk IO, processes stopped after a few minutes). Everything has to fit inside that.
- **Money:** no running costs besides the host. AI features cost cents per stream with the user's own API key and are optional.
- **Time:** a hobby project with one maintainer; maintenance must stay a few hours a month.

## Feasibility and risks

| Risk | Impact | How it's handled |
|---|---|---|
| Hosts stop long processes | recordings break | relay recording: each cron run records a while and hands over (ADR 0001) |
| Unofficial platform access changes | recording or chat stops | platform layer, access test, weekly check against the real services, quick PATCH releases |
| Host security tools flag helpers | account warning or suspension | no self-unpacking programs; documented switches (`YTDLP`) |
| Disk IO limit | slow site, host complaints | paced conversion, download speed cap, IO graph |
| Platform terms | account action | personal archiving only; documented in the README's disclaimer |

## Maintenance outlook

Expected to run for years. Maintained by one person with Claude. It depends on fast-moving outside services (Twitch, Kick, YouTube, yt-dlp) and on PHP and Python versions that reach end of life on a schedule; see [MAINTENANCE.md](MAINTENANCE.md).
