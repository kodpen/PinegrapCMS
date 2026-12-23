---
name: order-history-reorder
description: Reorder of the order history (order_history_reorder.php): what comes back into the new cart, what is left out and named, an order nothing of which can be bought, two presses (#17589)
module: order_reorder
---

## How do the lines come back?
- `pg_order_reorder_lines()` (`includes/fn/order_reorder.php`) reads the shopper's own lines (an offer's gifts are left to the offer) and each goes in through `add_order_item()`: today's price, market, a recipient when the product ships now, the gift card limit.
- A line that reserved a place keeps `calendar_event_id` and `recurrence_number`; `check_reservations()` then refuses an event that is over or full.
- Before, the lines were written with a raw INSERT: a reserved ticket came back without its event (paid, no place held, no spot counted), and a product switched to shipped goods since had no recipient, so no address was asked.
- Product form answers, gift card recipients and a chosen payment schedule are not copied; the cart asks for them again.
- A donation's amount: `market-cart-donations.md`.

## What if something cannot be bought any more?
- A product that is gone, switched off or sold out (`pg_order_reorder_line_sold()`), a donation of unknown rate and a refused gift card line are left out and named in the notice: "These products cannot be ordered now and were left out: …". A name the order holds for several products (variants of a set) is followed by the line's code.
- The cart rules (`check_quantity()`, `check_inventory()`, `check_reservations()`) run before the redirect; their notices are shown on the next page.
- When no line is left the shopper keeps the cart they had, no order is written, and My Account says "None of these products can be ordered now.". Before, an empty order replaced their cart under "A new order has been created, and it appears below.".

## What do two presses do?
- One cart: `pg_order_reorder_repeated()` compares the session's last reorder (old order, new cart, time) for 10 seconds, while that cart is active and holds a line. Before, the first of the two stayed as a left cart in the order history and could be mailed a reminder.

Test: `tests/order_reorder_test.php`. Related: docs/memory/commerce/order-history-next-page-notice.md, docs/memory/commerce/customer-rhythm-reorder-link.md
