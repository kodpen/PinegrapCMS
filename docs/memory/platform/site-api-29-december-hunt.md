---
name: site-api-29-december-hunt
description: Bug hunt (2026-12-29, #23335) of the site, mail, personal data and API changes that landed from 28 December 12:00Z on, walked together on one florist's site: fixed, read clean, left
---

## Do the site, mail and API changes of 29 December break each other?
- One seam did: a "<" that opens no tag, which the API, forms and mails keep, was still cut with all that follows it where a text went through `strip_tags()`.
- Walked in Chromium at 1440 and 390 px with one visitor, "Ann O'Hara & Sons", a product `Blush <3 "Roses" & more`, an event `Wreath <3 "making" & tea` in "Studio <2", in English and `/de/`; page, mail, My Account, panel, REST and MCP held side by side.

## What was fixed?
- A booking's name and notes: "Two of us <3" was kept as "Two of us".
- A product page's title, og:title and description: "Blush" for the whole name (`commerce/product-name-less-than-sign.md`).
- The mails about an event moved, deleted or put back named it "Wreath" and its place "Studio"; the tickets page and the door's list cut the place.
- One function answers for all: `pg_text_without_tags()` (`includes/fn/seo.php`).

## What read clean?
- Sign-up, contact form, order request with a reply, comment, password reset before and after a new design, e-mail preferences.
- Four orders, one in German, one of an event ticket: page, receipt with contracts, payment, shipment, cancellation, return and refund mails and the API agree on names, amounts and dates.
- Withdrawals by link, REST and MCP: `mark_handled`, `open_return`, `refuse` (dry run and real), the refusal once answered.
- REST and MCP give the same answer for orders, withdrawals, bookings, products, forms, comments, events and tickets; a key with narrow rights is refused by both.
- An event moved, unpublished, deleted; a product renamed, binned, restored; an article unpublished and deleted: page, lists, feed, sitemap, search, `.ics`, tickets page.
- A design published over another, twice, with readers on the site: about two seconds of 404 while the old pages are in the bin (`designer/design-template-replace.md`), then every old mail link leads right.
- The copy and the erasure of the visitor, orders invoiced first: every link of the old mails then answers without a name; what still holds it is what the screen lists.

## What looked wrong and is not?
- A ticket product stays for sale after its last event is deleted (`commerce/event-ticket-only-by-date.md`).
- An invoice made from a paid order stands open in the ledger until its receipt (`erp/erp-order-paid-invoice-open.md`), so the erasure screen says the person owes it.
- `X-Dry-Run` is a header in REST; `dry_run` is a field in MCP only.

## What is left?
- "Move to another date" cuts a "<" in an event's place (`event_ticket_move_html.php`): the function is held by #23237.
- The receipt of the Events design has no line for shipping: its shop sells passes. A florist's products sold under it show a total above the subtotal with nothing to explain it.
- Not walked: a sent text message, a card payment.

Related: [[late-december-site-api-hunt]], [[product-name-less-than-sign]], [[event-changed-notice]], [[design-template-replace]]
