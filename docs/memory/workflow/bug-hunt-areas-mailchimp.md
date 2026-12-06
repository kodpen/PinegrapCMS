---
name: bug-hunt-areas-mailchimp
description: Bug hunt of the MailChimp sync (2026-12-06, PR #13963): four faults fixed (paging, empty titles, two stuck orders), what read clean, issue #13968 settled after it
module: mailchimp_sync
---

## What was the area, and what was read?
- `pinegrap/mailchimp.php`: the settings read at include, `mailchimp_sync()`, the product and order sync, `mailchimp_request()` and its error mail; `job.php`'s call. The settings save was an earlier hunt's (`bug-hunt-areas-settings-save.md`).

## What was fixed?
- Lists asked with `count=999999` got at most 1,000 rows: products past them were posted again and refused, stopping every sync. Now read page by page.
- A product without a short description went with an empty title and was refused every run: the name is used.
- An order with no line to send was skipped unmarked and, with Limit Sync, filled every batch: now marked synced.
- An order MailChimp already had (a run stopped after its post) stopped every later run: a quiet check marks it synced.
- Behaviour and tests: `api/mailchimp-sync-lists-and-orders.md`, `tests/mailchimp_sync_test.php`.

## What read clean?
- The running flag's one-statement claim; the data center and key masking of `mailchimp_request()` (`core/mailchimp-key-kept.md`); quiet 404 of the member read; SELF_GIFT merging; prices in minor units divided by 100; the order date filter of Sync Days.

## What was left, and why?
- Issue #13968: `opt_in_status` now follows the order's own box (`api/mailchimp-sync-lists-and-orders.md`); a site opt-out is sent as the member's status `unsubscribed` (`api/mailchimp-site-opt-out.md`).
- A run that dies keeps `mailchimp_sync_running` at 1 until cleared by hand, as described in (`api/mailchimp-sync-running-claim.md`).
- Products deleted on the site stay in MailChimp, and a product added to an unchanged select group gets no variant until the group is saved: behaviour, not asked.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/api/mailchimp-sync-lists-and-orders.md
