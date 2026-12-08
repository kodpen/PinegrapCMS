---
name: bug-hunt-areas-ad-conversions-ga4-log
description: The bug hunt in the GA4 Measurement Protocol sender and the ad conversions event log (2026-12-08): the refund pass that stopped at 100 refunds, what was read clean, what is left
module: ad_conversions_ga4
---

## Which area was it?
- `includes/fn/ad_conversions_ga4.php` (body, answers, refund rows, sealed API secret, Connections card) and `includes/fn/ad_conversions_log.php` (Events card, daily counts, `ad_events_refused` alert, `GET /reports/ad-conversions`), with their callers in `connections.php`, `job.php`, `reports.php`, and their tests. The first hunt of the whole module: `bug-hunt-areas-ad-conversions.md`.

## What was fixed?
- Refunds stopped reaching GA4 on a busy shop: the refund pass read every refund of the last 72 hours of a sent GA4 purchase, ordered by id, 100 a pass, also the ones already queued. With 100 queued in the window the same 100 came back each pass and a newer refund was never queued. The statement now leaves out a refund that has its row (`api/ad-conversions-ga4.md`).
- The same statement read refunds up to 72 hours old while the sender refuses events older than 72 hours less 10 minutes, so a refund read in those 10 minutes was queued only to be given up and counted as failed. The window is now the sender's limit.

## What was read and found clean?
- The body against `api/ga4-mp-facts.md`: client id from `_ga`, consent, `ip_override` and `user_agent` only with the person, `transaction_id` only for purchase and refund, value in decimals from minor units, refund's transaction id equal to the purchase's (references are 10 characters, under the 40 kept).
- Answers: 2xx sent, 429 and 5xx retried, others given up; the validation answer's messages shown escaped; the secret only in the query, sealed at rest, never drawn back.
- The log: `ids` never selected, days counted in the site zone, the alert claimed once a day and told once per service, the report's `status_code` null for 0.

## What is left?
- A GA4 row with the person but no `_ga` cookie is sent as without the person (consent DENIED, a made client id), as `api/ad-conversions-ga4.md` describes, yet the Events card shows it "With the person" and counts it in the share. Changing what the log calls the person is a product choice, not changed.
- The statement was not run on a database (none in the hunt's session); CI has none either.
