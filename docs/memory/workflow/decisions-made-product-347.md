---
name: decisions-made-product-347
description: Decisions made, product part 347 (2026-12-25, architect): an imported CSV's character set, two more offer targets, a free replacement, staff pointed to an offer for a sale with dates
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-346.md`.
- All of this part is the architect's, settled on a coordinator's question; none is an owner decision.

## In which character set is an imported CSV file read? (architect, 2026-12-25)
- In this order: the file's byte order mark, the set picked on the import form, valid UTF-8, the guess. Every CSV import has the pick, the API a field for it.
- The form says which set a file was read as. A pick that cannot be true for the file is refused before a row is written. For a feed fetched over HTTP the charset of its Content-Type wins over the guess.

## Which discounts can an offer give inside a product group? (architect, 2026-12-25, #20264)
- Two more values of `offer_actions.discount_product_target`: "for every N" (the discount repeats with each full N) and "cheapest of the group". Both are off on existing offers.
- The product screen's Max. Quantity gets a sentence saying that it holds for one order, not for a customer.
- A product's Performance card adds "also sold in bundles: N".

## How is a replacement sent for free? (architect, 2026-12-25)
- As an order sent again (`commerce/order-follow.md`). Create Order gets no price field for it.

## Where is staff pointed for prices that fall and rise on a date? (architect, 2026-12-25, #20279)
- To an offer on a product group, which starts and ends by itself and shows the old price under the 30-day rule: the guide and the bulk price change dialog say so.
- The dialog also says that, with the 30-day rule on, a price lowered by hand shows no old price.
- A price with its own start and end, per product and in bulk, is a plan the architect owes; it is the owner's question (a table).

Related: docs/memory/workflow/decisions-made-product-346.md, docs/memory/commerce/order-exchanges-scope.md
