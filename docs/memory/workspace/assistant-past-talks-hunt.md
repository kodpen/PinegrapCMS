---
name: assistant-past-talks-hunt
description: Bug hunt of a person's past conversations with the assistants (list, search, continue, note, delete, export, two windows), 2026-12-28, six faults fixed, what was read clean and what was left (#22451)
---

## What was fixed (#22451)?
- **Delete, Continue, Save as note on an old "Now" row**: after New conversation in another window `now-7` named the newer one, so Delete took that. The row carries `begins` and a mismatch is refused (`ws_conversation_moved()`).
- **A page of the list lost**: "Show earlier" or a search on a slow connection, then a row opened, and the page never came. The list and the reading count their answers apart (`pg_assistant_conversations.js`).
- **Name changed by going on**: one whose first line holds a tag took its later part's first words ("Thank you"); a name taken back was still found by a search.
- **Rename and Pin lost**: on a part gone on with since, in an old window, both answered success and wrote on a row no list shows.
- **A line vanished**: one that was a file alone, once the file was deleted for good.
- **Delete's question** counted files that are gone as "used elsewhere".

## What was read clean?
- One person's conversation stays closed to another, an administrator included: list, search, keys, note, export.
- A right lost since: a contact proposal's values are not shown.
- 300 conversations: 10 pages, no row twice, about 27 ms a page. Words with ı, İ, ğ, ß, é are found.
- Continue with another assistant (asked once), pressed twice, from a third stale window; deletion of a continued one and of one with a request open; the look in the past by words and by days.
- Panel column at 1440 light and 390 dark (Turkish), 390 light (German); the Studio's tab at 1440 dark; the column on the Workspace at 1440 light.

## What was left?
- Arabic words are found as they are written: a word typed without its hamza finds none with it. That is the whole site's search rule (`search_words.php`).
- Not opened: the Artifact Canvas's tab and the dashboard's card. Not tried: a deletion while a real run holds its lock.

Tests: `tests/assistant_conversations_test.php`, `tests/assistant_conversation_delete_test.php`.
Related: docs/memory/workspace/assistant-conversation-continued.md, docs/memory/ui/assistant-conversations-list.md
