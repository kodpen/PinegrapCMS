---
name: express-order-gift-card-box
description: The gift card code box of the designed Express Order page: put into a layout saved without it while it is drawn, where it goes, the starter's twin block, the list of applied cards
module: widgets_express_order
---

## Why does a checkout show a gift card box its design does not have?
- While gift cards are accepted (`has_gift_card_code`), a layout with no control for `gift_card_code` gets the box when it is drawn: `pg_eo_gift_card_box_wanted()` asks, `pg_eo_add_gift_card_box()` puts it in. The stored tree is never written.
- Before, no shipped template's checkout drew the box, though the mail of a bought card sends its holder there. A card's code typed into the offer code box was answered as an offer code that was not found.
- A design with a control of its own is left alone, also one it hides under a condition: the question is asked before the visibility pass.

## Where does it go?
- Right after the offer code's block, as a card when that block is a card. Without an offer code: above the totals, under a label. Without totals: above the button that sends the order, else at the end.
- A block (`_pg_eo_block_path()`) is the widest part around the control or total that holds nothing else to fill in, no server section, no list and no purchase button. A table or a list is never opened: the box stands beside it. A cart table that ends in the totals gets the box under it.
- It is added after the visibility pass, so its place is one that is drawn.

## What is in it?
- `pg_eo_gift_card_box($as_card, $list)`: the code (`eo_field` `gift_card_code`), Apply (`eo_submit_update`) and the `checkout.gift_cards` list with a Remove link. A design that draws that list itself gets the box without it.
- The list has no amounts: the summary's gift card row gives them and follows a shipping method picked on the page; a list drawn by the server would keep the old figure.
- Store credit stands in the list as "Store credit"; Remove takes it off for this order, and the "Use my store credit" box above the code puts it back ([[express-order-store-credit-box]]).

## Which twins are kept together?
- The starter of the server (`_eo_default_designer_tree()`) calls the same builder; the editor's (`_buildExpressOrderStarterTree()`) writes the block out. The test compares them under Node.

## What does it not cover?
- A widget whose tree has no section binding draws the server's fixed layout, which has neither code box.

Tests: `tests/checkout_gift_card_box_test.php`.

Related: docs/memory/commerce/express-order-code-with-purchase.md, docs/memory/designer/checkout-open-blocks.md
