---
name: shipping-forced-methods
description: The methods offered when a recipient's lines share no zone a method serves, and the refusal that names a product no method carries (#18564)
module: shipping_forced_methods
---

## Which methods are offered when no method's zone is shared by every line?
- Those of the line whose slowest method (largest base transit days) is the fastest, without the zone's rates. `pg_forced_shipping_methods()` (`includes/fn/shipping_forced_methods.php`) chooses; `get_shipping_methods()` (`shipping.php`), both layouts of the Shipping Method step (`get_shipping_method.php`) and the date check of the address step (`shipping_address_and_arrival.php`) ask it. No other copy of the comparison.

## What about a line no method carries at all?
- Nothing is offered to the whole recipient, wherever the line stands in the cart, and the product is named. It stays in the cart until the shopper removes it. "No method" is what the shop can offer now: switched off, ended, not available today, or not for the address type counts too.
- Before #18564 such a line counted as 0 transit days: placed after a line whose method has 0 days it was ordered with that method, placed before it the order was refused without a product name (#18565).

## Where does the shopper read it?
- The Shipping Method step prints it above the shop's own "No shipping methods message", which names no product. `get_shipping_methods()` answers it with the code `line_without_method`: the shipping method widget shows it instead of the shop's message (a converted page prints both, as the classic one), the express order in its "We cannot ship to this address" notice.

Test: `tests/shipping_forced_methods_test.php`. Related: docs/memory/commerce/address-not-shipped-to-hunt.md
