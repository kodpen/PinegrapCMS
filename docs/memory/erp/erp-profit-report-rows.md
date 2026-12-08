---
name: erp-profit-report-rows
description: ERP profit and loss rows (#14519): no margin on a negative revenue, which By account row an uninvoiced order joins and its title, and how a bundle line without a stock move is costed
---

## When is no margin shown?
- `erp_profit_margin()` gives none (a dash) when the revenue is zero or below: a month or row of returns alone divided a loss by a negative revenue into a positive margin, "Net profit -200, margin 40%" (#14519). The API's margins follow it (null).

## Which By account row does an uninvoiced order join?
- `erp_profit_order_account_key()`: its ERP account, else its contact, else its buyer's name. Before #14519 every order with neither shared one row under the first buyer's name.
- A row an order opened for an ERP account takes the account card's title; it took the order's billing name, "#1043" for a walk-in sale.

## How is a bundle without a move costed?
- At its components' average costs (`erp_profit_bundle_unit()`); one component with no cost leaves the bundle with none, so the line counts in `uncosted_lines` with the note. Before #14519 the known parts alone were added, an understated cost with no note.

Related: docs/memory/erp/erp-profit-report.md
