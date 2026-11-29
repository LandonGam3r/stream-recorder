# 0007. Joining YouTube's picture and sound piece by piece

*29 November 2026 (2.1)*

## Context

Some YouTube streams come only as separate picture and sound streams. The recorder stores MPEG-TS parts and converts them at the end.

## Decision

Fetch both playlists, and join each few-second piece with ffmpeg as it arrives, aligned to the piece's start (sound pieces can restart their clock), into MPEG-TS. The first piece's sound is decoded as a check; sound that lost its description gets ADTS headers rebuilt, or is re-encoded.

## Consequences

Everything after recording stays the same. Costs one short ffmpeg run per piece and some careful timestamp handling; HE-AAC sound needs the rebuild step.
