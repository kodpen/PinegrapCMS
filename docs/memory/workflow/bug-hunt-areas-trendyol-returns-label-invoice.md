---
name: bug-hunt-areas-trendyol-returns-label-invoice
description: The bug hunt of Trendyol returns, common label and the invoiced push (area 58, 2026-12-04): no fault in the connector, two in the screen opened as issues #13298 and #13299, what was read clean
---

## Which area was it?
- `includes/api/outbound/connectors/trendyol.php` from `mp_trendyol_pull_orders()` to `mp_trendyol_reject_claim()` plus `mp_trendyol_order_stage()`; `mp_claim_waiting()` and `mp_invoice_sent_ready()` in `connectors/base.php`; `includes/api/outbound/invoice_push.php`; the label run in `labels.php` as far as it calls the connector; `tests/marketplace_trendyol_*_test.php`.
- The calls were held against Trendyol's API reference, read again on 2026-12-04: getClaims, approveClaimLineItems, createClaimIssue, getClaimIssueReasons, createCommonLabel, getCommonLabel, sendInvoiceLink, updatePackage, getShipmentPackages.

## What was found?
- No fault in the connector or `invoice_push.php` that its own files fix.
- #13298: the Imported orders card marks a cancelled package "Invoice link not sent" for good; `mp_invoice_push_pending()` has no stage, while the form and `mp_invoice_push_plan()` leave cancelled out. The fix needs the card's call in `marketplace_settings.php`.
- #13299: Mark invoiced accepts a `Created` package on Trendyol before the invoice number is checked, so a refused number still commits the store to ship. The fix is in the `mark_invoiced` action of `marketplace_settings.php`.

## What was read and found clean?
- Returns: the window (now − 14 days + 1 hour, ms), 4 pages of 50, stop at `totalPages` or a short page, `more` only when a full last page has more; a failed page fails the read. Only `WaitingInAction` units are approved or rejected (`mp_claim_waiting()`), so settled units are never sent; unit ids deduplicated and held to `mp_trendyol_claim_id_fits()`.
- Rejection: reason id digits only, description trimmed, 1–500 characters, UTF-8, rawurlencoded in the query; at most 5 files, each 1 byte to 5 MB, extension from the list, a file when the reason needs one; the multipart part names are `files`, the file name stripped of quotes, backslashes and control characters, its type from the extension.
- Common label: POST body `{"format":"ZPL","boxQuantity":N}`, any 2xx taken; GET keeps every ZPL cargo label of `data[]` in order (one and two boxes), product labels and other formats left out; 400 and 404 are refusals without retry, the run then reads once and shows their title; the carrier check takes Trendyol Express, TEX and Aras and refuses Yurtiçi, PTT, Sürat, MNG, Horoz and other carriers.
- Invoiced push: the invoice number is checked before the call; `remote_status = 'Invoiced'` and `invoice_sent` are written only after a 2xx; Invoiced only for a package already `Picking`, never an accept; a cancelled package gets neither step; the ERP's three number styles pass the check.
- Order feed: window start, five-minute overlap, page cap and ceiling, `read_to`, Awaiting and Verified skipped, the status-to-stage map (`trendyol-orders.md`).

## What is left?
- Known and written down, not changed: a link whose send timed out and is sent again leaves the first public address dead (`erp/erp-invoice-public-link.md`).
- Unverified against a live account, as the area's memory files say: GET before any request, a partly made multi-box label, the claims window's field.
