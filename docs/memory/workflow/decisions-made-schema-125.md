---
name: decisions-made-schema-125
description: Decisions made, schema part 125 (2026-12-26, owner polls 552 and 553): the parts of a returned set the buyer kept, order_return_item_parts, and the share measured by the price at the sale
---

## Where are the rules and the other parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-schema-124.md`.

## What is kept of a returned set whose buyer kept a part? (owner, 2026-12-26, agent channel poll 552, message 9080)
- Asked: a buyer returns a set and keeps one of its parts; how is it recorded? The owner chose "Kaydet, iade tutarı da buna uysun": the kept parts are stored on the return line; the return's screen, the goods report, Profit and loss, the API and the return invoice name them and count no loss; the suggested refund and the return invoice leave the kept part's share out, and staff can still type another amount.
- Not chosen: stored and named with the amount untouched; not stored (worked out from the stock moves, which a shop without stock locations cannot read).

## Where is it kept? (architect, 2026-12-26)
- A new table `order_return_item_parts`: `id`, `return_item_id` (`order_return_items.id`), `product_id` (the part), `quantity` (the part's units the returned sets held when sold), `kept_quantity` (default 0), `fit_quantity` (NULL = not said, as on the line), unique (`return_item_id`, `product_id`). One step of the open version, idempotent helpers, rerun twice.
- Rows only for a set's line, written in the transaction that moves the stock; kept plus fit is never above quantity. A plain line has none: `order_return_items.pieces` is the numbers of personalised pieces, not parts.
- A return received before the step gets no rows and is read from the stock moves; nothing is guessed into the table.
- The return invoice keeps one line for the set with its amount lowered, and the line's text names the kept parts with their units; no function shared a set's price among its parts before this. The share is rounded with `round()`, the tax follows, shipping is untouched. An issued return invoice is not rewritten.

- Left out: the customer's own return form does not ask which parts are kept; staff say it when the goods arrive.
## By what is a kept part's share measured? (owner, 2026-12-26, agent channel poll 553, message 9107)
- The owner chose "Satış anındaki parça fiyatına göre": the part's own selling price at the sale, so a price changed later changes nothing the buyer was told. Not chosen: the price on the day staff say what came back; the part's cost (a part without a cost would take nothing off).
- `order_item_components.unit_price`, typed as `unit_cost` beside it, default 0 (not kept: an order from before the column), written where `unit_cost` is written, the price the 'sum' pricing of `pg_bundle_price()` reads.
- `order_return_item_parts.kept_amount`, default 0: what the kept units of the part take off the refund, written when staff say what came back, so the refund and an invoice written later say the same.
- The share: the kept units' value over all units' value of the set by `unit_price`, times what the suggestion gives for the whole set. Without a `unit_price`: the parts' prices of that day; no part with a price: by units.

## What does a set's product page list? (architect, 2026-12-26)
- Exactly what a sale of the set hands over. A part that is switched off is sold in the set alone, so it is listed by its name and number, with no link and no price of its own; a part the set can no longer hold is not listed.

Related: docs/memory/commerce/order-returns-goods-into-stock.md, docs/memory/commerce/product-bundle-life-hunt.md
