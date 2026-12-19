---
name: mail-priority-triage-hunt
description: Bug hunt of a support conversation's priority and source and of Pinegrap AI's mail suggestion (PR #16924): what was fixed, what read clean, what was left
---

## What was fixed?
- A summary written as "- [ ] …" rang the channel's owners, and one opening a `~~~` fence turned the rest of the suggestion into code: `ws_mail_triage_line()` puts a word joiner before such a line.
- "Give it to" could name a disabled account, a room guest or an account that left the team: `ws_mail_triage_members()` offers the model only who the holder select takes.
- The "@" marks could carry the suggestion past `WS_MESSAGE_MAX`; the post was refused with no Site Log line. The draft is cut to fit and a refused post is logged.
- Words after the model's object holding a brace failed the parse; `ws_mail_triage_parse()` steps back to the last `}` closing a readable object.
- Repro tests: tests/workspace_mail_priority_triage_hunt_test.php.

## What read clean?
- Priority read from a request, the API or a row: empty, 0, 5, a word, null all read as Normal or are refused (422 on the API, "That priority is not known." on the panel); the column is NOT NULL DEFAULT 2.
- First-answer hours: empty or 0 follows Normal's, fractions are refused by the form, a box with none has no due time. Due times are wall-clock hours for every priority, as Normal's.
- An answered or closed conversation has no due time whatever its priority.
- List filter: "Any priority", a priority nobody has, the other filters and Load more (the priority is kept in the query).
- Source: source_id 0 or a plain box draws a plain label; the label says only Form, Live chat or My Account, and the page it opens checks its own rights.
- Who may set it: `ws_mail_conversation_check()` asks `ws_mail_can_answer()`; the panel action passes api.php's form token.
- Triage runs once per opened conversation, re-checks the switch, Pinegrap AI and the hold at run time, sends and changes nothing, and gives the model only the sender, subject and text (no attachments, other conversations or box settings).

## What was left?
- Urgent may be given more hours than Normal, and a plain box's conversation may get a priority over the API (the screen has no select there): product choices, not faults.
- A failed suggestion is not retried (as `mail-triage.md` says).

Related: docs/memory/workspace/mail-triage.md, docs/memory/workspace/mail-priority-source.md
