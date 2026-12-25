---
name: erp-manual-invoice-form-and-snapshot
description: Manual invoice form mechanics (lines[n][field] arrays, template row, JS vs PHP totals), the account snapshot columns (4.51, 4.64 district and postcode) and extra document data.
---

## How do the invoice form fields work?
- Line fields are the array `lines[n][field]`, sent as one field (`erp-document-lines-one-field.md`). `liveform::add_fields_to_session()` stores an array value as-is and `get_field_value('lines')` returns the array (inner values are not trimmed; PHP trims on its side).
- Line inputs are still printed with `output_field()`, with the value passed explicitly via `value` (the field name is not in the session, so the session value does not apply).
- The `<template>` row is printed with an `__INDEX__` placeholder and cloned by JS.
- Product choice is a shortcut, not a lock: `product_id` sits in a hidden field and drops to 0 when the product name is edited.
- JS totals mimic `erp_kurus` / `erp_line_total` / `erp_apply_rate` exactly (whole kuruş, `Math.round`), and the group taxes with `allocate()` / `rateTaxes()`, copies of `erp_allocate()` / `erp_rate_vat()` (#1004): a line's total shows its share of the group's VAT. PHP recomputes on every save; a mismatch between the two is a bug.

## Which document does the form name? (#3944, PR #3985)
- `erp_invoice_form_cards()` serves invoices, quotes (`'quote' => true`) and purchase orders (`'purchase_order' => true`); every invoice-only text picks its noun from `$is_quote` / `$is_order` with its own English key (e.g. the preview note "…when the quote is saved"), never a second copy of the form.

## What is the account snapshot on an invoice (4.51)?
- Columns `erp_invoices.account_title / account_tax_number / account_tax_office / account_address / account_city / account_country_code / account_email`, plus `account_district` and `account_postcode` (4.64) and `account_state` (4.71), copied from the account card by `erp_invoice_snapshot_account()` (`accounts.php`) at issue (also copied on draft save, re-copied at issue).
- The order bridge and the return (`erp_invoice_return()`, #19194) call the same helper; it runs inside the caller's transaction. The newer columns are written only where they exist.
- `document.php`, `edit_erp_invoice.php` and `erp_invoices.php` read the copy FIRST and fall back to the live card when `account_title` is empty.
- A draft's preview and PDF read the live card (`erp_invoice_reads_live_account()`, `document.php`, #20537): issuing copies the card anew, and the copy of the last save showed an address the issued invoice would not. A draft whose account is gone prints its copy; the invoice list still names a draft by it.
- District and postcode have their own columns since 4.64: templates print them on their own lines and the e-document providers ask for them as separate fields. Before, they were folded into the address line (`address, postcode district`) and read live from the card; the 4.64 backfill cut that tail off where it still matched the card.
- Join aliases are now `live_*`: writing `a.title AS account_title` shadows the column; do not do it in new queries.

## What was added to document data?
- Template unchanged, placeholders only: line `unit` (UN/ECE unit code, default `C62`); header `is_purchase`, `supplier_invoice_no`, `supplier_invoice_date` (on a purchase invoice the supplier's number; our own number still comes from the `purchase_invoice` series).

## Why does the line table have a minimum width?
- `[data-erp-lines-table]` in `includes/erp/invoice_form.php` (invoice, quote and purchase order editors) carries `min-width:60rem`: its columns are percentages, and on a 375 px phone they shrank to 33-40 px boxes (product, unit price, VAT, unit select unreadable). Now the table scrolls sideways at a readable width (#4529, from #4434). The waybill editor's line table (`includes/erp/waybill_form.php`) carries `min-width:55rem`, the sum of its column widths (#4696).

Related: docs/memory/erp/erp-manual-invoice-draft-issue.md
