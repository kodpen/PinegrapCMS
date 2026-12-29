---
name: fishmonger-hunt
description: Bug hunt of a fishmonger with a counter, a web shop and restaurants on account (2026-12-29, #23188): no fault found; what was tried, only read, not walked
---

## Which story was walked?
- A fishmonger's day on a sandbox with the ERP on, prices in euro, 9 and 21 per cent tax: 37 fish with a content (250 g to 1.2 kg), a set of three packs, a knife, two restaurants on account and an auction as supplier.
- No fault was found, so no code changed; a stale answer in `sale-by-weight-hunt.md` was corrected.

## What read clean, tried on the sandbox?
- Morning: 40 pieces, 24.5 kg and 3 crates bought on one invoice; 37 prices raised in one press. A minute later the product page and its price per kilo are the new ones, an open cart says which price changed, a restaurant's agreed price stays and its percentage follows the new price.
- Price per kilo in both lists, on a set's card, the product page and the cart, also in dollars and beside a restaurant's own price.
- Counter: four lines with two tax rates; a sale on account past the limit waits for a confirmation.
- Web: a restaurant's order on account with two tax rates, shipping and a requested day; past its limit it is refused with the sum left. Reorder leaves out a fish taken off sale and names it.
- Two orders invoiced; two fish refused at the door, thrown away, taken off by a return invoice with no money back; one more returned after payment. Net Total, the balance and the statement agree.
- A transfer over two invoices in part, cancelled as bounced: both reopen and the order waits for payment again; the next receipt closes three. An opening balance in three lines paid in part is right in Aging.
- Evening: a stock count leaves out the pieces of an unsent order, writes 61 pieces off at their average cost, and Profit and loss shows them under Goods lost. The VAT report by rate agrees with the documents.
- Create Order at 390 px does not scroll sideways.

## What was read in the code only?
- Every price writer (Edit Products, Catalog Manager, Import Products, the API, the assistant) queues the marketplaces and Merchant Center.
- The unit price's rounding, and the readers of `erp_settlements` that join the table themselves.

## What was not walked?
- Pre-orders for the 24th beyond the code and memory: #23140, #23135 and #23083 were open on them. The pick list, delivery on a closed day, reward points at the counter and the site in a second language: not tried.

## What was met and is known?
- A fish sold in packs of 500 g and bought by the kilo gets the kilo's price as the cost of a pack, so its profit reads too low: a document's quantity counts in the product's own unit, and a part of a unit enters the average (`erp/erp-stock-part-taken-back-cost.md`). Enter the purchase in packs.
- An invoice repeats by the month, not every Tuesday and Friday; the store has no pickup hour and no limit of deliveries a day.

Related: docs/memory/commerce/sale-by-weight-hunt.md, docs/memory/commerce/product-content-unit-price.md, docs/memory/commerce/order-return-on-account.md, docs/memory/erp/erp-opening-balance-lines.md
