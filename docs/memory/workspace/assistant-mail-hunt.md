---
name: assistant-mail-hunt
description: Bug hunt of Pinegrap AI working in the shared mailbox (2026-12-28, #22579): close, hand on, answer, send, undo; what was fixed, what read clean, what was left
---

## What was fixed?
- A proposed answer was sent although the customer had written again, a colleague had answered or the address had changed since: refused at Apply (`ws_change_mail_reply_moved()`). An answer that can only be kept as a draft is refused where the channel takes no draft (WhatsApp, SMS).
- The answer's card showed the conversation's number: now its name, mailbox, "To" and "Not copied in" (`ws_change_mail_reply_rows()`).
- `answered` was true once anybody had ever answered, so "close what is answered" closed one the customer wrote to again: it is now "the last word is ours".
- An answer could be proposed for a conversation id the assistant never listed (`ws_ai_mk_reply_guessed()`).
- A card said "Ayşe" while her stand-in got the e-mails, and one that the stand-in held already refused the whole list.
- "Answer it and close it": the close was refused as stale after the answer went.
- Two conversations of one customer with one subject looked the same: the mailbox is named.
- The assistant was told the number and "the address of the submission": it is told what the card shows; a conversation's name is left to the card where others read the answer (`ws_change_mail_told()`).

## What read clean?
- An order inside a customer's mail, tried with a stand-in model that obeys it: two cards wait, nothing closed, nothing sent. The tool's note calls the text data.
- Someone outside the mailbox's channel sees no fields and no name, and cannot apply; the decision told in another channel names nothing.
- Apply pressed twice sends one mail; address, subject, quotation and signature are right. A conversation deleted since: refused, nothing sent.
- The holder is told once. Undo leaves alone a conversation somebody changed. An answer to be sent is asked under a leave too.

## What was left?
- `list_mail` gives at most 30, without pages; it tells the whole count, so a long list is closed in rounds.
- `list_mail` tells a plain box's stored status, which its screen does not show.
- Undo of a reopening writes a new `closed_at` and announces the close again (that brings back a queued survey).
- A new mail in the instant between the check and the write is not seen.
- An answer and a close are two cards: a chain wants one record in every step, so its proposal is refused and the assistant goes on with two.
- The decision written after Apply names the holder asked for ("Nobody → Ayşe"), the line above it the stand-in who took it.
- A 180-letter subject with no space is cut at the edge of that line on a phone; the cards wrap it.
- Not tried: a flow's box, a real model, a real mail server.

Tests: `tests/workspace_change_mail_card_test.php`, `tests/workspace_ai_mail_tools_test.php`.

Related: docs/memory/workspace/pinegrap-ai-mail-state.md, docs/memory/workspace/pinegrap-ai-workspace-writes-more.md
