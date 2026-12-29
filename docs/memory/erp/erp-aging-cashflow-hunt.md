---
name: erp-aging-cashflow-hunt
description: Bug hunt of the Aging and Cash Flow report screens and the quick account form (2026-12): the trimmed period note, empty tables told in the table's place, what read clean
---

## What was fixed?
- Cash flow: a period longer than `ERP_CASHFLOW_MAX_DAYS` (1100) is cut from the start; the screen moved Start without a word. `erp_cashflow_options()` now returns `trimmed`, and the period table's notes say "The report covers at most {var:1} days at a time." (the API's own refusal text).
- Aging: a date with nothing open drew headings over a row of zeros; it now says "No invoices were open on this date." in the table's place.
- Aging and Cash flow (By till, By payment method, the forecast's Expected movements): an empty table's message was a `colspan` row centred in a table wider than a phone, cut off at 390 px ("Henü…"). The message is now a paragraph in the frame body instead of the table. A new empty state on a report frame does the same.
- Test: `tests/erp_aging_cashflow_hunt_test.php`.

## What read clean?
- Rights: `erp_aging.php` gate `validate_erp_access($user)`, `erp_cashflow.php` gate `'cash'`; both only read, so the accountant's read-only right opens them. `erp_account_quick.php` answers 403 JSON to a read-only user and to a missing token, and the link and dialog are not printed for one.
- Address values: `as_of`, `from`, `to`, `till`, `group`, `range`, `horizon` sent as arrays or nonsense fall back; the direction and bucket forms keep each other's values.
- Week buckets across a year (ISO `oW` ↔ `YEARWEEK(…, 3)`) and a range across a daylight saving change; till closings add up to the period closing.
- Quick account: a failed save marks the field and shows its message at 1440 and 390 px, light and dark; a failure without a field shows the form alert.

## What was left?
- The forecast's "Cash today" reads the tills' `balance` cache (`erp_aging_cash_total()`), not the ledger; a till edited outside the module reads stale there; the two agreed after some thousand random movements (`december-walks-left-untried-hunt.md`). Not changed: the cash forecast's own area.
- A Start typed after End is reset to the first of End's month without a note.
