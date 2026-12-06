---
name: erp-parasut-legacy-inbox-display
description: Legacy Paraşüt inbox: currency code after amounts, Invoice No as series+number, Refresh keeping the filter, the Paraşüt-off message, the VKN box (#13990)
---

## How is an amount printed?
- `_parasut_amount($amount, $currency)` in `view_parasut_inbox.php`: the site's number format, then the record's `currency` code (USD, EUR, GBP) unless it is the lira (Paraşüt's `TRL`, also `TRY`) or not a three-letter code. Used for the list columns, the withholding notes under the grand total and the detail dialog.
- Until #13990 every figure was bare, so a USD bill of 1,000 read as 1,000 lira. Paraşüt's totals (`net_total`, `total_vat`, …) are in the record's own currency.

## What does Invoice No show?
- `_parasut_invoice_no($attr)`: `invoice_series` followed by `invoice_id`, as GİB numbers the document and as the ERP's driver reads it (`gib_number`, `erp-parasut-driver.md`). Until #13990 a slash stood between them (`PGF/2026000000001`, `/12` without a series) and a record without `invoice_id` raised a warning.

## What do Refresh and the page links keep?
- `_parasut_inbox_url($tab, $params)` builds the address: the tab, then the non-empty values. Refresh gets the dates and the page (`$list_params`, the page only past 1); the page links get the dates. Until #13990 Refresh linked to the bare tab and dropped the filter and the page.

## Where does the Paraşüt-off message go?
- With `ENABLE_PARASUT` off or no company number the screen sends the user to Settings › Accounting › E-Invoice (`welcome.php#settings/…`) and marks the sentence on the `welcome` form, which the dashboard prints. Until #13990 it was marked on the inbox's own form: never shown there, and shown on the inbox's next visit after Paraşüt was turned on.

## How is the VKN/TCKN box filled?
- With the number as typed: `liveform::output_field()` escapes the value. Until #13990 the screen escaped it first too, so a pasted number with an apostrophe (asked, as its digits pass) came back as `&#039;` text.

## Tests
- `tests/parasut_inbox_test.php`: the helpers loaded from the screen's source, and the source checks for their use.

Related: docs/memory/erp/erp-parasut-legacy-inbox.md
