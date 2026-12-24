---
name: widget-own-boxes-once
description: Boxes the cart and Express Order widgets add by themselves (applied and suggested offers, checkout messages): once, only where a condition, an empty list or Hide on leaves none of the design in sight
module: widgets_finish, widgets_cart, widgets_lists
---

## When does the widget add a box by itself?
- Only where the buyer sees no other copy. The renderer marks each copy the design draws (`pg_sw_box_mark()`; `pg_sw_list_span()` marks each row of a list of the same things) and writes its own as `pg_sw_box_auto()`. The finish pass keeps or drops that one (`pg_sw_box_settle()`), because conditions and lists are resolved only there.
- A copy counts when it has content after the conditions and lists. Hidden at some sizes by Bootstrap display classes ("Hide on", its own or an element's around it), the widget's box is added for those sizes alone (`d-md-none`, `d-none d-md-block`).
- Hiding by a `style` attribute, a rule in a stylesheet, a closed tab or a modal is not read: such a copy counts as seen.

## Which boxes?
| Box | Placed by | None placed |
|---|---|---|
| Applied offers, cart | "Applied Offers" element, a box bound to the section, the list `cart.offers` | added above the content, after the suggested offers |
| Applied offers, Express Order | section, the list `checkout.offers` (the element prints nothing there) | added above the form |
| Suggested offers, Express Order | section, the list `checkout.suggestions` | added above the form |
| Messages, Express Order | Messages element, else the errors and notices section | added above the form |
- The cart's suggested offers follow its Messages element, which is put in when missing.
- Element and bound box both placed: both print, as the designer put them.
- Not added by themselves: the campaign gifts, Quick Add, the offer code box, the totals and the recurring totals; without their place they do not show. The gift card box of Express Order and the cart's Shipping row have their own rule ([[express-order-gift-card-box]]).

## What were the symptoms?
- Cart, a box bound to the section: the offers stood twice (#19484).
- Express Order with the offers or the suggestions as a list: twice. With the section inside a hidden container: not at all.
- Express Order without a Messages element and without the section: a refused order came back without a word.

## What does the canvas show?
- The placed box, once, as the page. The box the widget adds by itself is not drawn on the canvas.

Test: `tests/cart_auto_boxes_test.php`. Related: docs/memory/designer/cart-offers-periods-open-blocks.md, docs/memory/designer/widget-lists-checkout.md
