---
name: office-files-load
description: How the 15 files of the office editor and reader (Word, Excel, PowerPoint) are loaded since functions.php no longer names them: the one loader, who calls it, what it saved
module: office_load
---

## Who loads the office files?
- Not `functions.php` (PR #21355). It loads `includes/fn/office_load.php`, whose `pg_office_load()` brings `office.php`, `office_edit.php`, `office_new.php` and the 12 others that call each other.
- Whatever opens, edits, previews, writes or reads the text of an office file calls `pg_office_load()` before the first line that names one of their functions or constants. The second call costs nothing.
- `office_pptx_canvas.php`, `office_pptx_slides.php` and `office_pptx_write.php` were never in the list: their callers require them.

## When is one file required instead?
- Where many requests pass and only a small question is asked: `office.php` for a file's kind (a message with a file, a conversation's timeline, a field of an import file); `office.php`, `office_format.php` and `office_formula.php` for the preview's words in the Workspace's settings (`ws_screen_config()`).
- `tests/functions_manifest_load_test.php` says when such a place needs more than it requires.

## Why must nobody ask function_exists() for them?
- The question says no when nobody loaded the file, and the code then goes on without the check, silently: a workbook without its version, a document without its refusal. The guards on these functions are gone; a missing load ends with an error a test sees.

## What did it save?
Peak MB of the bare load at CI's path, Turkish, no OPcache (2026-12-26):

| Load | PHP 7.1 before | after | PHP 8.6 before | after | Ceiling |
|---|---|---|---|---|---|
| A visitor's page | 86.20 | 83.26 | 83.14 | 80.42 | 87 → 85 |
| A panel screen | 91.15 | 88.15 | 87.66 | 84.94 | 92 → 90 |
| The general job, nothing due | 91.85 | 88.91 | 88.34 | 85.62 | 93 → 91 |
| A Site API call | 148.13 | 145.19 | 139.85 | 137.14 | 149 → 147 |

Related: docs/memory/core/functions-manifest-load.md, docs/memory/platform/office-overview.md, docs/memory/platform/request-memory-limit.md
