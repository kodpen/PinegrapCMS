---
name: decisions-made-schema-109
description: Decisions made, schema part 109 (2026-12-25, polls 496 and 497), owner: the columns of an exchange and of an order sent again, the table of an order line's proofs
---

## Where are the rules and the other parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-schema-108.md`.

## Which columns does an exchange keep? (owner, 2026-12-25, agent channel poll 496, message 7747)
- Four: `order_return_items.exchange_product_id` INT UNSIGNED NOT NULL DEFAULT 0, the variant the buyer wants for that line (0 is money back); `order_returns.exchange_order_id` INT UNSIGNED NOT NULL DEFAULT 0, the order the return pays; `orders.follows_order_id` INT UNSIGNED NOT NULL DEFAULT 0, indexed; `orders.follows_kind` VARCHAR(16) NOT NULL DEFAULT ''.
- The buyer picks the variant among those that can be bought now. Not chosen: a tick and a note, the variant picked by staff.
- No table of payments: the return pays the exchange order through the columns an order has. The 18th turn on the migration file. Rules: `commerce/order-exchanges-scope.md`.

## How are an order line's proofs stored? (owner, 2026-12-25, poll 497, message 7748)
- `order_item_proofs`, one row a version, kept as evidence; `products.proof_required` TINYINT UNSIGNED NOT NULL DEFAULT 0, so an order of such a product waits by itself and staff are told.
- That an order waits is worked out from the proofs; `orders` gets no column.
- Not chosen: the table without the product mark. The 17th turn on the migration file. The columns: `commerce/order-line-proofs-model.md`.
