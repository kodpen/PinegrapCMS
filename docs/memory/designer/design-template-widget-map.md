---
name: design-template-widget-map
description: Which system widget or block carries each design template feature (shop, tickets, courses, booking, calendar, forms, map, push): kind, page key, place, how it takes the look
---

## What is this map for?
- Owner (2026-12-19, `workflow/decisions-made-product-264.md`): a template's content was not blended with the system widgets. This map names the part that carries each feature; the TG3 test (`designer/design-template-guards.md`) checks against it. Today's state: [[design-template-widget-census]]; standard pages: [[design-template-widget-map-standard]].
- Kinds are `pg_sw_widget_kind()` names. A page places a widget with `props.templateWidget` ([[design-templates-file-format]]).

## How does a carrier take the template's look?
- Through its own tree: the `widgets` entry draws the widget's parts with the template's classes and builders (an explicit `tree`), or `'tree' => 'starter'`, which takes the look from the theme (palette, look) alone.
- Never a copy beside it: no product card, event list, calendar grid or form drawn as plain blocks next to (or instead of) the widget. Words about the items (an intro, an FAQ) may stay; the items themselves come from the widget.
- A block carrier (map, push, course) keeps the palette block's structure, classes and `data-pg-*` marks; its CSS comes through `pg_designer_block_css()` ([[design-template-own-look]]).

## Which part carries each `features` word?
- `commerce` (shop): `catalog_listing` on `shop` (a group of the template's `catalog`), the listing also where a page sells a range (`tickets`, `memberships`, `donate`, `subscribe`); `catalog_item_view` on `product`; `shopping_cart` on `cart`, `express_order` on `checkout`, `order_view` on `order` and `email_order`; `cart_link` in the header. Shop pages carry `requires => 'ecommerce'`.
- A plan, pass, ticket type, membership or bouquet that is a product of the `catalog` is shown by a `catalog_listing` whose tree draws it as a card in the template's look, never by hand-drawn cards with the same names and prices.
- `tickets`: a ticket product (`gives_tickets`) shown by `catalog_listing` on `tickets`/`buy_tickets`, or a calendar event that takes reservations on `calendar_event_view` (Music, Zoo, Sports Club: [[design-template-zoo-refresh]]).
- `courses`: the course blocks (`data-pg-course`, [[designer-blocks-course]]) on the classroom and lesson pages and `my_courses`/`my_learning`; a course sold as a product with `private_folder`, shown by `catalog_listing`/`catalog_item_view`.
- Booking (the `booking` key, not a `features` word): `booking` (starter) on `book_online`, the trade's request form beside it ([[design-template-booking]]).
- `calendars`: `calendar_view` on `calendar` and `calendar_event_view` on `calendar_event`, with the `events` key ([[design-template-events-key]]); a home "coming up" band is a `form_list_view` of an events collection or a link to the calendar, not a list drawn by hand.
- `forms`: `custom_form` for every form (contact, newsletter, request, `blog_new`, `staff_entry`); its records shown by `form_list_view`/`form_item_view`. A GET search form (`role="search"`) to `search` or `shop` in the header is no stand-in.
- `maps`: the "Map of places" block (root `data-pg-map`, [[designer-blocks-map]]) on `contact` or `location(s)`, over a collection's `form_list_view`.
- `site_push`: the push ask block (`data-pg-push-ask`) on `newsletter`.
- `workspace`: no widget; a page that explains the support mailbox (Launch, App Studio).

## Where on the page does a carrier sit?
- In the main content under the page's heading band; a detail page's widget is the page body. `cart_link`, `login_region` and the search form sit in the shared header or account bar; a newsletter band above the footer.

Related: docs/memory/designer/design-template-widget-map-standard.md, docs/memory/designer/design-template-widget-census.md, docs/memory/designer/design-template-guards.md, docs/memory/designer/design-template-refresh-rules.md
