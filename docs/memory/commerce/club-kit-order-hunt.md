---
name: club-kit-order-hunt
description: Bug hunt of a club's shared kit order (2026-12-25, PR #20745): personalised shirts ordered one by one in a three-week window, made in one run and sent to one place; what was fixed, read clean, left
---

## What was walked?
- On a sandbox: a members-only page, shirts and hoodies with a name and a number, pre-order to one day, twelve orders (three names in one cart, a guest, a double order, a code, a transfer that never came, a refunded unit, a pickup at the club house), the closing, the printer's list, the next season's price.

## What was fixed (PR #20745)?
- Orders export: a file that holds units refunded before they were sent names them in a last column of the lines, `refunded_before_sending` (`pg_order_export_refunded()`, the units of `pg_orders_units_to_send()`). Before, the printer's list still asked for them, while pick waves and Pack left them out.
- Orders › Export to Excel: a line's quantity, shipped quantity, price and tax are numbers, a recipient's dates and shipping cost too (`platform/list-excel-export.md`). A sum of the units said 0.
- Workspace daily digest: an advance order waits from the day its goods come out (`pg_preorder_order_waiting_since_sql()`), as on the Operations Desk. The morning a pre-order ended the digest called every order of it "Paid and not shipped for over two working days: waiting 20 days".

## What read clean?
- The pre-order day in the listing, cart, express order, receipt and order page; the closed window for the cart, express order, saved cart link, quote and reorder; a year-old order against the new price and day.
- Name and number per piece, in the order screen, the CSV and the prints, also after a correction; special characters; a cancelled order leaves the list. Units of the workbook equal those of the orders.
- To ship on the Operations Desk, the order list and older orders share one condition. ShipWorks sends the lowered quantity. A pickup order names the place and the day.
- Sitemap, site search and catalog search give a guest none of the members' products.

## What is the rule for a product on a members-only page?
- A product is to be as private as the only pages that list it.

## What was left?
- The CSV holds orders whose transfer has not come: only an empty `payment_provider` tells them. The order list filters `awaiting_transfer`, with no opposite.
- Which of two names on one line was refunded is not recorded.
- The shipping mail does not say that the rest of the order is still to come.
- No price falls with the units sold to all customers, and no offer is limited to once a customer; single-use key codes serve.
- The product report by lines: the Order Report filters by product name, and groups by no product; the club's count comes from the export.

Related: docs/memory/commerce/personalised-goods-hunt.md, docs/memory/commerce/product-preorder-hunt.md, docs/memory/commerce/orders-export-portions.md
