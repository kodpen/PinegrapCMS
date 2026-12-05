---
name: carrier-label-fetch-format
description: The format a carrier label is asked for again (no document from create, a reprint of a label not kept): pg_label_fetch_format(), the row's, else the account's Label Format, else the driver's first
module: carrier_labels
---

## When is a label asked for again?
- When create() gave no readable document (`pg_shipment_label_open()` asks label() once) and when a label row has no kept file (the reprint, `pg_shipment_label_document()`), both in `includes/fn/shipment_labels.php`.

## In which format?
- `pg_label_fetch_format($info, $account, $made)` in `includes/fn/carrier_labels.php`: the label row's format when the driver gives it, else the account's `label_format` field when the driver gives that format (Aras, Sendcloud: PDF or ZPL), else the driver's first format, else pdf. Pure; `tests/carrier_labels_test.php`.

## Why?
- Before the bug hunt of 2026-12-05 (#13787) both places took the driver's first format, PDF for Aras and Sendcloud: an account set to ZPL for a thermal printer got a PDF, and the bulk `.zpl` download left the label out (`workflow/bug-hunt-areas-carrier-labels.md`).

Related: docs/memory/commerce/carrier-label-drivers.md, docs/memory/commerce/shipment-labels.md
