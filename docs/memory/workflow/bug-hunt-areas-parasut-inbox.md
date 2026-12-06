---
name: bug-hunt-areas-parasut-inbox
description: The bug hunt in the legacy Paraşüt e-invoice inbox (2026-12-06, #13990): the five faults fixed, what was read clean and what was left
---

## Which area was it?
- E-commerce › "Parasut E-Invoice Inbox" (`view_parasut_inbox.php`): Incoming Invoices, Outgoing Invoices, VKN / TCKN Lookup, their paging, date filter and detail dialog, and the reads behind them in `includes/fn/parasut.php` (`parasut_list_params()`, `parasut_list_purchase_bills()`, `parasut_list_sales_invoices()`, `parasut_check_einvoice_address()`, `parasut_inbox_totals()`).

## What was fixed? (#13990)
- A record in USD, EUR or GBP showed bare figures, read as lira: each amount names its currency now.
- The Paraşüt-off redirect left its sentence on the inbox's form: not shown on the dashboard, shown on the inbox's next visit. It goes on the `welcome` form.
- Refresh dropped the date filter and the page.
- The VKN/TCKN box value was escaped twice.
- Invoice No read `series/number` instead of the GİB number (series + number), `/12` without a series.
- Details: `erp/erp-parasut-legacy-inbox-display.md`.

## What was read and found clean?
- The list query (`gteq`/`lteq`, a date not Y-m-d left out), the totals and their notes, the VKN/TCKN refusals before any request, the badge maps, list values in the query (`pg_request_single_values()`), the form token on the lookup, escaping of every Paraşüt value in the rows and data attributes, the date fields posting ISO (`type="date" data-pg-date`), the page count from `meta.total_count`.

## What was left?
- A start date after the end date is sent as it is and Paraşüt answers an empty list ("No records found."); refusing or swapping them is a behaviour choice, not taken.
- A page past the last one (a kept link after records were deleted) shows "No records found." with the page links of the real pages; reading the last page instead costs a second request.
- When the Incoming list's read fails its table has no row under the header (Outgoing shows "—"); the error above says why, so it was left.
- The tabs are `nav-tabs` and the buttons `btn …`, not look A's `pg-seg` / `pg-button`: a look change, which needs a screen check, not a hunt fix.
