---
name: commission-list-hunt
description: Bug hunt of the Commissions and Recurring Commission Profiles lists, Edit Commission and the status save (2026-12-19): what was fixed, what read clean, what was left
module: commission_list
---

## What was fixed?
- The search box found no amount under one unit: "0,50" became `050` against the stored 50. `pg_commission_list_amount_term()` drops leading zeros (`ui/commission-list-paging.md`).
- Two saves of one commission (Edit Commission in two tabs, or the screen and `POST /commissions/{id}`) both read the old status and both announced `commission.status_changed`, so a webhook fired twice. `pg_commission_status_save()` guards the UPDATE on the status read and announces only when it moved the row (write rules: `api/api-commission-writes.md`).
- Edit Commission's Summary joined `contacts` on the code directly, so a code held by two contacts named either one; it uses `pg_commission_affiliate_join()` (the oldest), as the list does (`commission-list-affiliate-join.md`).
- A one-decimal amount ("0,5", "12.5") was searched as 5 and 125: a last part of one digit after a separator now gets its second digit (50, 1250). A whole number keeps its digits ("12" still finds every amount holding 12).
- A save that lost three races showed "Query failed." and answered 500 on the API: it now names the reason (`changed`), the screen asks to reload, the API answers 409 `commission_changed` (`api/api-commission-writes.md`).
- Two quick moves queued their `commission.status_changed` events out of order (8 of 20): the save locks the row from the read to the event's queueing in one transaction, so the queue numbers follow the moves. On a site whose `commissions` table is still MyISAM there is no lock and the order is not promised.
- Tests: `tests/commission_list_hunt_test.php`.

## What read clean?
- Range: `pg_list_period_state()` replaces a bad part and orders a reversed range; start 00:00:00 and stop 23:59:59 in PHP's time zone, which init sets from the site's.
- Status: `pg_commission_posted_status()` refuses an unknown or array value from the form and the API; the status filter is label search only.
- Sort: every column ends with `commissions.id desc` (or the profile id), so batches neither repeat nor skip; an unknown sort falls back through `pg_list_state()`.
- Search: `pg_list_like_pattern()` escapes `%`/`_`; Turkish İ/ı folding in `pg_list_search_where()`; a deleted affiliate's commission stays (LEFT JOIN, name shown as a dash).
- Totals: commissions only, affiliates' rows only, one currency (amounts are in the base currency, `affiliate-commission-base-currency.md`); a cancelled order's commission is `ineligible`, not Pending.
- Rows: names and codes escaped, every text through `lang()`, badges are theme classes. Access: `pg_commission_list_allowed()` and `validate_ecommerce_access()`; My Account reads the affiliate's own code only. CSRF: `validate_token_field()` on Edit Commission's POST.

## What was left?
- "-5" or "₺12,50" typed in the search is not read as an amount (commissions are never negative; the symbol is not stripped).
- A row whose status is `''` (stored before #5113) shows an empty status badge.
