---
name: base-currency-changed-hunt
description: Bug hunt of a shop that changes its base currency (2026-12-25, #20614): figures the move leaves in the old base and how they are printed, what read clean the day after, what was not tried
module: base_move_past
---

## What was walked?
- A US dollar shop on the sandbox: 560 orders, 97 ERP invoices, tills, a cheque, a quote, gift cards, store credit, commissions, a subscription, returns, a TRY market's order. It moves on Edit Currency to EUR at 0.5, to JPY and to KWD; 55 panel screens, the customer's own pages and API answers are held against those of the day before.

## How is a figure the move leaves in the old base read?
- `includes/fn/base_move_past.php`. A past use of a card (`applied_gift_cards.old_balance`, `new_balance`) is told by `orders.order_date`, a commission paid out by its status and both of its times, each held against the move's second.
- A card's balance after a use: in today's base on Edit Gift Card, View Order, Print Order and the API; in the order's own currency on the receipt, its mail and the customer's order page. Before, $70.00 read €70.00 in the panel, and a TRY market's order said ₺40.00 for $40.00 with or without a move.
- A commission paid before the move prints in the currency it was paid in ($9.99, not €9.99); the Paid totals, the Excel file, the API and the assistant count it at the move's rate. Saving it as paid again writes nothing, as its time tells its base.
- Only the last move is known: after a second one a figure older than the first is read as the second's old base.

## What else was fixed?
- What the parts of a set cost when it was sold (`order_item_components.unit_cost`) is converted by the ERP's part; a set sold while that part is open keeps no cost and takes the average later. Before, an order worked out after the move took the old figure as the new base.
- The contact's Journey and the Workspace customer card print an order in its own currency; before, always under the base's symbol.
- A base without decimals: `pg_order_base_amount()` and `pg_order_base_sql()` round to its smallest unit, so a yen shop's totals have no fraction.
- "What to look at by hand" names the enabled offers with a figure in a text customers read ("Orders over $100").

## What read clean?
- Orders, returns, refunds waiting, reports, ERP documents, tills, aging, VAT, Profit and loss, subscriptions, prices, offers, shipping methods, the site's order history. The question on the save says what is converted, left and looked at by hand.
- Rates after the save: the new base 1, the others rebased. The old base's currency deleted afterwards: figures read "53.70 USD", a renewal's rate comes from the rate history.
- Stored amounts after a move to yen are whole; to dinars two decimals are kept.

## What is left?
- A commission paid before the move and set back to Payable is due at its old figure: an issue that waits for a decision.
- An option named "$10" and any other text the owner typed stays.
- Not tried: a refund, a renewal or a send at a real service; MySQL.

Tests: `tests/base_move_past_test.php`.

Related: docs/memory/commerce/base-currency-overview.md, docs/memory/commerce/base-currency-move-balances.md
