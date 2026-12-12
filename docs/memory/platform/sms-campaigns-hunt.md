---
name: sms-campaigns-hunt
description: Bug hunt of SMS campaigns (2026-12-12): service SMS before marketing in the queue, the save's group writes checked, campaign.sent id text; what read clean and what was left
module: sms_campaigns
---

## What did the hunt fix?
- The SMS queue run took messages in plain queue order: a campaign's thousands of marketing rows held back sign-in codes and order messages queued after them until they expired. Now service kinds go first (`pg_sms_queue_lanes()`, `sms-outbox-queue.md`).
- `pg_sms_campaign_save()` ignored a failed xref DELETE or INSERT and reported the campaign as saved or scheduled; now it keeps it as a draft and fails (`sms-campaign-limit-and-labels.md`).
- The `campaign.sent` webhook field text sent an SMS campaign's id to GET /campaigns/{id}, which answers with another campaign (`api/api-sms-campaigns.md`).

## What read clean?
- `pg_sms_campaign_decide()` (lists, past and unreadable times, the text limit), the date and time round trip of the screen, Cancel Campaign and the save after the job's claim, the read-only view, the Enter key (the hidden return button saves, it never cancels).
- The job's claim (`UPDATE … WHERE status = 'ready'`), the audience pick and excluded numbers, the 6-hour expiry, consent asked again when a queued marketing message is sent.
- Contact group delete (screen and API) removes the SMS xref rows; the Campaigns tab, Delete Selected and the calendar keep the role 3 rule; GET /campaigns/sms (owner filter, cursor, one read for the queue figures).

## What was left?
- Issue #15138: ten messages a job run and a 6-hour expiry lose a large campaign's tail.
- A save of a scheduled campaign rewrites its groups after the UPDATE: a job claim exactly between the xref DELETE and the INSERTs reads no group (not reproduced).
