---
name: notes-screen-query-count
description: What My Notes costs to open, measured on a seeded sandbox (step SQ3, PR #17467): its list went from 3,345 queries to 54; how tags, channels, memberships and folders are read once a list, what is left
---

## What does opening My Notes read?
- Two requests: the page (`workspace_notes.php`: the panel's frame, the Workspace list, `#ws-config`) and the list after it (`api.php`, action `ws_notes`, `ws_notes_list()`).
- The Performance Log measures the page and never the list: `api.php` is not measured. A report's figure for `workspace_notes.php` is the page alone, and the list's cost shows in no report.
- `ws_notes` closes the session before it reads, so a slow list does not hold the person's other requests.

## What did it cost, and what now?
- Sandbox: MariaDB on the same machine, no opcache, 450 own notes, 113 shared, 60 channels, tags in half the notes, 8 own groups, one locked, a user-role reader:

| Request | Before | After |
|---|---|---|
| The page | 73 queries, 0.25 s | 67 queries, 0.25 s |
| The list, first load | 3,345 queries, 0.51 s | 54 queries, 0.27 s |
| The list, poll | 3,342 queries, 0.51 s | 51 queries, 0.27 s |
| A search | 699 queries, 0.26 s | 50 queries, 0.22 s |
| The list, a reader of 25 notes | 398 to 482 queries | 48 to 49 queries |

- About 0.2 s of each is PHP compiling the files (no opcache). The page's own CPU is about 0.22 s, unchanged.
- At 5 ms a query the list's queries alone were 17 s and are 0.3 s (computed, not measured).

## What was a query a note?
- Tags: each excerpt and each untitled note's name resolved its own tags. `ws_notes_present()` now resolves the tags of every listed text in one `ws_refs_resolve()` and hands the answer to `ws_plain_text()` and `ws_note_title()`.
- Folder rights: each page, file or form tagged was walked up the folder tree, two queries a level. A set reads the reader's rights once (`ws_viewer_folder_rights()`) and walks the request's tree (`ws_folder_rights_open()`). A folder missing from that tree is still asked of `ws_viewer_folder_open()`.
- Channels: `ws_channels_readable($viewer, $ids)` (`access.php`) reads the rows (`ws_channels_by_ids()`) and the memberships of the private ones (`ws_channels_can_read_ahead()`) in one query each and still asks `ws_can_read_channel()` of every channel. It holds no row (`ws_channels_hold()` does), since notes are also drawn in requests that change a channel.
- My notes and Shared with me are drawn in one `ws_notes_present()` call and split after it.
- Days off (`ws_workdays_js_config()`, every Workspace screen): four years read as one span (`ws_holiday_years()`), 2 queries for 8.

## How was "the same answer" checked?
- The JSON of the list, poll, search and single notes was compared byte for byte before and after for four accounts, with the notes lock closed and open; the page's `#ws-config` too, and its days off with yearly and New Year holidays.
- `tests/workspace_notes_query_count_test.php`: as many queries for 80 notes as for 4, and private channels and closed folders stay unnamed.

## What is left?
- The page's 67 queries are the panel's and the Workspace list's (`nav.php`), shared by every Workspace screen. Read twice there: the person's `user` row, their status row (`ws_person_status_get()`), and the user-role folder rights count.
- `ws_direct_switch_url()` (`nav.php`) asks the e-document settings' three queries to know whether Settings opens.
- `aclfolder` has `idx_user_folder` since 11.0.342 (`data/screen-read-indexes.md`).
- A tag of a discussion still reads its `ws_threads` row and its parent channel one by one.

## What would a report have had to hold?
- The queries and the CPU beside the average time of the screen, and the time of the `api.php` action behind it.

Related: docs/memory/workspace/notes-screen-opening.md, docs/memory/workspace/workspace-screen-load-cost.md, docs/memory/platform/database-answers-slowly.md
