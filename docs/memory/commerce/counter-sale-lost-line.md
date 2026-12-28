---
name: counter-sale-lost-line
description: The till (Create Order) after a request without an answer: it says the cart may be out of date, takes no further product, and loads the cart again by itself (#22872)
---

## What does the till do when the line drops?
- Whether the server took the last scan is not known. The foot line says so, and "The cart was reloaded; check it and try again" stands there only once the cart really came.
- The cart is asked for every 3 s and when the device comes online (`reloadCart()` in `add_order.js`).
- Meanwhile a scan, a typed product and a pasted list are not sent (`heldBack()`, with the error tone): the last one, scanned again, would be in the cart twice. Quantities, the customer and the tax switch set a value, so they may be sent.

## What went wrong before?
- The reload went over the same dead line and was never asked again, while the screen said "reloaded". A scan whose answer was lost was missing on the screen, was scanned again, and the customer was charged for two.

Tests: `tests/add_order_lost_line_test.php`.

Related: docs/memory/commerce/counter-sale-overview.md, docs/memory/commerce/sales-reps-hunt.md
