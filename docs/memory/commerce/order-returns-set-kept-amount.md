---
name: order-returns-set-kept-amount
description: What a set's part the buyer kept takes off the suggested refund and the return invoice (order_return_item_parts.kept_amount): the share, who writes and reads it, the last return, points, profit
module: returns_kept
---

## What does a kept part take off the refund?
- The kept units' value over all units' value of the returned sets, by the parts' price at the sale (`order_item_components.unit_price`), times what the suggestion gives for the whole sets, tax included ([[decisions-made-schema-125]]).
- One part without a price at the sale (0): today's prices of all of them, brought to the order's currency. No part with a price: by units. Only the proportion counts.
- Rounded once to the currency's smallest unit, then shared among the parts by largest remainder (`pg_return_kept_amounts()`), so the parts add up. All units kept takes off all of it.

## Who writes `kept_amount`?
- `pg_return_stock_parts_write()`, with the kept units; a figure put right writes it anew, but once the money went back never above what that refund left out (`pg_return_kept_after_refund()`, #23891). The cancel or restore of the return's exchange order too ([[order-returns-december-hunt]]). The refund and the return invoice read this figure alone.
- Rows written before this existed hold 0 until the kept figure is saved again.

## Who reads it?
- `pg_return_refund_plan()`: the suggestion is `pg_return_refund_figures()` of the lines that came back less their amounts. `kept` of the plan names the parts; View Return says "less 1 × Mug kept: 32.40" under it. Staff may type another amount.
- The API (`refund_suggested`, `kept_amount` per part) and the Workspace assistant's reading of a return.
- The return invoice (`includes/erp/return_kept.php`): one line at its full quantity and price, the amount taken off as discount with its share of the tax, the kept parts named as they were sold (`pg_return_kept_names()`). Its moves leave the kept units and their cost out.
- Reward points (`pg_credit_points_lines_refunded()`): the taken back points fall by the same share.
- An order's profit: the kept part's price (`erp_order_profit_returned_share()`) and its own cost ([[erp-order-profit-returns]]) stay sold. It is no goods lost.

## What when everything was kept?
- The suggestion is 0. "Record a refund made another way" with 0 marks the return refunded; a payment service takes no 0. A line of which nothing came back stands on no return invoice, and a return invoice of nothing else is refused.

## Does the last return give the kept part back?
- No, only a return of the part itself does ([[order-returns-set-kept-part-later]]). Money rounds to the cent by the last return taking the rest, so `erp_returnable_lines()` replays earlier lowered returns at their full worth first (`erp_return_kept_natural()`).

## Which return is a return invoice for?
- The hand-off carries `return_id` ([[erp-return-refund-hand-off]]). Opened without one, or through the API, the order's refunded returns, then the received ones, are laid over the units in order (`pg_return_kept_over()`).

## What if the kept figure changes after the paper?
- The paper stands. It is cancelled and issued again, as every issued invoice ([[erp-return-documents]]). Money already given back is not touched either: a set refunded whole and said to be kept in part afterwards takes nothing off, so its part gives nothing when it comes back later. Before #23891 the part's share was paid a second time.

## What does not change?
- The customer's mails and My Account name the amount refunded, never the suggestion, and the parts kept ([[order-returns-set-kept-told]]).
- Affiliate commissions: taken back only once the whole order's money is ([[order-returns-full-commission]]), so with a kept part they stay.
- Marketplace orders get the same suggestion on the return's screen; what a marketplace refunds is its own.

Tests: `tests/returns_kept_amount_test.php`.

Related: [[order-returns-set-parts]], [[order-returns-refund]], [[erp-bundle-lines]]
