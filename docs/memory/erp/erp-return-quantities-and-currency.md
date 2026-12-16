---
name: erp-return-quantities-and-currency
description: An ERP return's currency, rate and date, and how returned quantities are tracked on the parent (returned_qty, parent_line_id 4.50, the product-match fallback, withholding and second tax caps).
---

## In which currency and on which date is a return written?
- In the parent's currency at the parent's rate. The return that gives back what was left of the invoice (a full return included) takes the rest of its `grand_total_base` (`erp_return_grand_total_base()`), so the returns cancel the invoice's base value to the kuruş; each part converted alone drifted a kuruş (3 x 1.01 at 30.5: 92.43 back for 92.42), left on the account's home-currency balance (bug hunt, 2026-12-04).
- Dated the day it is written (or the date given); the period lock judges that date (erp-period-lock). Never before the invoice it gives back: `erp_return_date_refusal()` in `erp_invoice_return()` and `POST /erp/invoices/{id}/return` (422 on `issue_date`); before, a return dated before the sale took its VAT back in an earlier period.

## How are returned quantities tracked?
- `erp_return_build()` judges each quantity at the four places it is stored with (`erp_quantity_round()`) before anything else, for the return screen, the API and the order card's refund alike. Before, `0,00001` passed as above zero and was stored as 0: a numbered return that gave nothing back; now it is "Choose at least one line to return." `1,99995` of 2 is 2 and empties the line (bug hunt, 2026-12-16).
- `erp_invoice_items.returned_qty` accumulates on the parent invoice and is decremented when a return is cancelled; this stops the same goods being returned twice by two documents.
- A return line carries its parent line as `parent_line_id` (4.50); cancel and the `returned_tax` mapping go through this id, never by product, because two lines of the same product (different price/discount) cannot be told apart by product.
- Lines written before 4.50 (`parent_line_id = 0`) keep a product-match fallback; the migration backfills unique matches.
- The parent line's withholding and second tax are capped like its VAT: `returned_withholding` and `returned_tax2` beside `returned_tax` (erp-vat-withholding).

Related: docs/memory/erp/erp-return-documents.md

## When is a return offered?

While `erp_return_lines_left()` finds a line of `erp_returnable_lines()` with
`remaining_qty > 0.00001`. A fully returned invoice stays issued or paid, so
the invoice screen asks this, not the status: with nothing left it shows
"Returned in full" in place of "Return an Invoice", which led only to the
refusal in `add_erp_return.php`. The order card goes by amounts instead
(`erp_order_flow_returned_in_full()`).
