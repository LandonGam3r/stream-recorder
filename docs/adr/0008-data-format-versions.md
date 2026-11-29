# 0008. One data format version with ordered migrations

*December 2026 (2.2)*

## Context

Stored files changed shape over time and were handled case by case in code. The SDLC framework asks for versioned data and tested migrations.

## Decision

One number for all stored settings and state (`recordings/.data-version`), and ordered steps in `server/migrate.php` that run on the manager's next run after an update, after a backup. Recording folders are not migrated; their format is kept stable.

## Consequences

Simple to reason about, one backup per update; a step can touch several files. A rollback past a migration needs the backup.
