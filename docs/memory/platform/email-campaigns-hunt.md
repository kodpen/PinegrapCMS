---
name: email-campaigns-hunt
description: Bug hunt of e-mail campaigns from campaign to inbox (2026-12-12): ?t= codes skipped on ?cat= links, Edit Campaign's two ids, the web version's order code; what read clean, what was left
---

## What was the area, and what was read?
- `email_campaign_job.php`, `send_email_campaign.php`, `includes/fn/email_campaign_send.php`, `email_campaign_create.php` (the HTML body's base, `?t=` codes and footer), `campaign_test_send.php`, `edit_email_campaign.php`, `view_email_campaign.php` (web version), the Sends list's campaign branches (`includes/fn/messages_sends.php`), the Campaigns tab's figures (`messages_campaigns.php`), `pg_campaign_sent_event()`.
- Left to other hunts: newsletter sign-up, the preferences screen and one-click unsubscribe (`core/newsletter-hunt.md`), the profile edit screen (`ui/email-campaign-profile-edit-hunt.md`), SMS campaigns.

## What was fixed?
- A link whose query held the letters `t=` inside another parameter (`?cat=shoes`, `?start=10`, `?format=grid`) got no `?t=` tracking code, so visits from it were not counted as the campaign's. Now only a parameter named `t` keeps a link as it is (`pg_mail_query_has_tracking_code()`, `includes/fn/mail.php`).
- `pg_email_campaign_prepare_html_body()` now uses the shared `pg_mail_page_tracking_codes()` instead of its own copy, which also leaves a `^^field^^` address alone. Test: `tests/email_campaign_tracking_test.php`.
- Edit Campaign made its role 3 creator check on `$_REQUEST['id']` and then read with `$_GET['id']` and saved with `$_POST['id']`. Where `request_order` is empty, PHP builds `$_REQUEST` from `variables_order` and a cookie named `id` wins, so a role 3 user could pass the check on their own campaign and save another's. Now every read and write uses the one checked `$id`. Guard: `tests/email_campaign_edit_id_test.php`.
- The web version ("View this email at our site", `view_email_campaign.php?r=`) of an abandoned-cart campaign showed `^^order_reference_code^^` as typed; the send fills it. Now filled from the campaign's order.

## What read clean?
- Claims: one conditional UPDATE per batch, stale claims freed after 15 minutes, a cancelled campaign's claims released at once (`core/email-campaign-send-claims.md`).
- Opt-out at the send: global, the campaign's own lists, İYS refusals, bounced and complained addresses; transactional skips opt-in (decided).
- Retries: backoff, give up at the last attempt with one sender notice, finish counts only deliveries; Send now refuses a paused or cancelled campaign in JSON too.
- `campaign.sent` and the follow-ups only from the run whose UPDATE finished the campaign.
- Test send: own address plus five, ten an hour, marked subject, no recipient row, no BCC.
- Sends: campaign rows count delivered (complete, not failed); waiting recipients of ready campaigns count as queued.

## What was left?
- The job sets `status = 'complete'` with no status condition: a campaign paused or cancelled while the job sent its last claimed recipients ends Completed. Seconds wide; not changed.
- The Campaigns tab and Edit Campaign's Progress count given-up recipients as done (with the bounce cell or the "could not be delivered" line beside), while the Send window and Sends count deliveries only. Not changed without a screen decision.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/core/email-campaign-send.md, docs/memory/core/email-campaign-html-body.md
