---
name: saved-lines-reorder-hunt
description: Bug hunt of lines saved for later, retrieved carts, Reorder and the cart at sign-in (#17589, 2026-12-22): what was fixed, what read clean, what was left
---

## What was the area?
- `cart_action.php` (save, bring back), `order_history_reorder.php`, `reorder.php`, `retrieve_order.php`, `order_history_retrieve_order.php`, `connect_user_to_order.php`, `includes/fn/cart_link_owner.php`, `customer_rhythm_link.php`, the restore in the designer cart and express order widgets.

## What did it fix?
- Reorder: an event line came back without its place, a product that ships now without a recipient, an order nothing of which can be bought replaced the cart, two presses made two carts: `order-history-reorder.md`.
- Saved lines: Update reset a saved subscription's schedule, a sold-out line was deleted when brought back, a line brought back beside the same product passed its maximum, a recipient with saved lines only was asked for an address: `cart-saved-line-return.md`.

## What read clean?
- The reorder link of a mail: the signature, the 30 days, GET changing nothing, a second press into the same cart, the plan against stock and limits.
- Retrieve from the order history: only the account's own incomplete order (completed and cancelled refused, a guest or another account refused), shipping and applied gift cards asked again.
- The saved-cart link: a completed or cancelled order refused, owner, billing details, VAT id and custom answers reset, a second opening in the same session writing nothing; store credit of the builder dropped at submit (`pg_credit_card_usable_by()`).
- Sign-in: a guest's cart is bound to the account and keeps its lines; the account's earlier cart stays in its order history as an incomplete order. The two are never joined, so no line is lost or doubled.
- Saved lines in totals, tax, offers, stock, the cart link's count and the left-cart mail (`pg_order_item_active_sql()`).

## What was left?
- A saved line with a product form or a gift card stays beside the cart's line of the same product, and each line is held to the maximum quantity alone.
- A sold-out component of a saved bundle is found by the cart's own check, not when the line is brought back.
- A plain gift card the builder applied stays on a cart opened through its link by someone else: bug #17592.

Related: docs/memory/commerce/cart-link-order-owner.md, docs/memory/commerce/my-account-hunt.md, docs/memory/commerce/orders-cart-screens-hunt.md
