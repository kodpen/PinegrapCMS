---
name: email-campaign-report-hunt
description: Bug hunt of one campaign e-mail from its draft to its report (2026-12-23): what the figures count, who is mailed when lists and addresses change before the send, what read clean
module: email_campaign_send
---

## What was the area, and what was followed?
- One campaign as a shop meets it: written, tested, sent to two overlapping groups, edited an hour before the send, read the next day (sent, visits, orders, bounced), then sent again from a copy.
- Between the save and the send one contact unsubscribes, one is deleted, one changes their address and one is added to the group.

Related: docs/memory/platform/email-campaigns-hunt.md, docs/memory/core/email-campaign-send-hunt.md, docs/memory/ui/email-campaign-overview.md
