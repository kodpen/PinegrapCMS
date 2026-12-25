---
name: order-page-names-offers
description: The designed order page names an order's offers as the receipt does (order.offers), the price before a product offer, and its Discount row only with an order discount
module: widgets_lists_order
---

## Why did the designed order page print "Discount 0.00"?
- An offer lowers an order in two ways. An order discount is money of its own (`orders.discount`); a product offer lowers the line's price (`order_items.price`, `discounted_by_offer`, `offer_id`) and leaves `orders.discount` at 0. The Order View's starter drew the Discount row with no condition, so an order with only a product offer read 0.00 and named no offer (#20305).
- The row now carries "There is a discount" (`has_discount`): it stands only with an order discount.

## Which offers does the page name?
- The ones the classic receipt names, in its order: each delivery's lines, then the delivery's own (shipping) offer, the order's discount offer last, each once. Words: the offer's message, else its code (`pg_offer_public_label()`).
- The status is not asked: an offer switched off or ended after the order was applied to it all the same. Only a deleted offer is left out. The cart and checkout lists (`pg_sw_list_checkout_applied_offers()`) still ask for enabled ones.
- List "Offers applied to the order" (`order.offers`: `__offer_code`, `__offer_text`); the box goes with "Offers were applied to the order" (`has_applied_offers`).

## What is the price before the offer?
- `__item_original_price`, in the item loop and in `order.items`: the unit price the receipt strikes through (`pg_order_line_original()`, the price history at the order's time). Empty when no offer lowered the line, when no price is recorded for that time, and for an order kept in another currency than the shop's own: nothing is worked out.
- A "cheapest" result spreads its free pieces over the line ([[offer-every-n-cheapest]]): the list price is struck before the spread one (6 at 10.00 with two free: 10.00, 6.66). The page never asks an offer's kind, so a new kind needs nothing here.

## Who sees it?
- A new Order View widget and every design template, whose order pages open with the editor's starter; the templates' files hold nothing of it.
- A page saved before keeps its output, the 0.00 row too: the owner selects the row and picks "There is a discount" in "Show only when", and takes the offers list from "Lists in a record".

Related: docs/memory/commerce/offer-every-n-cheapest.md, docs/memory/commerce/order-event-names-day.md, docs/memory/designer/widget-lists-order.md, docs/memory/commerce/order-page-stored-figures.md
