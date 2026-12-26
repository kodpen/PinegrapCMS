---
name: volunteer-message-reach
description: Which channels reach a volunteer: the number the SMS provider can text, SMS or WhatsApp not set up, the fall to e-mail, what the volunteer's page and Set-up promise
module: volunteer_messages
---

## What happens when the SMS provider does not text a volunteer's number?
- The call or reminder goes by the volunteer's next channel the programme allows, the e-mail as a rule. `pg_sms_reachable()` answers before the queue: a message queued to a number the provider refuses is found refused only by the general job, too late for the next channel.
- The same with SMS switched off or no provider set up.

Related: docs/memory/core/volunteer-messages.md, docs/memory/platform/sms-provider-layer.md, docs/memory/commerce/walk-in-queue-notices.md
