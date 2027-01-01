---
name: order-returns-set-kept-part-later
description: A set's part the buyer kept can be returned later: up to the kept units, for the share taken off the first refund; how its rows, money and return invoice are counted
module: returns_kept_later
---

## Can a kept part of a returned set be returned later?
- Yes, up to its kept units, for the share the first refund left out ([[order-returns-set-kept-amount]]), as a return of its own with its own return invoice (#23720). Before, it was refused with "the shop can refund by hand".
- The customer's last day is the delivery's own (`pg_return_period_days_of()`), not counted from the first return. Staff and the API without `customer_rules` are not held to it.
- My Account (both order pages), Record a Return Request, `POST /orders/{id}/returns` and the storefront API (`parts` of an item: `product_id`, `quantity`) allow the same: `pg_return_later_check()`.

## How is it stored?
- An `order_returns` row whose set line has quantity 0 in `order_return_items`, with a row per part in `order_return_item_parts`: `quantity` the units that come, `kept_quantity` those that did not arrive, `kept_amount` 0, `refunded_quantity` those its refund paid for ([[order-returns-set-kept-paid-units]]).
- So code that reads return items must not take quantity 0 as "nothing": `pg_return_later_items()` gives the parts as `coming`.
- One return asks for a line's whole sets or its kept parts, never both.
- Open units: the kept units of the returns whose goods are in, less the later returns that are not refused or closed.

## What does it give back?
- `pg_return_later_worth()`: the kept units are laid over the first returns in order, and each later return takes the difference of two running sums. So one unit at a time or all at once gives the same total, never above what was taken off. A refund that took nothing off leaves nothing to give, and no return invoice opens for such a part.
- The refund plan's remaining money caps it as any refund. Known limit: a part already refunded by hand on the order's screen, tied to no return, is not recognised; only that cap holds.

## What of the return invoice?
- `includes/erp/return_kept_later.php`: a line of the part's own product, `parent_line_id` the set's invoice line, its tax inside the share, worked out over all that came back of the line so far (each part rounded alone credited a cent of tax too much, #23891). It does not raise the set line's `returned_qty`. It never credits more than is left of the set's line, tax included.
- Opened from the return (`return_id` of the hand-off) the set's line comes with 0 and the parts beside it. A second press credits nothing.
- View Order's "Issue the return invoice" finds the part whose refund somebody else made, the first refunded first (`erp_return_later_waiting()`, #23891). Before, that form had only the set's empty line, so whoever refunds without the ERP left a paper nobody could write.
- It is written also when every set of the line is back already.

## Who else counts it?
- Stock and its cost by the part (`erp_return_part_moves()`), the goods report, Profit and loss, the order's profit, the tax report, the accounting services' refund of exchanged goods ([[accounting-sync-exchange]]), reward points and store credit, exchange orders, carrier labels (the parts, not the set).
- While a later return stands, "Goods given back to the customer" of the first is refused: `pg_return_later_in_the_way()`.

## Why does the part's name stand above its box?
- Beside it, a phone's narrow table column broke the name in mid-word, and a site theme that draws every input as a block put the name under its box.

Tests: `tests/returns_kept_later_test.php`.

Related: [[order-returns-set-parts]], [[order-returns-only-what-was-sent]], [[order-returns-customer]], [[erp-return-documents]]
