---
name: erp-numbers-archive-hunt
description: The bug hunt of ERP document numbers, kept copies, VAT withholding and the e-Fatura threshold (2026-12-22, PR #17596): what it fixed, what read clean, what was left
---

## Which area was hunted?
- `includes/erp/numbering.php`, `archive.php`, `withholding.php`, `efatura_threshold.php` and their callers, on a sandbox with MariaDB 10.11: invoices issued by four processes at once, about 1,000 random invoices with partial and full returns, the kept files, the API and the public address.

## What did it fix?
- Two saves at once refused with "Deadlock found": the first documents of a new year, and drafts sharing the number 0 (`erp-document-numbering.md`).
- The kept PDF stayed on the old buyer after the repair form, came back with the old date after Move to today, and was replaced for good while the object store did not answer (`erp-kept-pdf-replaced.md`).
- The public address answered 404 where no copy could be kept; the API drew invoice and delivery note PDFs live.
- `DELETE /files/{id}` binned an issued invoice's PDF (`platform/erp-documents-in-file-manager.md`).

## What read clean?
- Withholding: line sums against the header, the ledger row and its base amount, over several VAT rates, discounts, sales and purchases, home and foreign currency; the returns of an invoice add up to it to the kurus in every figure. Quote, purchase order and repeat carry code and share over; the order's invoice carries none.
- Numbers: the date's year decides the yearly counter, PHP's date in the site time zone; every caller refuses before it takes a number and rolls it back on a failure; a cancelled document keeps its number; Settings sets a next number only before a series' first document (`erp-next-number-typed.md`).
- Threshold: the year's bounds in the site time zone, 31 December and 1 January, foreign and marketplace orders, the cache of a finished year.
- `get_file.php`: the name is read back from the database before the `erp-` test, so another spelling of the address does not get round the gate.

## What was left?
- Several documents posted to one account at once can still deadlock in `erp_account_refresh_balance()` (issue #17603).
- The kept copy does not follow a carrier or shipment date a delivery note writes onto an issued invoice.
- An invoice series set to the name of the returns' series (PGF to PGFI) is refused in Settings since #17626 (`erp-series-clash.md`).
- The threshold counts returned sales in full: whether a return lowers gross sales was not judged.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/erp/erp-document-numbering.md, docs/memory/erp/erp-document-archive.md
