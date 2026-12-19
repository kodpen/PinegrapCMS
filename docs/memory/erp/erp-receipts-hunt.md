---
name: erp-receipts-hunt
description: Bug hunt of Record a Receipt / Record a Payment and the receipt screen (2026-12-19): the blank-currency till, a payment's own words, what read clean, what was left
---

## What was fixed?
- With foreign currency on, a till with no currency stored (made before the feature) took a receipt or payment in any currency, and its balance added dollars to liras. `erp_post_receipt_check()` skipped a blank till.
- Now `erp_receipt_till_currency_refusal($stored, $currency, $base)` (`includes/erp/cash.php`) reads a blank till as the store's currency, as a transfer does (`erp-transfer-blank-till-currency.md`), and refuses money in another one with "That till or bank account is kept in {var:1}, so it cannot take a movement in {var:2}." The screen, the API and the bank statement line all pass through it.
- A payment closing a purchase invoice of another currency was told "record the receipt in that currency"; `erp_receipt_invoice_refusal()` now says "payment" for money out.
- A second cancel of a payment answered "That receipt has already been cancelled." Now `erp_receipt_cancelled_refusal($receipt)` (`includes/erp/cash.php`) gives the sentence in the movement's own words, and both `erp_receipt_cancel_check()` and `erp_api_receipts_cancel()` ask it.
- The API kept its own receipt-only copy of that check until issue #16603 was fixed; it answers 422 `validation_failed` on `id`, before the cheque and reason checks.
- The receipt screen's Remove (an allocation) printed its refusal unescaped; a failed write returns the database's error text. It goes through `h()` as the cancel and allocate refusals do.
- Test: `tests/erp_receipts_hunt_test.php`.

## What read clean?
- Rights: both screens gate with `validate_erp_access($user, 'cash')`; Record a Receipt asks `'write'` on arrival for the read-only accountant, whose POST on the receipt screen the gate refuses; every form carries the token and `validate_token_field()`; fields are single values (`pg_request_single_values()`).
- Amounts: typed figures through `erp_kurus()`, base figures through `erp_to_base()`; the open amount through `erp_invoice_open_amount()` (drafts, cancelled and returned parts at 0).
- Settlement: the receipt's own allocation never passes the invoice's open amount or the money; late allocation and removal under the locks of `erp-invoice-settlement.md`; a cancelled receipt takes no allocation.
- Cancel: refused twice under the till row's lock, by the original's date under the period lock, without a reason, and for a cheque's movement; the reversal is dated today and the order card leaves a cancelled refund out.
- Date and rate: an invalid date is refused on its box; a missing rate, a rate too large or a base figure too large is refused on its box.
- Escaping on both screens, breadcrumb and back title included (`pg_page_shell()` escapes them).

## What was left?
- Removing or adding an allocation does not ask the period lock: an invoice dated inside a filed period can be reopened or closed by an allocation change. Product question: does the lock hold allocations, and by which date (the receipt's or the invoice's)?
- With foreign currency on, an invoice stored with a blank currency cannot be paid on Record a Receipt (it reads as a currency of its own). No current path writes such an invoice; none was found on a site.
