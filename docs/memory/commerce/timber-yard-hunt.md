---
name: timber-yard-hunt
description: Walk of a yard selling timber and building supplies (2026-12-29, #23379): cubic metres bought, metres sold, cut boards, a builder's account, the counter; two faults fixed, what read clean, left
---

## What was walked?
- A British sandbox yard (pound, 20% added to the price, own lorry, two stock locations, a cash drawer, a card terminal, a bank) with the ERP, on screens at 1440 and 390 px, as the yard, a builder with a linked account, a private buyer and a read-only accountant.
- The features alone stand in their own hunts: `measure-units-shipping-tests-hunt.md`, `counter-sale-2-hunt.md`, `erp/erp-year-end-count-hunt.md`, `supplier-ships-direct-hunt.md`, `order-ship-mark-hunt.md`.

## What was fixed?
- 2 m³ of boards bought at £380 made one board cost £380: stock value and Profit and loss followed, and nothing said so. The notice names the new cost and the way out: `erp/erp-stock-measure-notice.md`.
- After a sale paid in parts or with Collect later, or with a till picked by hand, the next cash sale could stay on the card terminal, so the drawer was wrong in the evening: `erp/erp-counter-sale-completion.md`.

## What read clean?
- Price per metre and square metre on the shop list, product page and cart, at the builder's own price too (£30.72 for 4.8 m is £6.40 / m, his £29.18 is £6.08 / m).
- A pasted table of forty lines as a quote; one line changed after it was accepted (Open again), then invoiced at the changed price with the right cost.
- Heavy goods to an address without a street number: half today, half later, two delivery notes, each with its own goods.
- A return of whole boards with the cut one left out; a pallet deposit credited alone; the offcut put back by a stock count with only that product on it.
- One receipt over one and a half invoices, a late fee draft (1% a month, 40 days), the statement, the reconciliation letter, aging and the accountant pack: one balance everywhere (£992.65).
- Credit limit in block mode: the site refuses the order past it and takes a smaller one; the counter counts orders not invoiced yet, warns and completes, as decided.
- Counter: cash and card on one sale, a rest left on the account, a card sale after a cash one; Cash Book and tills agree with the sales.
- Goods handed over first: delivery note, Mark as shipped, then the invoice; the stock moves once.
- A purchase order billed in two parts, the second at a higher price: average cost right; the order reads received in full.
- A typed invoice past the stock takes what is there and warns; its cancel puts back exactly that. Goods between two locations, a year-end count, stock value and Profit and loss: recomputed by hand, right.

## What was left?
- A cut length typed on the product form is on the order, the printed order and the packing slip; the delivery note and the invoice name the product alone. An event's date is the one answer they were given (`erp/erp-order-line-event-date.md`).
- No figure of margin on a quote, no parked counter sale, no count of the drawer: features the product does not have.

## What was not walked?
- Real mail, a carrier's prices, e-documents; a mill's direct delivery beyond its dearer bill (`supplier-ships-direct-hunt.md` walked it).

Related: docs/memory/erp/erp-stock-measure-notice.md, docs/memory/erp/erp-counter-sale-completion.md, docs/memory/commerce/made-to-measure-furniture-hunt.md
