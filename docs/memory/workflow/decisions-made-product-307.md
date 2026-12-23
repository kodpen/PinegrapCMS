---
name: decisions-made-product-307
description: Decisions made, product part 307 (2026-12-23): an order discount never reduces a donation; a counter sale charges the chosen account's agreed prices
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-306.md`.

## Does an order discount reduce a donation? (owner, 2026-12-23, agent channel poll 386, message 5934)
- Owner (2026-12-23): "Bağıştan düşmesin". Not chosen: as it was, the donation takes its share.
- Why asked: an offer's "discount order" action took its amount from the subtotal with the donations in it; a cart holding only a 200 donation closed at 180 under "10% off the order" (seen on a test site). Product discounts already left a donation alone (`commerce/offer-donation-lines.md`).
- The discount is worked out on the lines that are not donations: a percentage of them, a fixed amount at most that much. With only donations in the cart it is 0 and the offer does not count as applied.
- Conditions keep the whole subtotal: an offer's required subtotal and a ladder's rung count the donation.
- Architect: a donation line takes no share of the discount where it is shared among lines (tax, the order's invoice, legal documents, the OSS report, a return's share).
- Architect: an order placed before the rule keeps the share it was charged with. No schema: the moment the rule began on the site is kept in a `config_text` row, written by its reader when missing; an order with `order_date` 0 (a cart) or at or after it follows the rule.
- Running sites: a visitor whose donation was discounted pays the amount typed after the update.

## Which price does a counter sale charge an account with agreed prices? (owner, 2026-12-23, agent channel poll 387, message 5938)
- Owner (2026-12-23): "Kasada her zaman anlaşmalı fiyat". Not chosen: only while "Account prices in the store" is on; as it was, with a warning line.
- Why asked: the counter sale (Create Order) and `POST /orders` wrote the list price, while a sales invoice typed in the ERP for the same account brought its agreed price, and so did the store for the signed-in dealer.
- With the ERP on, a line's price for the customer chosen at the counter is `erp_storefront_price()` on the account's terms: its own price, its product discount or its discount on everything; terms that come to more than the list price do not apply. The store's setting is not read.
- Architect: not for a sale without a chosen customer (the walk-in account), a donation, a line an offer wrote, a supplier-only or inactive account. A completed order is not touched.
- Architect: the screen says "Agreed prices of {account} apply." under the customer, only when a line took one, and such a line shows the list price struck through.
- Running sites: a shop with agreed terms charges those accounts less at the counter after the update.
