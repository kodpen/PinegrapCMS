---
name: email-campaign-report-hunt
description: Bug hunt of one campaign e-mail from its draft to its report (2026-12-23, #18817): blank body, stale design, tracking codes of a copy and a test, who is mailed when groups change, stuck "Scheduled"
module: email_campaign_send, email_campaign_create, campaign_content, campaign_test_send, mail_domain_health
---

## What was followed?
- On a sandbox with a local mail catcher: New campaign, a test, two overlapping groups and an excluded one, scheduled for the next day, edited, sent by the job, read the next day (Campaigns tab, Edit Campaign, web version, visits), then made again from its HTML.
- Between the save and the send one contact unsubscribed, one was deleted, one changed their address and two were added to groups.

## What does the report hold?
- Delivered, suppressed, bounced and complained (Campaigns tab), progress and failures (Edit Campaign). There is no opened, clicked, orders or unsubscribed figure on a campaign: visits and orders are found by the `t=` code in the visitor and order reports.
- A recipient who opted out or was deleted before the send leaves the recipient list, so the total falls (6 picked read "4 / 4").

## What was fixed (#18817)?
- A plain text campaign emptied on Edit Campaign, by `PATCH /campaigns/{id}` or by Pinegrap AI mailed blank messages: refused, as on create (`pg_email_campaign_body_error()`).
- "The design was changed" and its "Take the design again" were gone after any other save, a test included, and the old design was sent: the body keeps the time it was taken (`ui/campaign-content-step.md`).
- A campaign made from an earlier one's HTML kept that one's `t=` codes and, copied from a received mail, its footer with one recipient's links: both are taken out (`pg_email_campaign_pasted_html()`). A typed code stays. An edit keeps the campaign's one code; a code is at most 100 characters, the visitor column's length.
- A visit from a test counted as the campaign's (`ui/campaign-test-send.md`).
- Edit Campaign said a contact in an excluded group does not get it: one added to it after create does. The line now says that the recipients were picked at create.
- The bounce rate left out campaigns without a send time (`platform/mail-reputation-rates.md`).
- A bulk campaign whose last recipient was marked by a run killed before the close, or was erased, stood "Scheduled" for good: the job closes it (`pg_email_campaigns_finished_query()`; manual campaigns only, so no old follow-up is made).
- Send Campaign said "sent to all recipients" when everybody had opted out: "Nothing Was Sent".
- Tests: `tests/email_campaign_report_hunt_test.php`.

## What was tried and is right?
- A contact in both groups gets one mail; an unsubscribed or deleted contact gets none; a changed address gets it at the new one; the web version shows the reader's name.

## What was left?
- Sends lists an e-mail campaign by the day it was made, not sent (#18831).
- Read in the code only: when the contact stored for a shared address moves to another one, the waiting mail goes with them and the other contact at the old address gets none (`pg_email_move_waiting_mail()`).

Related: docs/memory/platform/email-campaigns-hunt.md, docs/memory/core/email-campaign-send-hunt.md, docs/memory/ui/email-campaign-overview.md
