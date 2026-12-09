---
name: bug-hunt-areas-myself-upsell
description: Bug hunt of myself_upsell.php (2026-12-09): no caller reaches its two functions, so no fault a user meets; the latent "myself" name mismatch, what was read, what is left
---

## Which area was it?
- `myself_upsell.php` (`get_myself_products()`, `check_myself_upsell()`) and the cart and order screens that would call them: the products a myself recipient already has, an order with no myself recipient, a product added twice, a gift card or a product that cannot ship, a visitor with no order, prices, escaping.

## Does any screen call it?
- No. Nothing includes `myself_upsell.php` or calls either function (searched all PHP, `.src.js` and the design templates). The cart widget, Express Order, Order Preview and `add_to_cart.php` never show a "ship to myself" upsell. The file stays: `decisions-made.md` lists it under code that looks dead but stays, not to be deleted by a worker.
- Opened by its address it only defines two functions and prints nothing, so it is no open door.

## What was fixed?
- Nothing: a fault no user can meet is not a hunt fault, and changing code nothing runs is clean-up, which the hunt rules leave to an audit proposal.

## What would be wrong if it were wired up again?
- `get_myself_products()` looks for `ship_to_name = 'myself'`, but the cart stores the buyer's own recipient as `lang('myself')` (`pg_ship_to_name_for_add()`, `pg_single_recipient_ship_to_id()` in `includes/fn/ecommerce.php`). On a Turkish site the name is the translation, so the list comes back empty; `check_myself_upsell()` compares the same literal and would offer the upsell on the myself recipient's own lines and on products it already has.
- `check_myself_upsell()` reads `$request['myself_products']`, `['item']['added_by_offer']` and `['item']['shippable']` without `??`: a caller that leaves one out gets a PHP 8 warning.
- Whoever wires it back first compares the name as `ship_to_name IN ('myself', lang('myself'))`, as `includes/fn/mail.php` does.

## What was read and found clean?
- `add_to_cart.php` (the "myself upsell" add, always to the myself recipient): quantity checks, the stock refusal, the gift card unit refusal, the escaped product name in the error, totals summed in minor units and shown with `pg_format_money()`.
- `add_to_cart.src.js`: it writes no HTML from the response.

## What is left?
- Whether `myself_upsell.php` joins `clean_up.php`'s removal list: the owner's call, already recorded in `decisions-made.md`; no question asked.
