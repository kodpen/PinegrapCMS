---
name: order-returns-customer
description: Customer side of returns in My Account's order view: the switch, __returns / __return_form and flags, order_return.php, messages, mail, bell, the block for older layouts, the hourly limit
---

## When can a customer ask?
- While "Customers can ask for a return from their account" (Site Settings › E-Commerce › Store) is on: `config_text` row `customer_returns`, `pg_customer_returns_on()`, off until switched on; `pg_returns_customer_enabled()` asks for the tables too.
- Step 11.0.381 copied a true `ECOMMERCE_ORDER_RETURNS_ALLOWED` (data/config.php) into it. Off is written `'0'`, so a rerun keeps it.
- Only the signed-in owner, on a `complete`/`exported` order, per delivery whose goods left and whose window is open, while something is left on a line: `pg_return_customer_view()`, the same rules `pg_return_create()` applies to source `customer`.
- No right of withdrawal: a fault only ([[order-returns-exempt-lines]]). Scope: order-returns-scope.md. Staff: order-returns-panel.md.

## What does the order view widget give?
- `__returns`: every request with its status badge, lines, reason, both notes, the carrier and return code once approved, the tracking number, the refund due date ([[return-payment-not-recorded]]: none before a payment), the customer's moves. `__return_form`: one form per delivery, a quantity box per line, at most what is left of those sent ([[order-returns-only-what-was-sent]]), the reason, a note. HTML from `pg_returns_list_html()` / `pg_return_form_html()` (pure, `tests/returns_test.php`).
- Flags `show_returns` (list or form), `can_request_return`, `has_returns`. The starter tree has a "Returns Card" in the left column after the notes.
- The list shows whatever the setting says; the form and the moves need it. Guests who just ordered and the receipt e-mail see nothing.
- A layout that places neither token (every design made before) is given the returns card at its end, shown while the setting is on (flag `show_returns_card`, [[widget-default-parts-order]]).

## What does order_return.php do?
- POST with the CSRF token: `action=request` (ship_to_id, `qty[<order item>]`, reason, note), `withdraw` and `shipped` (return_id, tracking_number). Owner check on `orders.user_id`; anybody else gets one answer whether or not the order exists; a move no longer open is refused in plain words.
- Answers through liveform `order_receipt`, the widget's messages node, with `h()` on every message; goes back to `send_to` through `pg_safe_redirect_path()`.
- An emptied quantity box (`qty[<id>]=`) counts as 0 in `pg_return_check_lines()` (#857). Pieces: order-returns-pieces.md.
- Ten actions an hour per customer (`pg_return_customer_limited()`, shared with the storefront API): a withdrawn request can be made again, and each one mails and rings.

## What does the same form sent twice do?
- Symptom (#856): two clicks on "İade talep et" saved two identical requests (two mails, two bells, the second unit "Zaten iadede"). Inside the order lock and before the quantity check, `pg_return_create()` now looks for a `requested` return of the same order, delivery, source and person from the last `PG_RETURN_REPEAT_SECONDS` (60) with the same reason, note and lines (`pg_return_repeat_of()`, pure); found, it answers `ok` with that id and `repeat => true`, and `order_return.php` only says "received", without mail, bell or log.

## What follows a request?
- A mail to `pg_order_mail_address()` (`pg_return_send_request_mail()`, through the mail queue when the general job runs). A failed mail does not undo the request.
- Bell and push: action `order_return` (title the order number, `order_total` requested or shipped, `form_id` the return), for `manage_ecommerce` (`includes/notifications.php`), opening the return's screen (`view_return.php?id=<form_id>`; a row without one opens the order); external API subject `order`.
- Activity log lines for the request, the withdrawal and the parcel sent back.

## And the classic order view?
- The same list and form (PR #1617): [[order-returns-classic-view]].
