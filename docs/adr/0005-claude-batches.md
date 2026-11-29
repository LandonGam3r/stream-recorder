# 0005. Claude's batch API for summaries

*26 November 2026 (1.6)*

## Context

A summary request can take minutes; the host stops long PHP processes.

## Decision

Summaries are sent to Anthropic's Message Batches API (half price) and collected on a later cron run. Quick features (questions, check-ins) use the normal API in a short worker run.

## Consequences

Cheap and host-friendly; a summary takes a few minutes instead of seconds.
