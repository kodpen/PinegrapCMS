---
name: express-order-post-names-and-address
description: The Express Order post: the customer's own saved address is updated under any language's word, an offer without a message is named by its code, a refused quick add names the product alone
---

## Which address book entry does an Express Order update?
- The one `pg_account_saved_address()` finds, as the classic shipping step does: the recipient's name, and for the customer's own recipient the entry under any language's word (`cart-own-recipient.md`). The entry keeps its stored name.
- Before (#18947): the exact name alone was looked up, so after the site's language changed an order added "myself" beside "kendime".

## What does the notice of a code that does not apply yet name?
- Each running offer of the code by `pg_offer_public_label()`: its message, or the code when it has none; the query reads `offers.code` for it. `shopping_cart.php` and `pg_cart_offer_code_not_met_text()` say the same sentence the same way.
- Before (#19025): "The Offer Code that you entered () is valid, but …".

## What does a refused quick add say?
- "Sorry, Green Office Chair is not currently available." with the store name, no SKU and no "An error occurred:" above it, as on the product page (`sold-out-refusal-sentence.md`).

## Which session value may be missing?
- `$_SESSION['software']['update_contact']` exists only after a signed-in customer cleared the box; every reader asks with `isset`. The page read it bare, which wrote "Undefined array key" to the log at a signed-in customer's update with the box ticked.

Tests: `tests/express_order_post_names_test.php`.

Related: docs/memory/commerce/express-order-overview.md, docs/memory/commerce/cart-own-recipient.md, docs/memory/commerce/sold-out-refusal-sentence.md
