---
name: design-template-theatre-refresh
description: Theatre template 1.1.0 (TR13): the Theatre Calendar and its event page, ticket products that give tickets, gift cards, gifts to the theatre, product reviews with stars, footer links, its features
module: designer
---

## What did 1.1.0 add?
- `performances.php`: page `calendar` ("Theatre Calendar", widget `calendar`: `calendar_view`, every calendar, monthly, `event_page_id` the event page) and `calendar_event` (widget `calendar_event`: `calendar_event_view`, the starter with its reservation form). Both public, section fading in (`_fx` fade on view), linked from What's On and back.
- `shop.php`: ticket products carry `gives_tickets`; the Gift Vouchers group became Gift Cards (`gift_cards`, `THEATRE-GIFTCARD-<key>`, `'gift_card'` e-mail with `^^code^^`), on the Tickets page (`#th-gift-cards`); a Gifts to the Theatre group (`gifts`, `THEATRE-DONATE-<key>`, `'donation' => true`) on the Theatre Friends page (`#th-gifts`, widget `gift_catalog`).
- Product page: `comments` with `rating`, label Review, signed in, published at once, `notify_email`; widget `product_reviews` under `product_detail` in a fading `#reviews` section, as the market's (TR6).
- `features`: forms, commerce, calendars, tickets ([[design-template-features]]). Version 1.0.3 → 1.1.0, a fifth highlight.

## How does a template product give tickets?
- `'gives_tickets' => true` on a catalog product: `_pg_tpl_ticket_columns($p, $ready)` (`includes/fn/designer.php`) adds `gives_tickets = '1'` when `products.gives_tickets` exists (`pg_event_tickets_product_mark_ready()`), else nothing ([[commerce/event-tickets-model]]).
- A theatre ticket has no date: its code is shown at the box office to choose the performance. A dated ticket comes from a calendar event's reservation while Tickets is on.

## Where are the shop's features linked?
- Footer, only while `ECOMMERCE` is on when the template opens (`$shop_on` in `$footer`): Tickets and Gift Cards under Your Visit, Make a Gift under The Theatre. Theatre Calendar is linked on every site. The header is unchanged.

## What is not built?
- No sample calendar or event: a template has no key for them, so the calendar shows its empty text until the staff add events under Calendars. The PR (#13464) names it under "Needs from the designer".
- The old `THEATRE-GIFT-*` vouchers were plain products with no code; 1.1.0 drops them from the catalog. A site that opened 1.0.x keeps them as the operator has them.

## Which tests cover it?
- `design_template_theatre_performances_test.php` (`test_theatre_performances_calendar`), `…_shop_test.php` (groups, `test_theatre_shop_gift_cards_and_tickets`, reviews), `…_assembly_test.php` (features, version, the review thread), `…_test.php` (footer links by the shop switch), `design_template_product_kind_test.php` (`test_tpl_product_ticket_columns`).

Related: docs/memory/designer/design-template-theatre.md, docs/memory/designer/design-template-market-reviews-favourites.md
