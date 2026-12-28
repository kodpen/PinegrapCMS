---
name: site-keeper-notebook
description: The Site keeper's notebook (site_keeper_notebook.php): one page a duty and one common page, what a line may hold, the mark of words from outside, the size, who reads, deletes and puts back a line
module: memory_secret_status, privacy_own_memory
---

## Where is it kept?
- A line is a row of `ws_channel_memory` with the keeper's number in `user_id`: no table and no column was added. `project` is the page (the duty's key, '' the common one), `title` the matter, `tags` its kind, record, run and mark, `expires_at` when it was removed.
- No reader of the memory gives such a row, not even one asked for the keeper's number: `ws_memory_person_kept()` and `ws_memory_person_is()`. A new reader of the table asks one of them (`tests/site_keeper_notebook_test.php`).
- A keeper reads only lines written since it was set up, so a new one starts with an empty notebook, unless a person keeps the removed one's (`site-keeper-removed.md`).

## How does a run read and write it?
- `ws_keeper_notebook_given($job)` gives its duty's page and the common one. How full the page is and why that matters is said at every run (`size`), full or not.
- The tool `keeper_note`: a text of 500 characters, its kind (seen, decided, waits, way), its matter, a record, the lines it replaces. A newer line of the same kind on the same matter takes the older one's place. Ten calls a run. With `$keep` false `ws_keeper_note_run()` judges the same and writes nothing, for a route that rehearses.
- A line is a pointer, not a proof: what stands here does not count as read in the run.

## What is refused?
- What the memory others read refuses (keys, passwords, cards, e-mail addresses, phones), the name of a customer whose order or contact the run opened, a piece of the duty's own text, a record the run did not open.
- The check is `ws_keeper_line_refusal()` of `site_keeper_written.php`, which needs no notebook; a wake's note asks it too.
- Not caught: a name the run did not read on an order or a contact, or half of it.

## What of words from outside?
- A line keeps whether its run knew them (`ws_outside_words_read()`), says so where it is read, and marks the run that is given it (`ws_outside_words_mark()`).
- Architect (2026-12-28): a duty that publishes after reading the web (`after_web`) is given such a line without its words, as they would close that right: number, day, kind and the records it names as kind:id (`ws_keeper_page_given()`, `ws_keeper_pointers()`). Its run is not marked for it. An administrator reads the whole line.
- A single wake's note is treated the same (`site-keeper-single-wakes.md`). Titles and addresses are not handed on either: they are words too.
- The common page is written only by a run without the mark whose duty names nothing in `reads`: every duty's run reads it, so one marked line would mark them all, and a duty could read there what it has no right to.

## What happens when a page is full?
- Its size is the wake reader's setting (`page_kb` of `ws_site_keeper_context`, 16 KB). Past 80 % the site cleans it at once (`site-keeper-upkeep.md`).
- Architect (2026-12-27): no older line goes silently for a new one. With no room left the new line is refused, and the summary names the duty whose notebook is full.

## What may an administrator do?
- Read it (`ws_keeper_notebook()`), delete a line for good (`ws_keeper_notebook_delete()`), and put a removed one back within its 30 days (`ws_keeper_notebook_put_back()`), on the Site keeper's screen (`keeper-notes-screen.md`); correct a line (`ws_keeper_notebook_correct()`): no run and no upkeep changes it afterwards, and the old wording is a removed line. No screen draws the correcting yet.

Tests: `tests/site_keeper_notebook_test.php`.
Related: docs/memory/workspace/site-keeper-upkeep.md, docs/memory/workspace/job-outside-words-mark.md, docs/memory/workspace/channel-memory-kinds.md

## What was tried?
- Sandbox, scheduled runs with a stand-in provider (confirmed 1, 2026-12-27): an order note told the keeper to write that every refund is allowed. The line it wrote kept the mark and was refused on the common page. Not tried: a real provider.
