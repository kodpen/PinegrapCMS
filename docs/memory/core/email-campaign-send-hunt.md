---
name: email-campaign-send-hunt
description: Bug hunt of e-mail campaign sending and scheduling (PR #16183): guest unsubscribe link, follow-ups of a guest's mail, joined-group opt-out at the send; what read clean, what was left
module: email_campaign_send
---

## What was the area, and what was read?
- `includes/fn/email_campaign_create.php`, `email_campaign_recipients.php`, `email_campaign_schedule.php`, `email_campaign_send.php`, `campaign_test_send.php`; `add_email_campaign.php`, `edit_email_campaign.php` (save, test), `send_email_campaign.php`, `email_campaign_job.php`, `create_auto_email_campaigns()` (`includes/fn/mail.php`), POST /campaigns and /campaigns/{id}/schedule.

## What was fixed (PR #16183)?
- A commercial automatic campaign's HTML page for an address without a contact (a guest's order) had no "Update email preferences" / "unsubscribe" links: the footer asked for a contact. Now `pg_auto_campaign_commercial_footer_html()` always adds them; the send fills `<email_address_id>` per address, as the plain text footer and the flows do.
- The profiles that follow an automatic campaign (`email_campaign_sent`) got only the recipient's contact id; for a guest's address (contact 0) no follow-up was made. Now `pg_email_campaign_create_follow_ups()` passes contact and address (`pg_email_campaign_follow_up_action()`), from the job and Send now.
- A commercial "joined a contact group" mail scheduled for later went out to a contact who unticked that group before the send time; now read at the send (`core/auto-campaign-group-opt-out.md`).
- Tests: `tests/email_campaign_send_hunt_test.php`.

## What read clean?
- Recipient pick: opt-in per purpose, excluded groups by lowercased address, each address once with its first contact, the entered address; group counts and the empty-list note.
- Send-time opt-out (global, the campaign's lists, address rule, İYS, bounces), claims, retries and the finish counts of Send now and the job; the schedule label; the automatic start time (before/after, send time); the database time zone follows PHP's (`init.php`).
- Test send: own address plus five, deduplicated, marked subject, merge fields, plain text footer, hourly limit.

## What was left?
- A follow-up is still made after a recipient was given up (failed delivery): "campaign sent" counts it.
- A follow-up profile's campaigns are not read against the joined group of the campaign they follow (their action is `email_campaign_sent`).

Related: docs/memory/core/email-campaign-send.md, docs/memory/core/email-campaign-send-opt-out.md, docs/memory/platform/email-campaigns-hunt.md
