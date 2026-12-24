---
name: sold-out-refusal-sentence
description: Add to Cart of a product that sold out or was disabled answers one plain sentence with the store name, no SKU and no "An error occurred:" (#19479); mark_error()'s $heading
module: designer_messages
---

## What does a buyer read who adds a product that has just sold out?
- "Sorry, Green Office Chair is not currently available." in the red box, with no heading above it. The name is `pg_product_store_name($short_description, $name)`: the SKU stands in only for a product without a short description.
- `catalog_detail.php` writes it, for the classic product page, the designed one and a catalog card's button alike. The quick add of the classic and the designed cart, every layout of the order form and a saved line moved back to the cart say the same (#19535, PR #19799); `add_to_cart.php` answers the sentence as JSON, which has no heading. A page opened after the product sold out offers no button; a stale or cached one still sends the post.
- A product that was disabled has no page of its own any more: the buyer lands on that page's 410 answer, and on a classic page the refusal is read on the next product (#19538).
- Before: "An error occurred:" and "Sorry, 20G - Green Office Chair is not currently available."; the heading read as a fault of the site, and the SKU means nothing to a buyer.

## How is a refusal shown without the heading?
- `$liveform->mark_error($field, $sentence, false)`: the third argument, `$heading`, is true for every other caller, so their boxes are unchanged. It is stored as the field's `error_heading`.
- Both printers read it: `liveform::output_errors()` (classic pages) and `pg_messages_form_alerts()` (`includes/fn/designer_messages.php`, the Messages node and the page-level placeholder).
- The heading is left out only when every marked field of the form was marked so. One ordinary error beside it brings the heading back for the whole box.
- Marking the same field again without the argument gives it its heading back.

## Where is the old sentence still written?
- The Express Order's quick add (`express_order.php`) still names "SKU - Product name": issue #19535.

Tests: `tests/sold_out_refusal_test.php`, `tests/cart_refusals_test.php`.

Related: docs/memory/commerce/only-required-fields-hunt.md, docs/memory/ui/liveform-alert-markup.md, docs/memory/designer/messages-node-settings.md
