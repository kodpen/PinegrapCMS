---
name: conversation-timeline-hunt
description: Bug hunt of the conversation timeline's server read (conversation_timeline.php), 2026-12-19, #PRNUM: a moved task's title, raw tags in record words, an emoji cut in two; what read clean
---

## What was looked at?
- `includes/workspace/conversation_timeline.php` whole: `ws_conversation_timeline()`, the sender, the theme, every kind of `ws_conversation_timeline_tools()`, the file row, the tables, the results, the cut, the total; the panel action `ws_conversation_timeline` (`ws_action_channel()` gate). The JS was hunted in #14249 (`channel-customer-hunt.md`).
- Tests: `tests/workspace_conversation_timeline_hunt_test.php` (new), `workspace_conversation_timeline_test.php`.

## What was fixed in #PRNUM?
- A task made of a message and moved later to a private channel or to no channel still showed its title and status as a row on the card to every reader of the first channel. A task row is now drawn when the task is still in the message's channel, else only when `ws_can_see_task()` lets the reader see it.
- A task's title, a poll's options (the "… leads" and "Closed: …" line), an approval's title and a check-in's question were shown as written: a tag read as its raw token (`<#channel:5>`, `<@user:3>`) and markdown stayed. They now go through `ws_plain_line()` with tags resolved by the reader's rights (one `ws_refs_resolve()` a kind, only for tags the messages did not already bring).
- `ws_conversation_timeline_cut()` cut on code points: a card's first words or a row's name could end in half an emoji (a family, a skin tone, a flag) or a letter without its accent. The cut now falls before the whole grapheme cluster (`\X`).

## What read clean?
- The floor (`ws_channel_floor()`) on both the read and the count; deleted messages and the reader's hidden ones kept out, the total corrected for them.
- Notes gated by `ws_note_access()` and the closed lock; a bound table by `ws_wtable_for(…, 'view')`; a file no longer stored gives no row.
- Discussions are their own channels, so none of their messages reaches the strip. The first words by `ws_plain_line()` with the reader's refs. Poll and question rows give counts only, never who voted. Approval, request and ack results; a deleted writer reads "Former member".
- Size: the newest 600 messages, one query a kind of row for the whole set; no query per message.

## What was left?
- The total is a `COUNT(*)` with `deleted_at = 0`, which the `(channel_id, id)` index does not cover; on a channel of tens of thousands of messages it reads every row since the floor, once per read (60 s cache, and again on each new message). Not a fault yet; an index change is a schema question.
