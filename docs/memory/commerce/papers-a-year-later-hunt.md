---
name: papers-a-year-later-hunt
description: Bug hunt (2026-12-25, #20732) of papers asked for 14 months after the sale, in a shop that changed since: how the clock was set back, what was fixed, what read clean, what was left
module: order_search, order_summary_sheet
---

## How was it walked?
- On a sandbox whose web server and database first ran with the clock 14 months back (`faketime -f -426d`, both started anew): eight orders through the real checkout (in dollars shown, in a euro market, by a guest, with a gift card, a card), paid, sent, invoiced, delivery notes, one return. Every paper was kept as text.
- Then the clock of today and a changed shop: name, address, tax office, logo, 18 to 20 per cent tax, rates, a product renamed, one deleted, one off sale, offline payment off, language, shipping method renamed, books locked, a customer's surname and address. The same papers again, compared line by line. A good way to walk any "a year later" story.

## What was fixed?
- The buyer's printed order summary followed the picked currency at today's rate and named no charged amount: `order-currency-screens.md`.
- The same sheet and the designed order page said "Status: Exported" once the shop had downloaded its orders: `designer/order-view-status-badge.md`.
- A customer with only the paper's number: Ctrl+K and the Workspace search found no order by its invoice, delivery note or reference code: `workspace/order-search-own-address.md`.

## What read clean?
- Every amount, tax rate, address and date on View Order, Print Order, the packing slip, My Account, the summary, the invoices and delivery notes (kept PDF and drawn anew), the VAT report of the locked quarter, the orders list's figures and the orders CSV: the same to the cent. The seller is the one of the day.
- An old order saved without a change moves only its last-changed stamp; no mail goes out.
- The customer's new address is offered on the invoice's e-mail and the ERP account; the old one still finds the orders and the parcel. A cancel in the locked period is refused with the way out (a return invoice). A late return is recorded with a warning.
- The invoice and delivery note drawn in German for a German buyer; the summary at 390 px and as PDF; a statement of a past year.

## What was left?
- A renamed shipping method on old papers: the screen warns (`ui/shipping-method-rename-warning.md`). A renamed product's new name on old orders: #20468. The code under an ERP line of a paper drawn anew is today's (`erp/erp-line-product-code.md`).
- The designed order page's converted totals: fixed, `order-view-prints-as-kept.md`. Issue: #20757 (My Invoices stops at 50 without a word).
- Not walked: the Workspace mail and WhatsApp side, serial numbers and lots, the accountant's package, a real e-document service, a card service, the API.

Tests: `tests/order_currency_test.php`, `tests/order_search_own_test.php`, `tests/order_view_return_kept_test.php`.

Related: docs/memory/platform/company-of-the-papers-day.md, docs/memory/commerce/customer-back-after-years-hunt.md, docs/memory/commerce/order-summary-sheet.md
