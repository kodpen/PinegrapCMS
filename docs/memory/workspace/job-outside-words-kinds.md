---
name: job-outside-words-kinds
description: The one named list of the kinds of change somebody outside the team reads (ws_outside_texts_kinds()), which of them wait for a person after words from outside, and why the others do not
---

## Which kinds of change wait after words from outside?
- Those named in `ws_outside_texts_kinds()` (`includes/workspace/outside_texts.php`), a list of its own and not what the site's content rules know (`ws_content_rules_kinds()`). Asked for the mark 3 of a job's change by `ws_content_rules_stamp()` through `ws_outside_texts_waits()`; what the wait is and what lifts it: `job-outside-words-switch.md`.
- `waits`: kind => the fields that count, null for any text field. The site's pages, records, shop and files, an answer to a comment, a review or a question, an offer's message, documents and mails to a customer, what guests of a channel read.
- `goes`: kind => why it does not wait: it writes no text of its own, only the team reads it, or a rule of its own holds it (`page_publish`, `form_new`).
- Architect (2026-12-27): the kinds that wait stand as one named list of every kind whose text somebody outside the team reads.

## What does a new kind of change need?
- Its name in `waits` or in `goes` with the reason; `tests/workspace_outside_texts_test.php` is red until then. A kind in neither waits.
- A kind that stands in a list for a box (`ws_assist_area_rows()`) also in that test's last list.
- The check before a flow is turned on reads `waits` too: `workspace-flows-unread-answers.md`.

## Which switches wait?
- `opens`: those that, turned on, put on the site what a visitor wrote, as it is: a comment's `published` (a review, a question and a reply from elsewhere are the same kind), a page's `comments` and `comments_publish`. Hiding goes on at once.
- Architect (2026-12-27): publishing after words from outside waits, hiding goes on; the rule is every change by which an outsider's own text goes public.
- A visitor's file moved into an open folder is held by its tier (`change-tier-fields.md`).

## When does a task wait?
- By who reads it, not by its kind (`room`, `ws_outside_texts_task_read()`): its title waits while its channel, or a channel its card stands in, is read by guests (a guest's room, a shared channel), or its channel's board is shared by a link. A new task put into such a channel and a file on a task there (posted as a message) wait too. An ordinary team task goes on.
- The title also goes to a customer asked to approve and onto an invoice's hours, each sent by a person who reads it, and to the team's own mails and calendars.
- A task's description, notes and state are not asked: no guest reads the first two, the state is no text.
- Architect (2026-12-27): the rule is by reader, not by room.

## How does it differ from the content rules' list?
- `ws_content_rules_kinds()` says which fields the content rules are told for, and its marks 1 and 2 (`content-rules-waits.md`) hold those kinds alone. Each of its kinds is in `waits`.

## Which ways of reading a comment mark the job?
- The list "Comments", `read_site` (all or one), `read_record`, `search_records`. A tag in the instruction reads nothing. No event starts a flow by a comment. Only the list lets a job change a comment: elsewhere its id counts as guessed. (confirmed 1, 2026-12-27)

Related: docs/memory/workspace/job-outside-words-switch.md, docs/memory/workspace/job-outside-words-mark.md, docs/memory/workspace/content-rules-waits.md
