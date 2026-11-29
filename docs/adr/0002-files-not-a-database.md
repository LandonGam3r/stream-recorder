# 0002. JSON and text files instead of a database

*November 2026 (1.0)*

## Context

The target hosts often offer MySQL, but setting it up is a hurdle, and recordings are folders of big files anyway.

## Decision

All state is JSON or text in the recorder folder, written atomically and with file locks where several runs touch the same file. Search reads the text files directly.

## Consequences

Zero setup, easy backups (copy the folder), recordings readable without the app. Costs: no queries across data (search scans files; fast enough for hundreds of recordings), and file formats need their own versioning (ADR 0008).
