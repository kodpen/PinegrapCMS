---
name: mailchimp-site-opt-out
description: MailChimp sync opt-out step (#13968): an address whose contacts are all opted out is set to unsubscribed in the audience once per opt-out; the sent record in config_text rows; the batch
module: mailchimp_opt_out
---

## What does the step do?
- `mailchimp_sync_opt_outs()` (`mailchimp.php`) runs in `mailchimp_sync()` after the products and orders, under the same running claim (`api/mailchimp-sync-running-claim.md`), and also when they failed: a refused order never holds back an unsubscribe.
- Addresses: `pg_mailchimp_opt_out_query()`, some contact with the address refused and none is opted in; an address with only contacts nobody asked (`contacts.opt_in_unasked`) is not sent, though a campaign leaves it out too: `pg_email_campaign_address_refused()` was left at "no contact opted in", as its one caller would else mail such an address. One sent before stays unsubscribed in the audience. Lower-cased once each (`pg_mailchimp_opt_out_addresses()`).
- Per address: `GET /lists/<list>/members/<md5 of the lower-cased address>?fields=status` (quiet), then `PATCH` the member with `status: unsubscribed` only when it is subscribed, pending or transactional (`pg_mailchimp_opt_out_should_patch()`). Never a PUT, so no member is added; a 404 is no error.
- Unsubscribed, cleaned and archived members are left as they are. An opt-in on the site never sets a member back to subscribed.

## How is an address sent once per opt-out?
- The addresses already handled (member changed, already not taking mail, or no member) are recorded in config_text rows `mailchimp_opt_out_sent_<2 hex>`: the row is named by the first two characters of the member hash and holds the next eight of each address, sorted, fixed width (`pg_mailchimp_opt_out_sent_rows()`). About 8,000 addresses a row, two million in all; one row would stop at 65,535 bytes.
- Each run reads every opted-out address, drops the recorded ones and prunes the record to addresses still opted out (`pg_mailchimp_opt_out_plan()`): an address that opted in again leaves it, so its next opt-out is sent again.
- A save on Connections › Mailchimp that changes the List ID drops the record (`pg_mailchimp_opt_out_record_stale()`, `pg_mailchimp_opt_out_forget()`): it lists what the old audience got, so the new audience gets every opt-out again. Before, the new audience never got them.
- The record starts empty, so opt-outs made before the step existed are sent by the first runs. An opt-in and a new opt-out between two runs are seen as no change.
- Why a record and not a cursor: most opt-out paths (preferences form, bounces, staff edits, imports, the API, IYS) set `contacts.opt_in` without touching `contacts.timestamp`, so no column tells when an address opted out.

## How much does one run send?
- At most Limit Sync addresses (`pg_mailchimp_opt_out_batch()`), 1,000 when Limit Sync is empty; each is one GET and at most one PATCH. The rest waits for the next run.
- A refusal (not a 404) leaves the address unrecorded for the next run; after three refusals the step stops for that run, so an outage is not logged and mailed once per address.

## What does the site show?
- Site Log: "{var:1} addresses opted out on the site were set to unsubscribed in MailChimp." (one line a run, only when a member changed).
- Connections › Mailchimp, under MailChimp Sync: "An address whose e-mail consent is removed on the site is set to unsubscribed in MailChimp."

## Why?
- Owner (2026-12-06): a site opt-out reaches every member of the audience (`workflow/decisions-made-product-179.md`). Before, it reached MailChimp only as an order's `opt_in_status`, which MailChimp applies to new members only, so a customer who turned e-mail off kept getting the store's campaigns.

Tests: `tests/mailchimp_opt_out_test.php`.
