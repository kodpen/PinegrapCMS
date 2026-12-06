---
name: bug-hunt-areas-referral-report
description: Bug hunt of the Referrals Report (2026-12-06): months, rewards, money, top referrers, time zone, access; top referrers named and linked by contact rights, one issue opened
---

## What was the area?
- `includes/fn/referral_report.php` and `view_referral_report.php`: the twelve months read from the referral `commissions` rows, kept (`paid`) and taken-back (`ineligible`) rewards, credit and kept orders' value in minor units, top referrers, empty months, the site's time zone at a month's edge, the screen's permission. The fourth hunt near here, after `bug-hunt-referral-money.md`, `bug-hunt-areas-referral-programme.md`, `bug-hunt-areas-referral-rewards.md`.

## What was fixed?
- Top referrers: a role-3 reader with Manage Contacts saw the names of referrers outside their contact groups, and the link opened "Access denied"; a contact deleted since linked to "Record not found". `pg_referral_report_name_cell()` (pure) names and links a referrer only when `pg_can_open_contact()` admits the reader and the contact is still there; otherwise "Name not shown" without a link (`ui/link-rights.md`). Test `test_referral_report_name_cell`.

## What became an issue?
- #14128: the Customer rhythm part of the Customers Report (`includes/fn/customer_rhythm_report.php`, `pg_customer_rhythm_report_row()` area) links every name to `edit_contact.php` without `pg_can_open_contact()`: outside this hunt's files.

## What read clean?
- Months: `pg_referral_report_start()` and `pg_referral_report_month_keys()` from one `$now` in the site's zone (`init.php` sets `TIMEZONE`), across the year; the SQL bound and the month key agree at a month's edge; an empty month is zeros; a row outside the months is dropped.
- Statuses: only `paid` and `ineligible` exist for a referral row (cancel/restore of commissions touch `pending`/`payable` only, `pg_commission_status_save()` refuses a referral row), so "else taken" is right.
- Money: integer minor units throughout, value by `pg_referral_order_value()` less `pg_referral_refunded_amount()` (refund rows, `orders.refunded_amount` INT, a cancellation's `refunded`), chart in major units by `/100`.
- Top list: signature checked, ten, kept > credit > lower id, ranks after the slice. Access: `validate_ecommerce_report_access()` and the menu's `USER_MANAGE_ECOMMERCE_REPORTS` agree. A busy reward retried by the general job lands within a minute, so its month is the completion's in practice.

Related: docs/memory/commerce/referral-report-and-event.md, docs/memory/workflow/bug-hunt.md
