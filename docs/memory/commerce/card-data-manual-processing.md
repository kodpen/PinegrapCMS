---
name: card-data-manual-processing
description: Card data with no payment gateway (manual processing): the security code never stored, the number encrypted only, masked once the order is processed; refusal without openssl; hourly sweep
module: ecommerce
---

## What does the checkout store for a card order?
- `submit_order.php` writes `orders.card_verification_number = ''` always: the security code is never stored, masked or not (owner decision 2026-10-28, `workflow/decisions-made-product-39.md`).
- A gateway is chosen, whether or not anything was charged: the number masked (last four digits, `card-kept-by-order.md`).
- No gateway (`ECOMMERCE_PAYMENT_GATEWAY == ''`, staff run the card by hand): the number sealed in the authenticated form (`encrypt_credit_card_number()`, AES-256-GCM, `core/sealed-authenticated-form.md`); without encryption it is stored as `''`, never in clear.

## What does such an order read until the card is run?
- "Card to be charged", until Payment Received records the charge: `card-to-be-charged.md`.

## What happens without openssl or ENCRYPTION_KEY?
- The checkout refuses the card at validation (`credit_card_encryption_is_available()` false and no gateway): an error on `card_number`, "Card payments cannot be accepted right now. Please choose another payment method."

## When is the number cleared?
- Once the order is processed: it leaves `complete` (exported or cancelled). `pg_order_card_data_clear($order_id)` masks the number (unreadable → `''`) and empties the code, with an audit line (both masked there).
- At once: the order exports (`includes/fn/order_export.php`), once the file was sent (they mark the order exported) and Remove Card Data (`edit_orders.php`; with a payment gateway chosen: `card-last-four-with-gateway.md`).
- Every other path (list status edit, external API, Workspace, ShipWorks): `pg_order_card_data_sweep()` in `job.php`, hourly (`data/temp/card_data_swept.txt`), up to 10 × 200 orders, over `pg_order_card_data_sweep_where()` (any code, or an unmasked number of a status other than incomplete/complete). With the shop switched off too.

## What did running sites get?
- Step `upgrade_2026_11_0_card_security_codes()` (11.0.56): one `UPDATE orders SET card_verification_number = ''`; numbers of already processed orders are masked by the first sweep.

## Who sees the number in the panel?
- A role-3 user without `view_card_data` sees it masked; `pg_card_number_for_user($number, $user)` holds the rule (already masked or empty passes through). View Order (#15107) and Order Report's Card Number level (`update_summarize_by_name()`, #15150) use it for a decrypted and for a plain stored number: an old plain number showed in full. The report prints it nowhere else (no CSV). Print Order still has its own copy of the branch.
- The security code: View Order and Print Order read it through `pg_card_verification_number_for_user($code, $user)`, masked for the same user, '' for a NULL code (it logged a PHP deprecation each time, #21755).

## What does the order export show?
- What the order's screen shows the same person, in one file or several (`pg_order_export_order_cells()`, `tests/order_export_test.php`).

## Is the security code kept between submits?
- No. `liveform` keeps `card_verification_number` for the posting request only (`liveform::is_request_only()`, a static store): `get_field_value()` reads it there for validation and the gateway call; the session holds `''`.
- `output_field()` and `prepare()` draw the field empty, so after a refused submit the buyer types the code again. One rule for the order form (`submit_order.php`), the express order page and the Express Order widget; the card number and other fields come back as before.

## What is not covered?
- The six legacy gateways are frozen; their requests still send the code to the gateway, which is the payment itself.

Tests: `tests/card_data_test.php` (helpers, the liveform session and draw of the code, the panel masking rules and the screens' calls, the sweep condition, a source check that no file writes the code from a value).
