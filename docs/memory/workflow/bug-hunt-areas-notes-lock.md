---
name: bug-hunt-areas-notes-lock
description: Bug hunt in the notes lock (2026-11-29): note_lock.php, the PIN, wrong tries, search, channel and API readers; what was found and read clean
---

## What did the hunt read?
- `includes/workspace/note_lock.php` and its readers (search, channel share, API, export, preview). Findings follow.
