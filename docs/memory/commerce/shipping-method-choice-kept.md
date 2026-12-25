---
name: shipping-method-choice-kept
description: A shipping method the buyer chose is never changed for them: what the checkout does when another arrival date or address takes it away, and which method is ticked by itself (#20715)
module: shipping_method_choice
---

## What happens when the chosen method is not offered for another arrival date or address?
- Nothing is chosen in its place. The page says "The shipping method you chose is not offered for this arrival date. Please choose another one." (or "for this address", "any more" when neither is the reason), and the total holds no shipping until one is chosen.
- One exception (architect, 2026-12-25): a single method is left and it sends the goods. It is ticked, and the second sentence is "The only one left has been selected." A pickup is never ticked by itself.
- Going back to the first date or address brings the first choice back, unless the buyer picked another one since. Each recipient keeps its own.

## Which method is ticked for a buyer who has not chosen yet?
- The designed Express Order: the cheapest method that sends the goods. When every method is a pickup, none: the page asks. The classic pages and the Shipping Method widget tick none, except a single one that sends the goods.
- A tick the page made is no choice: when that method goes, the next default takes its place without a word.
- A method that came with a submit, or is stored on the recipient, counts as the buyer's own; so does a click on the method the page has ticked already.
- The designed page posts it as `shipping_<id>_method_wanted` beside the ticked `shipping_<id>_method`, so it outlives a submit refused while nothing is ticked.

## Where is the rule?
- `pg_shipping_method_choice($method_ids, $pickup_ids, $own)` (`includes/fn/shipping_method_choice.php`), pure. The pages' scripts keep no rule of their own: they send the buyer's own pick with `get_shipping_methods` (`chosen_method_id`) and draw the `choice` of the answer (`chosen`, `default`, `state`, `notice`).
- A pickup is a method with a stock location (`pg_stock_pickup_method_locations()`); there is no other sign. A method only named "Shop pickup" counts as one that sends the goods.

## What does the submit do?
- The buyer is told once, in one voice: when a single sending method is left, the error at the top of the Express Order (designed and classic) ends with "The only one left has been selected.", as the list below it does, and the order still waits for another press. Before, the top asked to choose another method while the list had ticked the last one.
- `check_shipping_method()` refuses a method that is not offered for the day with the same sentence, on the classic and the designed checkout, and the refused recipient keeps no shipping cost. The checkout of the storefront API is not written yet; it has to go through the same function.

Before #20715 the page ticked the cheapest method in place of the chosen one, a free pickup included, without a word; the classic page kept the old shipping in the total.

Tests: `tests/shipping_method_choice_test.php`. Related: docs/memory/commerce/checkout-requested-arrival-date.md, docs/memory/commerce/stock-locations-pickup.md
