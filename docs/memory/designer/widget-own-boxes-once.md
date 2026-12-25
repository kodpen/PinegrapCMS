---
name: widget-own-boxes-once
description: Offers and messages the cart and Express Order widgets add by themselves stand once, where the design shows none; a bound box or list of the cart and product page keeps its classes and conditions
module: widgets_finish, widgets_cart, widgets_lists, widgets_catalog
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

## What does a cart box bound to a section keep?
- `applied_offers`, `pending_offers`, `quick_add`, `payment_periods`: the box keeps its classes, attributes, "Hide on" and conditions, and the section stands in place of its content (`pg_cart_fill_section_box()`). A paragraph, heading, list or table box becomes a `div`: it cannot hold a form.
- Symptom (#19829): the box was replaced by the section, which printed without the box's classes, at every size and whatever its condition said.
- An empty section takes its box along (`pg-hide-if-empty`), as `pg_cf_apply_section_bindings()` drops one: no empty card or margin.
- Applied offers hidden by their own box are added above the design by the rule at the top, for the sizes they are hidden at.
- The campaign gifts and Quick Add are read only where they are seen: `pg_sw_late()` leaves a marker, the finish pass builds the part once the conditions are decided.
- The product page's `product_lines`, `group_tree` and `keywords` do the same through the same function (#19927; `group_tree` printed nothing, the widget looks for its name in the tree). The other widgets always kept the box.
- So do its two lists, "Recipient picker" and the pick list of a group's products: each stays the design's own `<select>`. Before, the recipient list was drawn whatever its conditions said, and the pick list kept only "Show only when". They carry no `required`: a node holding a required control ignores its conditions.

## What does the canvas show?
- The placed box, once, as the page. The box the widget adds by itself is not drawn on the canvas.

Test: `tests/cart_auto_boxes_test.php`. Related: docs/memory/designer/cart-offers-periods-open-blocks.md, docs/memory/designer/widget-lists-checkout.md
