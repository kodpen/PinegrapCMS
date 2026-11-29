---
name: panel-page-load-steps-2
description: Plan panel-page-load, PL2c: the Communication row's unread count without the whole Workspace module, the seventeen functions that move into frame.php, where it breaks, the tests
---

## Where is the plan?
- `panel-page-load.md`; `FR`, "the module" and PL2b: `panel-page-load-steps.md`.

## PL2c: why a step of its own?
- After PL2b a person who sees no mailbox loads nothing whole in the frame. A person who sees one still loads the module on every panel page, for the count on the Communication row (`pg_messages_mail_unread()`, `includes/fn/messages_area.php`; `output.php` 4501). The owner's own site is such a site.
- The count is not kept a minute (`panel-page-load.md`, "What is not covered?"): it is asked on every page, so what it calls moves.
- Both moves in one PR would pass the step size: PL2b moves about 150 lines of function bodies, this step about 280.

## PL2c: what changes?
- `pg_messages_mail_unread()` requires `FR` alone. Moved into `FR` word for word: `ws_mail_unread_count()`, `ws_mail_reads_ready()`, `ws_mail_unread_sql()`, `ws_mail_read_floor()`, `ws_mail_read_mark()` (`mail_reads.php`); `ws_mail_list_where()`, `ws_mail_list_channels()` (`mail_list.php`).
- Moved with them: `ws_mail_remind_ready()`, `ws_mail_remind_read()`, `ws_mail_remind_hidden_sql()`, `ws_mail_remind_woken_sql()`, `WS_MAIL_REMIND_LATER` (`mail_remind.php`); `ws_mail_drafts_ready()`, `ws_mail_drafts_excluded_sql()`, `WS_MAIL_DRAFT_STATE` (`mail_drafts.php`); `ws_mail_plain_box_ids()`, `ws_mail_box_is_support()` (`mail_status.php`); `ws_mail_send_ready()` (`mail_send.php`); `ws_search_like_sql()` (`commands.php`).
- The list is the call closure of `ws_mail_unread_count()` read on 2026-11-29. It is read again from the code as it stands: a function the closure has gained moves too, one it has lost stays.
- The `mail` case of `includes/dashboard/v2/cards.php` asks `ws_mail_reads_ready()` from `FR` and no longer needs the module for its gate; the card itself (`pg_dashboard_v2_card_mail()`) keeps its own load.
- `ws_mail_list_where()` is the Incoming e-mail list's filter: it stays one function, read by the list (`ws_mail_list()`) and by the count. Its old home says in one comment line where it went.

## PL2c: where does it break, and which test?
- As PL2b: a guard on a moved name standing for the whole module (`includes/fn/whatsapp_reply.php` 486 asks `function_exists('ws_mail_send_ready')`, after its own load of the module), a constant left behind, a function defined twice.
- A count that differs: with a mailbox holding read, unread, snoozed and draft conversations, the Communication row's number, the dashboard card's "N unread" and the Incoming e-mail list's unread rows are the same before and after, for the administrator and for a member who reads only one of two boxes.
- Red first: PL2b's closure test covers the new functions as they arrive; a case that the frame of a page that is not the Workspace's, for a person who sees a mailbox, includes no file of `includes/workspace/` but `access.php` and `FR`.
- By hand, in the PR: PL2b's tour again, and the frame's load on a site with a mailbox before and after (files included, time with and without an opcode cache).

Related: docs/memory/plans/panel-page-load.md, docs/memory/plans/panel-page-load-steps.md
