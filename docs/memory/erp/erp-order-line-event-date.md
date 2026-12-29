---
name: erp-order-line-event-date
description: The invoice made from an order names the event and its date in the line's description (#22818): in which words and language, what gives way when it is too long, what each accounting service receives
---

## What does an invoice line of an event's date say?
- "<product> - <event>: <date and time>, <place>", the order page's words (`pg_order_view_told_event_words()`), so that four nights of one stay are four lines a reader can tell apart. A line that reserved no event is the product's title as before.
- The text is stored in `erp_invoice_items.description`, so the invoice screen, the PDF, the e-document and a return (it copies the line's description) all say the same.
- Architect (2026-12-28): the date goes into the description when the invoice is made, in the order page's words and the invoice's own language, inside the e-document's length; a long product title gives way, never the date; invoices already made stay as they are.

## Where is it written?
- `includes/erp/order_line_event.php`: `erp_order_items_with_events()` reads the event of each line (`pg_calendar_event_reserved()`, once a date), `erp_order_line_description()` puts the text together. `erp_invoice_from_order()` calls the first, `erp_order_lines()` the second, so every door that invoices an order has it.
- The writers that send an order without an ERP invoice use the same two: the order screen's own Paraşüt invoice (`fn/parasut.php`) and the Xero and QuickBooks sync (`fn/accounting_sync_xero.php`).

## In which language is the date?
- The order's (`pg_order_mail_lang()`), which is also the invoice's own (erp-document-language.md); not the language of the person who presses the button. The product's title stays as the order keeps it.

## What happens to a deleted event, or a date taken off the calendar?
- A deleted event leaves the title alone. A date taken off the calendar is still named, without the order page's remark about it.
- A series whose dates share their places names its first and last date (commerce/order-event-names-day.md).

## What gives way when the text is too long?
- The column and Paraşüt hold 255 characters, and Paraşüt adds " (SKU)" by cutting the end of the text, where the date is. So the whole is kept to 255 less the code and its brackets: a place that does not fit is left out, then the title is cut with "…", then the event's name, never the date.
- Xero and QuickBooks take 4000 characters.

## What does İşbaşı receive?
- The line's `name` is the full text; `productDetail.name`, which opens the product's card, stays the product's own name (`erp_edoc_isbasi_card_names()`). Otherwise the first night sold would name the card for every later sale (erp-isbasi-product-card.md).

## Does the refund window name the event a second time?
- View Order > Refund adds the order line's event in small letters, and to the quantity box's name, only where the line's description does not hold those words already (`erp_order_refund_lines_events()`); until #23289 every line of an invoiced order named it twice.
- They differ, and both are read, when the event was moved after the invoice, the description was typed by hand, the panel is in another language than the order, or the place or a long name was cut from the description.

## What does not name the date?
- A delivery note made from the order (`erp/waybills.php`) still lists the title alone.

Tests: `tests/erp_order_line_event_test.php`, `tests/return_event_date_test.php`.

Related: docs/memory/erp/erp-order-overview.md, docs/memory/erp/erp-order-invoice-header.md, docs/memory/commerce/order-event-names-day.md
