---
name: messages-area-sends-run-now
description: Run now on Communication › Sends works the e-mail, SMS and WhatsApp queues (#13748): bounds per queue, the 90-second time limit, the answer's counts
module: messages_sends
---

## What does Run now work?
- The e-mail, SMS and WhatsApp queues, as the general job does in one run: 10 messages each, 20 seconds for e-mail and SMS, 15 for WhatsApp (job.php's bound); the press raises the time limit to 90 seconds so a cut-off run leaves no message of unknown outcome. Its answer "Queues worked: n sent, n not sent." counts all three (`pg_messages_sends_run_totals()`).
- Architect (2026-12-06): Run now works the WhatsApp queue too. Before #13748 it left WhatsApp rows queued while the list and tiles counted them.

## Why not more per press?
- Every text or WhatsApp message is a paid call to the provider, so a press sends no more than one run of the general job.

Code: `pinegrap/messages_sends.php` (the `run_now` action). Test: `tests/messages_sends_test.php`.

Related: docs/memory/platform/messages-area-sends.md, docs/memory/platform/whatsapp-outbox-queue.md
