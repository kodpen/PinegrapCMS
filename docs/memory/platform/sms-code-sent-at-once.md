---
name: sms-code-sent-at-once
description: An SMS one-time code leaves as the request ends, after the answer, through the queue's own sender; what a server that cannot answer first does, and when the general job takes over
module: sms_codes
---

## When does a one-time code go out?
- At once: its queue row is sent as the request that asked for it ends, after the answer. Before, it waited for the general job: up to a minute, and with a job every 15 minutes about a third expired unsent.

Related: docs/memory/platform/sms-codes.md, docs/memory/platform/sms-outbox-queue.md
