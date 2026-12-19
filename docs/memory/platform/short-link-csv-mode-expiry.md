---
name: short-link-csv-mode-expiry
description: The mode and expiry columns of the short link CSV file (5th and 6th): how a timed link is written and read back, a past expiry skipped, an old file read as permanent, one-time links not carried
module: short_link_redirects
---

## Which columns carry a link's mode?
- `from,to,code,note,mode,expiry`: the note (4th) is not read; mode (5th) is `permanent` or `timed`; expiry (6th) only for a timed link. Architect (2026-12-19, agent channel message 4355): leaving open timed links out of the export is a silent loss on a move, turning them permanent changes what the link means.

## How is the expiry written and read?
- `pg_short_link_csv_expiry_cell()`: `2026-12-31 18:00:00 +03:00` (site clock, seconds, UTC offset). `pg_short_link_csv_expiry_read()` reads it back to the second on any site.
- Not `pg_csv_export_time()`: its day/month order and zone abbreviation follow the exporting site's settings, which the importing site cannot know.
- Read: `YYYY-MM-DD HH:MM[:SS]` (space or `T`), then optionally `+03:00`, `+0300`, `+03` or `Z`; without an offset the importing site's clock.

## What does the import do with the cells?
- `pg_short_link_import_mode()`: an empty mode is permanent, or timed when an expiry is given; words in any case.
- Line errors (with a `lang()` sentence): `once`, any other word, an unreadable expiry or day, a timed line without an expiry, a permanent line with one.
- An expiry that has passed: the line is skipped and counted apart (`expired` in `pg_short_link_import()`'s summary, "line(s) skipped because their expiry has passed" in the result line). It claims no name, so a later line may use it.
- A line that has a cell writes `link_mode` and `expires_at`; with Replace the expiry is compared too (same address, code and expiry: skipped).
- A line with neither cell (a file from before the columns, 3 or 4 cells) adds a permanent link; with Replace it leaves the mode of a link it changes as it is.

## Why is a one-time link not in the file?
- It has no name: its address is a random token kept only as its SHA-256 (`token_hash`, `token_hint` its first 6 letters), shown once when it is made. No file can name it, so the export never writes one and an import line with mode `once` is refused.
- A used one-time link and an expired timed link are closed and never exported.

Tests: `tests/short_link_csv_hunt_test.php`. PR #16903. Related: `short-link-csv.md`, `short-link-csv-hunt.md`.
