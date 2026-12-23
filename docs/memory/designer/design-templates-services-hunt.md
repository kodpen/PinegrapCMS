---
name: design-templates-services-hunt
description: Bug hunt of the Campsite, City Hall, Library and Marina templates opened on a site (2026-12-22, #17741): empty details and links, hours, sample times, figures; what read clean, what is left
---

## What was walked?
- Each template opened from Page Design Studio on a Turkish sandbox and published as the site's design: every page as visitor and member, record pages, e-mail pages, forms, bookings, at 1,440 and 390 px, light and dark, with the shop off, and published a second time beside the first.

## What was fixed (#17741)?
- City Hall notice without a document showed a dead "Download the document" button: a link is content for `pg-hide-if-empty` even with an empty address ([[widget-hide-if-empty]]). The file is also bound as text in a hidden `pg-field-value d-none` span outside the link, and the box is judged by that.
- Request pages printed the label of every question left empty. The four `$detail` helpers wrap label and value in one `row mx-0 px-0 pg-hide-if-empty`; a value made of nodes (a name, two dates) stays unless one of its nodes is a `pg-field-value`. Test: `design_template_request_labels_test.php`.
- Library: the hours line gave the Central Library Saturday hours its own page contradicts; a long availability badge ran out of its card on a phone (`text-wrap text-start`); Turkish texts named the branches in English.
- City Hall: the sample council session started at 18:00 where the council page says 14:00.
- City Hall and Library figures (186,000, 94%) were fixed text; they are `lang()` keys, so Turkish reads 186.000 and %94.

## How is a new detail row or download button written?
- A detail: `$detail(label, class, name, value)`; do not add `pg-hide-if-empty` to the value, the helper marks the pair.
- A link in a marked box: first a hidden `$span(sample, 'pg-field-value d-none', …, $bind('<field>'))` with the same field, then the link.

- The Library's title facts and "Where it is now", and the Events template's event card (date, time, location, price), are built the same way (#18536): `design_template_empty_labels_test.php`.

## What read clean?
- Links and buttons, sign-up, sign-in, every form with all and with only the required fields, bookings to the end, calendars, 24 e-mail pages with a record.
- A second publish doubles pages and forms with `-2` names, and makes no second products, calendar events or booking services.
- With the shop off no page links to the shop; the Library's cart, checkout and order pages show their empty state.

## What was left?
- Header on two rows at 1,440 px (Campsite) is `flex-xl-wrap`, the same in ten templates.
- The Charity and Music templates carry the same dead download button (`bug` issue).
