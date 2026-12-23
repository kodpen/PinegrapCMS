---
name: shop-off-event-short-link-window
description: Shop off: Create / Edit Calendar Event offers no Reservation Product but the event's own, the File Manager's short link window no Product Group or Product but the link's own type
module: shop_switch
---

## What does Reservation Product offer while the shop is off?
- A new event, or one without a product: only the empty choice, with "E-commerce is not enabled on this site." under the picker. An event that has a product keeps it, marked "(shop off)", and is saved with it.
- The save refuses any other product with the same sentence, reservations on or off, since `product_id` is stored either way. The stored product is read from the event's row (`pg_calendar_event_form_stored_product()`), never from the request.
- Reservations still need a product, so they cannot be switched on for a new event while the shop is off.
- Duplicate Calendar Event copies the product: a copy is not a choice. The external API and Pinegrap AI only read an event's product.

## What does the File Manager's short link window offer?
- A new link: Page, File and URL. A link that leads to a product group or a product keeps that type, marked; the other shop type is not offered.
- `view_folders.php` writes the choices for each stored type once (`shortLinkTypes`), filtered in PHP by `pg_shop_choices()`; the script holds no rule of its own.

## Why?
- #18015, #18016: both offered the shop's choices although the shop was off. `tests/shop_off_event_short_link_test.php`.

Related: docs/memory/commerce/shop-off-form-choices.md, docs/memory/ui/calendar-event-shared-form.md, docs/memory/ui/short-link-shared-form.md
