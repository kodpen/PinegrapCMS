---
name: mail-failed-notice-link
description: Where the bell's "An e-mail could not be sent" leads (#20061): that message in Communication › Sends, several to the failed ones of 90 days; what the screen says when it is gone
module: messages_sends_message
---

## Where does the notice lead?
- One message: `messages_sends.php?message=<mail_outbox id>`, that row alone with its Retry and Delete, whatever its age and state. Several: `messages_sends.php?channel=email&state=failed&period=90`.
- The bell, its drawer and the API all read the address from `pg_notification_display()`; old notices got it too, as nothing is stored. An invoice's own notice (`order_total` = `erp_invoice`) keeps its address.
- Before, both opened the bare `mail_queue.php`, which goes on to Sends with the last 7 days and every state: an older message was not in the list, a new one stood among everything sent.

## How is one message read?
- `pg_messages_sends_filters()` takes `message` and then reads no other filter; `pg_messages_sends_branch_sql()` leaves the e-mail queue branch alone with `mail_outbox.id = ?`. The list's own reads and the press of Retry keep it.
- The screen leaves its filters and search out beside it. Only managers and above: for a campaign maker the value is dropped, and the queue branch stays closed.

## What does the screen say when it is not there as failed?
- Over the row (`pg_messages_sends_message_note()`): failed, sent since, waiting or being sent again, or stopped as the address bounced; with "All failed e-mails".
- No longer kept (`pg_mail_queue_sweep()`: failed 30 days, sent 7; or deleted by hand): a line says so, and the failed ones of 90 days are listed instead.
- The failed list of 90 days empty: "No failed e-mail is left here: …" (`pg_messages_sends_none_failed_note()`).

Test: `tests/mail_failed_notice_link_test.php`.

Related: docs/memory/platform/messages-area-sends.md, docs/memory/core/mail-queue-permanent-errors.md
