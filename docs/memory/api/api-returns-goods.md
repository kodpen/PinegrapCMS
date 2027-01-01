---
name: api-returns-goods
description: POST /returns/{id} with items (receive, stock): fit units, locations, parts of a set, stock_moves in the answer and the rehearsal, 409 stock_refused; the Workspace assistant's goods field
module: returns_stock
---

## How does an app say where a return's goods go?
- `action` `receive` takes `items` (optional: left out, no stock moves); `action` `stock` says it later or puts it right on a return received, refunded or closed, and moves no status.
- An item: `order_item_id`, `fit_quantity`, `fit_location_id` (open to sale; left out on a site without locations), `unfit_location_id` (closed to sale; left out: nowhere), `unfit_reason`. A set takes complete sets, or `parts` [{product_id, fit_quantity, kept_quantity}] naming every tracked part. `kept_quantity` is optional, 0 when left out; a part without tracked stock takes it alone.
- The rules are the screen's (`pg_return_stock_prepare()`, `commerce/order-returns-goods-into-stock.md`), run before the rehearsal stops.
- `fit_quantity` is a whole JSON number or text of digits alone: "1.000" and "1,5" sent as text are refused.

## What does it answer?
- `OrderReturn.items` carry `fit_quantity` and `fit_location_id`, null while nobody has said, and `parts` of a set ({product_id, quantity, kept_quantity, fit_quantity, kept_amount}), empty while nothing is written (`commerce/order-returns-set-parts.md`).
- An item with `quantity` 0 and `parts` is a kept part that came back later; `POST /orders/{id}/returns` asks for one by `parts` (`commerce/order-returns-set-kept-part-later.md`).
- `refund_suggested` (one return that can be refunded, not a list; also in a refund's rehearsal) has the kept amounts off already (`commerce/order-returns-set-kept-amount.md`); on a return refunded for less it is the rest (`commerce/order-returns-refund-the-rest.md`). `paid_back_by_hand` beside it: `commerce/order-returns-first-refund-ceiling.md`.
- `stock_moves` lists what this call moved ({order_item_id, product_id, location_id, quantity signed, fit}); empty on a read and on a repeat. A rehearsal has it in `detail`.
- 422 on `items` for a wrong figure or location; 409 `stock_refused` when the units are no longer there; 409 `return_not_movable` for `stock` before the goods arrived. `close` puts nothing right; `give_back` takes the units out again.

## What does the Workspace assistant propose?
- The field `goods` of a return moved to received, one entry a line: `order_item_id fit=2 into=1 unfit_into=3 reason=cracked`, a set's part as `order_item_id/product_id fit=1 kept=1` (`ws_ai_store_return_goods()`). The card shows product and location names. It offers no correction.
- An item or a set's part named twice is refused, equal entries too (`goods` is marked `'each'`, #23902). In one text a comma before a digit ends no entry: `12 fit=2, 13 fit=1` is two, `12 fit=2,13 fit=1` is refused. A reason keeps its comma only in a list, and one that holds another entry (`reason=wet,13 fit=2`) is refused.

Related: docs/memory/api/api-returns.md, docs/memory/api/api-stock-location-closed.md
