---
name: erp-on-behalf-reports
description: How Profit and loss, Profitability, an order's Profit card, the VAT report, the accountant's file and the API's reports treat a line or an expense marked "Paid on the customer's behalf" (on_behalf)
---

## What do the reports do with money paid on the customer's behalf?
- A marked sales line is no sale, a marked purchase line or expense no cost. Before, the fee a law office passed on stood in Net sales and the fee it paid in the costs (#20583, PR #21498).
- One module: `includes/erp/profit_on_behalf.php`, over the mark's own `on_behalf.php`. Without a marked row every figure and screen is as it was.

## What does the row in Profit and loss say?
- Under Net sales: invoiced, paid on, and "Still to pay on". When more was paid than invoiced it says "Paid ahead" with the amount, never a minus (`erp_profit_on_behalf_left()`).
- Invoiced is the net of the marked sales lines less their returns, orders without an invoice included when they are counted. Paid on is the purchase lines (less returns to the supplier) and the expenses WITH their tax, because the customer owes the whole amount. A cancelled one counts nowhere; an unpaid expense counts by its date, like every other. Withholding does not lower it.
- Both follow the period's dates, so a duty paid in March and invoiced in April is "Paid ahead" in March and "Still to pay on" in April.

## Why do Profitability and the Profit card show only what was invoiced?
- Nothing stored ties a purchase or an expense to an order or a channel. The row says so and points to Profit and loss.

## How is a shop order's line read?
- Through the invoice line made from it. Without an invoice: by the product as it is now, and only where the order charged no tax on the line (`erp_profit_mark_on_behalf()`, `erp_on_behalf_order_lines()`).
- Order profit handles it like a gift card (no revenue, no cost, its part of the payment fee kept as a cost), with `on_behalf` beside `gift_card` so the texts can tell them apart.
- A refund that names no line is shared by the amounts. The marked part comes off whole: cutting the order's tax share out of it left a few cents "still to pay on" for good.
- An invoiced order with the same product on a marked and on an unmarked line leaves out all stock moves of that product: a move names the product, not the line.

## And the discount of the whole document?
- `erp_vat_line_bases()` always runs over ALL lines of the document and the marked ones are skipped after it. Dropping them first would load their share of the discount on the other lines.

## What does the VAT report show?
- A section "Paid on the customer's behalf" by kind and rate, a sheet of its own in the Excel file, a badge on the document. Its sales are not among those at 0%, its input tax is not deductible and not a cost either. A sales line that is marked but carries tax stays in the rates: that tax is declared.
- The accountant's file has the same rows under its VAT sheet; the Expenses sheet says "No, paid on the customer's behalf" where the tax is not deductible.

## What does the expense list show?
- "Spent in the period" counts a marked expense and says how much of it was passed on; "Cost to the business" leaves it out, as Profit and loss does (`erp_profit_on_behalf_expense_list()`). The row carries the pill, and the Excel file says why the tax is not taken back, in the accountant's words (`erp_on_behalf_tax_back_words()`). Before PR #22468 the card counted it as a cost and nothing on the list named the mark.
- The dashboard's "Expenses this month" is Profit and loss's figure, without the marked ones; the list it opens tells the difference.

## What does the API give?
- Profit and loss report: `on_behalf` {count, invoiced, paid_on, still_to_pay_on}; `still_to_pay_on` is negative when paid ahead. VAT report: `on_behalf`, rows as `rates`. An order's profit and Profitability: `on_behalf_invoiced`, null where a report of one product cannot tell it. A figure that was there keeps its name and meaning.
