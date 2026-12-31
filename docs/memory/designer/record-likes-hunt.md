---
name: record-likes-hunt
description: Bug hunt of the like of a record (2026-12-31): a blank record beside a long script, a button that carries the number, a count shown when not empty, the page's separators, the Preview; clean, left
module: record_likes
---

## What was fixed?
- With Likes on, a member read a blank record when the design held an inline script of some ten thousand characters with a "<" before a letter and no ">" after it: `pg_comments_like_pressed_class()` ran out of PCRE's stack and gave null. The pattern is possessive now, and null leaves the HTML as it was. The comments widget shares it.
- A link or button whose own words are `record_like_count` did not follow a press, and with "Hide when empty" it was cut out while nobody liked the record, so nobody could be the first. It carries `data-pg-record-like-count` as any count does; the script writes the number beside an icon and keeps the icon.
- An element with "Show only when a value…" `record_like_count` "is not empty" stayed away until the page was loaded again. Alone on its element, that is now the condition `record_has_likes`.
- A form's own field named `record_like_count` was overwritten by the script with the number of likes.
- Where the pages are in another language than the panel, 1,234 became 1.235 after a press: `record_like.php` calls `pg_visitor_request(true)`.
- The designer's Preview drew the like of the person who works there, whichever visitor was chosen: `pg_record_like_mode()` and `pg_record_like_state()` ask `pg_preview_as_viewer()`.

## What read clean?
- In a browser: like, take back, reload, the back button, two tabs with different states, a double press, Enter held down, the limit, a visitor who signs in and comes back, no connection, a failed save, six presses at once.
- The designed list with a page break and many equal numbers, the classic list by likes; one query for the likes of 50 cards.
- A deleted record and a deleted account leave no like; a record that is gone takes none. An import taken back removes only accounts nobody signed in to, which have no like.
- `like_count` of the API in the list, on one record and in the answers to a create, an update and a restore.

## What was left?
- A list of 50 records asks one query a record for its structured data (title and description fields), likes or not.
- Other value conditions on the number ("is greater than 9") follow at the next load of the page.
- After the last day a control that carries the number gives its place to "Voting has ended.": the number stays only where it stands in an element of its own.

Related: docs/memory/designer/record-likes-rules.md, docs/memory/designer/record-likes-page.md, docs/memory/designer/record-likes-lists.md, docs/memory/designer/likes-contest-hunt.md
