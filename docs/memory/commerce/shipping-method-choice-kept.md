---
name: shipping-method-choice-kept
description: A shipping method the buyer chose is never changed for them: what the checkout does when another arrival date or address takes it away, and which method is ticked by itself (#20715)
---

## What happens when the chosen method is not offered for another arrival date or address?
- Nothing is chosen in its place. The page says "The shipping method you chose is not offered for this arrival date. Please choose another one." (or "for this address"), and the total holds no shipping until one is chosen.
- One exception (architect, 2026-12-25): a single method is left and it sends the goods. It is ticked, and the page says that it is the only one left. A pickup is never ticked by itself.
- Going back to the first date or address brings the first choice back, unless the buyer picked another one since. Each recipient keeps its own.

## Which method is ticked for a buyer who has not chosen yet?
- The designed Express Order: the cheapest method that sends the goods. When every method is a pickup, none: the page asks. The classic pages and the Shipping Method widget tick none, except a single one that sends the goods.
- A tick the page made is no choice: when that method goes, the next default takes its place without a word.
- A method that came with a submit, or is stored on the recipient, counts as the buyer's own.

## Where is the rule?
- `pg_shipping_method_choice($methods, $own)` (`includes/fn/shipping_method_choice.php`), pure. The pages' scripts keep no rule of their own: they send the buyer's own pick with `get_shipping_methods` (`chosen_method_id`) and draw the `choice` of the answer.
- A pickup is a method with a stock location (`pg_stock_pickup_method_locations()`); there is no other sign. A method only named "Shop pickup" counts as one that sends the goods.

## What does the submit do?
- `check_shipping_method()` refuses a method that is not offered for the day with the same sentence, on the classic and the designed checkout. The checkout of the storefront API is not written yet; it has to go through the same function.

Before #20715 the page ticked the cheapest method in place of the chosen one, a free pickup included, without a word.

Tests: `tests/shipping_method_choice_test.php`. Related: docs/memory/commerce/checkout-requested-arrival-date.md, docs/memory/commerce/stock-locations-pickup.md
