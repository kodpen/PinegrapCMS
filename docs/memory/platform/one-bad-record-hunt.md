---
name: one-bad-record-hunt
description: Bug hunt of lists one broken row stopped (2026-12-29): an e-mail page that throws in a job, an order or a renewal; MailChimp's refused product; what read clean
module: mail_page_failed
---

## What happens when the page of an e-mail throws?
- Custom PHP or a dynamic region on the page that no longer runs throws while the mail is drawn. `pg_mail_page_body($email, $draw)` (`includes/fn/mail_page_failed.php`, loaded with `require_once` where a mail is drawn) returns null, and the Site Log says "The page of an e-mail (…) could not be drawn: …". A mail drawn in a loop or after a payment goes through it.
- The same line is written once a day (`pg_mail_page_failed_log()`), also for an automatic campaign whose page is broken or deleted; before, at every tick.
- The PHP on a page seen in a browser is not guarded by it.

## What was fixed (#23442)?
- Abandoned orders (`job.php`): one profile's broken page ended the pass at every tick, no order got a campaign. Now that profile alone is left out.
- `membership_job.php`: the job died at each run and ended members kept their contact group. The member is not marked, so the warning goes once the page is mended.
- `recurring_payment_job.php`: the "profile disabled" mail; the profiles after it waited for the next run.
- Order completion, so subscription renewals too: the card was charged, then the request died, with no gift card, no later steps and the next renewals uncharged. The receipt and the gift card go out as plain text (as with a deleted page); the product, order form and reward mails are left out.
- MailChimp orders: `api/mailchimp-sync-hunt.md`.

## What read clean?
- Mail and messages: mail queue, SMS and waiting campaigns, WhatsApp and push queues, booking and return reminders, access-ending mails, store credit notices, back in stock, comment announcements, feedback, referral, event ticket and withdrawal mails.
- Shop: refund attempts, order profit, shipment tracking, product feed, supplier feed, marketplace sync and waiting shipments, `offline_payment_cancel`.
- Outside services: webhooks, ad conversions, accounting sync, İYS, ad audiences, MailChimp products and groups.
- Imports (site, products, users, contacts, submitted forms): a bad row is named and passed over; only a database failure ends them.
- Others: translation jobs, search index, privacy retention, accountant's pack, repeating invoices and expenses (a failed row keeps its reason and the batch widens past it).

## What was left?
- One request, one mail, so no list stops: the mails drawn bare in `widgets_account.php`, `mail.php` (two), `form_mails.php` (two), `forms.php`, `affiliate_sign_up_form.php`, `email_campaign_create.php`, and a broken page there ends that request.

## What was not read?
- Automatic shipping labels, `erp_stock_alert_job`, the ERP stock plan, customer rhythm and value, lead score, delivery tower, page bundles, `google_analytics_job`, the `seo_*` jobs, picture sizes, the marketplaces' order pulls, `erp_export.php`, Workspace imports and exports, volunteer and application reminders (in part).

Tests: `tests/mail_page_failed_test.php`, `tests/mailchimp_sync_hunt_test.php`.
Related: docs/memory/platform/job-scripts-hunt.md, docs/memory/designer/search-index-run-failures.md
