---
name: prototype-problems-what-counts
description: What the Prototype view no longer counts as a problem (PM3): addresses the server fills, a system widget's own buttons, e-mail and Page not found pages; the widgets' next-page settings read as links
---

## Why did the counts change?
- On a sandbox design of 37 pages (2026-11-29) 25 of 29 warnings were not the designer's to fix: an address the server fills read as broken, e-mail pages and the Page not found page as unreached, a widget's own buttons as links without a target; Cart to checkout was not drawn. Plan prototype-modern, step PM3.
- After it the Store template opened as tabs shows 4 (its footer's social links), down from 22.

## Which address is no hotspot?
- One holding `^^name^^` anywhere (`filledField()`), in every source of `nodeLinks()`: href, attrs, btn, a link in text or custom HTML. Its field goes to `collect().urls` once; a text link beside it keeps its index.

## Which buttons are no links without a target?
- In `design()`, a shared entry with a widget kind (`widgetKind()`) drops its own `btn`, `href` and `attrs` hotspots whose address is empty or `#` (Add to cart, Reply, Remove): they work by the widget's script or form. A link written in its text, one with an address, or one outside a widget stays.
- Why links too: on the Store template the comments widgets' Reply, Share and Cancel and the cart's Remove are content links and `a` elements with `#`, not buttons; counting only `btn` left 10 of its 14 rows.

## Which pages are not "pages no link leads to"?
- A page sent as an e-mail: the view passes `email` per tab (`_sdProtoTabs()`, again once the widget settings are fetched): `_sdPageIsEmail()`, or a page a tab's form names as `notify_page_id` or `confirm_page_id` (a template's contact and newsletter e-mails). The Page not found page: `design()` marks `notFound` when the page places a widget of kind `error_page`.
- `layout()` copies both to the page frame; `problemsOf()` leaves them out of `unreached`. Any other page no link or widget setting leads to stays listed.

## Which widget settings are next pages?
- `WIDGET_LINKS` adds `next_page_id` (checkout steps, affiliate sign-up), `next_page_id_with_shipping` / `_without_shipping` (cart, `widgets_cart.php`), `add_to_cart_next_page_id` (catalog), `add_button_next_page_id` / `skip_button_next_page_id` (order form), `cart_page_id`, `shop_page_id` (wishlist), `catalog_listing_page_id`, `catalog_detail_page_id`, `group_nav_page_id`, `terms_page_id`, `card_verification_number_page_id`, `address_type_page_id`.
- A value is a page id or, for an unsaved tab (a template opened as tabs), `tab:<key>`; `problemsOf()` finds the frame by either.
- Never a key ending in `_email_page_id`. They are read-only arrows as the other widget settings (K2); 0, '' and settings that do not parse give nothing; two keys naming one page give it once.

## How is it checked?
- `tests/proto_hotspots_test.php`: `test_proto_hotspots_filled_address_in_each_source`, `_widget_next_pages`, `_problems_only_fixable`.

Related: docs/memory/designer/prototype-problems.md, docs/memory/designer/prototype-hotspots.md
