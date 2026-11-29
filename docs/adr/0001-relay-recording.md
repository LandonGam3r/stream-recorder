# 0001. Relay recording from cron

*November 2026 (1.0)*

## Context

Shared hosts stop long-running processes and only offer cron. A stream can last hours.

## Decision

Each cron run records for about a minute (between `MIN_RUNTIME` and `MAX_RUNTIME`) and hands over to the next run, which starts before the previous one stops. State (last segment number, timeline) lives in `state.json`, so a run can be stopped at any moment.

## Consequences

Works on hosts that allow nothing else. Costs some complexity (hand-over files, overlapping runs) and makes a run's log busier. The same pattern is reused for other long jobs (chat listeners, catch-up in bursts); heavy work like conversion runs as detached ffmpeg instead.
