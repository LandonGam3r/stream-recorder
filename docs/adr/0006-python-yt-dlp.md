# 0006. The Python yt-dlp file, not yt-dlp_linux

*28 November 2026 (2.1)*

## Context

YouTube refuses its live video without yt-dlp. The recommended `yt-dlp_linux` unpacks itself into a folder and runs from there on every start; the host's malware scanner reported that as a suspicious process and threatened suspension.

## Decision

Use the platform-independent `yt-dlp` file with the server's Python (newest 3.11+ found), flag `yt-dlp_linux` red in Setup check, and offer `YTDLP = false`.

## Consequences

No self-unpacking programs on the host. Needs a Python 3.11+ on the server (most hosts have one); when there's none, YouTube is recorded from a PC or Docker.
