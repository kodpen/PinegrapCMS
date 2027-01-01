---
name: erp-order-profit-returns
description: A return invoice lowers the revenue and product cost of the order's Profit card and Profitability; a refund of the same money counts once; the card says which was used (#21061)
---

## What does a return invoice take off an order's profit?
- `includes/erp/order_profit_returns.php`. Architect (2026-12-25, message 8766): it lowers the revenue without its tax on the Profit card and in Profitability; a cancelled one stops counting (a draft never counts, as in Profit and loss).
- Its units' cost comes off too, on rows below zero `returned:<order_item_id>`: on an order costed by its invoice at the cost of the return's stock moves (`erp_profit_move_costs()`, the reader of Profit and loss), else the returned part of the line's `item:` row. One unit sold and returned in full reads revenue 0, cost 0, the fees kept.
- A returned set with a kept part: on the `item:` row what came off is the cost of the parts that came back (`erp_order_profit_returned_by_cost()`, the kept parts from `order_return_item_parts`), by the parts' own cost; the units still fall by the share of the price (#22670). A kept part returned later takes its own share and cost off, once (#23720).
- The cost comes off whether or not the goods went back on the shelf: the return's move is written either way, and goods that are lost are a line of their own in Profit and loss.
- A unit refunded before it was sent (`unsent:`) and then put on a return invoice loses its cost once (`erp_order_profit_returned_units()`).

## How do a refund and a return invoice of the same money count once?
- `erp_order_profit_given_back()` (pure). A refund that names its lines (`lines:` notes, `erp-order-refund-lines-noted.md`, or "Return request #<id>") is tied to the return invoice by them: units both name count as the return says, and beside them no more of the refund than it has more than they credited (#24240: nine bags of a pallet, €40.77 refunded for one unit and credited as 0.1364 of it, came off twice).
- What nothing ties: the larger of the two sums, compared with their tax, as paid; only the refund's excess loses the order's share of tax. What a tied refund left unpaid of its units' credit is weighed there too (#24269).
- The money given back is the payment's and the gift cards' part (`erp-order-profit-rates-revenue.md`).
- Every invoice line returned in full: revenue 0, whatever was refunded. So is every cent paid given back.
- The Profit card says in a sentence which was used (`erp_order_profit_given_back_text()`).

## What does a refund take off when a gift card was sold beside goods?
- `erp_profit_order_lines()` gives a refund that names its lines to those lines: the card's refund leaves the goods' revenue whole, the goods' refund takes the goods alone. One that names none (a typed amount) is shared by what is left of each, and the Profit card says so.
- The Profit card, Profitability and Profit and loss (orders without an invoice) read it from there. An order sold with a card and refunded has `gift card refund` in its basis, so older ones are worked out again.
- `gift_card_revenue` of `erp_order_profit_input()` is what is left of the card after the refund; `gift_card_charged` is the whole.

## When is it worked out again?
- `erp_order_profit_with_returns()` puts the standing return invoices in the basis (`return <id>=<total>`), so the hourly recheck reworks the order when one is written or cancelled, and older orders that have one after the update. What the buyer kept of a returned set is in it too (`kept <line>:<product>=<units>`).

## What does Profitability show?
- Units, revenue share and product cost without the returned units (`erp_profitability_orders_sold_lines()`). An order given back whole keeps its lines with 0 units, to carry its fees.
- It still differs from Profit and loss by money refunded without a return invoice (Profit and loss reads documents only) and by the day: an order counts on the day it was placed, a return invoice on its own date.

## Where is it tested?
- `tests/erp_order_profit_returns_test.php`.
