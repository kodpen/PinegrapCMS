---
name: order-event-names-day
description: Where the customer reads which event, day and hour an order's line reserved: the design templates' order page and receipt e-mail, one helper for both, the classic papers (#19348)
module: widgets_starters, checkout_reserved_events
---

## Where does a designed order say which event was bought?
- Under the product's name, in the order page and in the receipt e-mail: the event's name and, under it, its date and time (`__item_event_name`, `__item_event_date`). Each is left out when it is empty, so a line without an event looks as before.
- Every design template that lists an order's lines has both, not only those that sell places today: a shop adds an event's product to any template later.

## How does a template place them?
- `pg_sw_order_event_lines()` (`fn/widgets_starters.php`) gives one box with both lines; the box goes when the line reserved no event, so it leaves no gap. The receipt's row calls it with `true` (sizes written for a mail program) after the quantity, or after the name where the row prints no quantity.
- The order page is the editor's starter and takes the box through `starter_add`, after `__item_short_description` ([[design-template-starter-add]]). `tests/order_event_lines_test.php` reads every template for both.

## What does a site see whose order page was saved before?
- Its stored layout is not changed. The block above the order (`pg_order_view_told_html()`, `fn/widgets_order_told.php`) names every reserved event once a line, with its date, hour and place (`pg_order_view_told_events()`, [[yoga-studio-hunt]]), on the page and in the mail, while the layout binds neither token. Placing one of the two silences it.
- The same block speaks for a layout made from the palette's own order view, whose starter (`style_designer.src.js`) has no event lines yet.

## Which other papers name it?
- The buyer's printed sheet (`order_invoice_print.php`), under each line; the withdrawal page, its receipt, its mails and its panel screens, after the product's name (`pg_withdrawal_line_name()`); returns and the refund by lines ([[order-returns-without-delivery]]). Four nights of one stay read as four equal lines there, and the buyer could not tell which to tick (#22790).
- The pre-information form and the distance sales contract, of the cart and of the order, under the line's name (`pg_reserved_event_text()`, #23344). A copy kept with an order stays as it was accepted.

## Which cart notices name it?
- Those of `check_reservations()` (`fn/ecommerce.php`) for a line taken out or lowered: no longer available, closed, limited, only beside another ticket. `pg_reserved_line_name()` puts the event and its date after the product, as the cart line has them; the cart, the checkout and "Reorder" share them (#23295).
- The event was deleted: the product's name alone. Before, two dates of one product gave the same notice twice.

## In which words is the date written?
- As the event's page writes it (`pg_calendar_event_date_range()`): the page's or mail's language, the site's date order and its 12 or 24 hour clock. Event times are the site's own local times and are not moved to another zone.
- An all-day event has no hour; an event whose end is not shown has only its start; a date of a series with places of its own is that occurrence's.
- A series whose dates share their places names its first and last date and the hours, in the cart and at the checkout too (`pg_calendar_event_reserved()`, #20416).

## Why?
- Two dates of one class read the same on the order page and in the mail; without event tickets nothing the customer keeps said which one was bought (#19348).

Related: docs/memory/designer/widget-entity-fields-order.md, docs/memory/commerce/booking-deposit-order-names-day.md, docs/memory/erp/erp-order-line-event-date.md
