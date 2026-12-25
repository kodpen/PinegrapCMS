---
name: order-mark-shipped
description: "Mark as shipped" on View Order's shipment card (DW1, #12335): what it writes, where it is drawn, the line about the shipping e-mail, the bulk confirmation's text, pg_order_shipped_mail_status()
module: order_ship_mark
---

## What does "Mark as shipped" write?
- Owner (2026-11-28): poll 264 (`workflow/decisions-made-product-123.md`). A quiet button under a shipment card's Tracking Numbers; help "Saves today as the ship date with the tracking numbers and stays on this order."
- It posts `submit_mark_shipped` = the address id. `view_order.php` reads the address again (`pg_order_ship_mark_read()`) and sends `update_order()` one recipient: what "Mark Shipped Selected" sends (`pg_shipping_bulk_mark_recipient()`: today's ship date, every line shipped less what was refunded before sending, `shipped` true) plus the numbers typed in that card (`pg_order_ship_mark_request()`).
- The numbers go once each; one already on the card goes with the carrier chosen in its select, as Save sends it, and a parcel recorded since the screen was opened stays (`pg_order_opened_tracking_request()`, `order-screen-opened-earlier.md`). A shipped quantity typed beside a line goes as typed (next section); nothing else typed on the screen is written. Save is unchanged.
- The order opens again with "The shipment has been marked shipped." and the saved values (`remove_form()` before the notice).

- The check and the write run under one named lock per order (`pg_order_ship_mark_lock()`), as do "Mark Shipped Selected" and the Workspace change: of two people at once, one marks and the customer gets one e-mail (#18420).

## What of a shipped quantity typed beside a line?
- It is what goes today: `pg_order_opened_shipped_request()` reads the boxes as Save does, a figure out of range refused on its box. A box nobody touched, or one emptied, sends its line in full.
- Before, 36 typed of 60 was stored as 60 and so was the delivery note.
- A pack closed "Short" is not read here: #20741.

## Where is it drawn?
- Not on a cancelled or incomplete order, not on an address whose every parcel came back, not on one whose customer was told of a number already, and only while the address has a line to ship (`pg_order_ship_mark_offered()`). Told is `pg_order_ship_mark_has_told()`: a numbered parcel whose `source` is not `carrier`; a label is bought silently (#16440, `order-ship-mark-hunt.md`). Marking one address leaves the others offered.
- While one is drawn, a hidden unnamed submit button opens the form: Return in a field presses the form's first submit button, which would otherwise be the first card's mark. Unnamed, it posts as Save and Ctrl+S still finds the real Save.

## What says whether the customer is told?
- `pg_order_shipped_mail_status()` (`includes/fn/order_ship_mark.php`): `ready` when an `order_shipped` profile is enabled, for every order, plain text or with its HTML page still there; `flow` when none is but a live flow mails the customer (`pg_event_flow_mails('order.shipped')`: a published graph that starts on the event and has a Send an e-mail box to the record's person or to an address read from the run); else `none`.
- `pg_order_shipped_mail_ready()` is `ready`.
- Under the button (`pg_order_ship_mark_mail_line()`): ready: "The customer gets the shipping e-mail." with the contact's address, else the billing one; none: "No shipping e-mail is set up: the customer will not be told." and "Set it up" (`view_email_campaign_profiles.php`). Nothing for `flow`, a marketplace order (its buyer is told by the marketplace) or an order with no address.
- "Mark Shipped Selected" (`view_orders.php`): ready keeps the question that promises the e-mail; none says the order(s) are marked and the warning, with the "Set it up" link (`data-confirm-link-href`/`-text`, `pgConfirm()`'s `link`); flow says neither.

## Why `flow` says nothing?
- The flow's own conditions decide whether this customer is mailed, so the screen neither promises nor warns. A paused or deleted flow mails nobody: `none`, and the warning is back (`new-site-shipping-mail-flow.md`).

Test: `tests/order_ship_mark_test.php`.
