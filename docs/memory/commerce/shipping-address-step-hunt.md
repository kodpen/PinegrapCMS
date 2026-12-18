---
name: shipping-address-step-hunt
description: Bug hunt of the classic checkout's Shipping Address and Arrival step (2026-12-18): what was fixed, what read clean, what was left
module: widgets_shipping_address
---

## What was read?
- `shipping_address_and_arrival.php` (the submit of the classic page and of the Shipping Address and Arrival widget) and `includes/fn/widgets_shipping_address.php`; the address book write and the verified address box only where the step calls them.

## What was fixed?
- A requested arrival day before a pre-order of the recipient's lines ships was accepted here; the shipping method step then refused it with no date box to change. The step refuses it now (`checkout-requested-arrival-date.md`, `product-preorder.md`).
- The check that some method meets the day looked the shipping cut-off up by the day alone: a disabled or ended arrival date's passed cut-off on the same day refused a day the next step would offer. It reads `pg_arrival_date_cutoff()` now (`checkout-arrival-date-offered.md`).

## What read clean?
- Recipient gate: `ship_to_id` of another order, of no order, missing or not found is refused in the handler and the widget; a completed or exported order is refused by `init.php` and the widget.
- Arrival dates: only an offered id is saved; a custom day must be real, not past and not after its latest day; the widget's date box has the same `min` and `max`, both from the site's date.
- Custom shipping form: required fields are checked by `submit_custom_form()` (`'require' => true`); typed values come back after a refusal.
- Country and state: the state is required where the country has states, the zip code where the country asks it; the widget's script follows the same lists. Saved values go back into the form escaped (`_pg_acct_fill_values()`), the CSRF token is checked first, every handler message goes through `lang()`.

## What was left?
- A submit with an expired session runs `initialize_order()` before the recipient check, so it opens an empty order before the refusal; every classic checkout handler does the same.
- The step does not check that the recipient still has an active line; the next steps handle an empty recipient.
