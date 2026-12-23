---
name: special-character-names-hunt
description: Bug hunt of names with quotes, &, <>, %, a backslash, Turkish letters or an emoji from the save to every place that shows them (2026-12-22): fixed, clean, left
---

## Which name was followed?
- `Ali's "Çay & Kahve" <Şişli> 100% \ 🎁`, with a real tag name in the brackets so an unescaped one becomes an element. It was put into about 140 name and text columns of a seeded sandbox and looked for in a browser: an element of that name, `&amp;` or `&#039;` in a text, a script error.

## What was fixed (PR #17932)?
- A select box printed an option's label, and in a page layout its value too, unescaped: site form pick lists, country lists, a form list's browse field, the cart's product form. A value with a quote was cut there, so the choice was lost (`liveform.class.php`, `option_text()`).
- Page layouts printed a form field's label unescaped: the order preview, receipt and product form templates and 10 starter layouts.
- The visitor report's breadcrumb was escaped twice (`Ali &amp; Co`): `output_header()` escapes a crumb's label, so pass it as stored.
- Accounting PDFs drew an emoji as two empty boxes, the personal data PDF too (#17978, fixed after it) (`dompdf-embedding.md`).
- The orders list, the packing screen, pick waves and stock moves cut a product's name at a "<" (`pg_product_title_text()`).

## What read clean?
- The second save: 33 edit screens opened and saved unchanged; no name gained an `&amp;` or lost its backslash or emoji.
- The list searches: 39 lists find a record by its whole name, by address and by the box; the panel's search window too.
- Lists, row menus, drawers, confirmation boxes and notices of the panel, the ERP and the Workspace (channels, board, tasks, notes, tables, flows, calendar), the bell.
- CSV and .xlsx downloads, the channel's Markdown export, RSS, JSON-LD, Open Graph tags, print views.
- Mail subjects and HTML parts of form and order mails; public pages of the Store, Marketplace, Forum and Events templates.
- Site API answers carry stored values as they are (read in the code).

## What was left?
- #17975: the plain text part of an HTML mail drops what stands in angle brackets.
- #17976: the product screen's membership line prints the contact group's name unescaped.
- #17977: the orders summary's most sold products are cut at a "<".
- #18008: a field's label in the View Order template and in custom form layouts; the layout converter has to read `h()` first.
- A site's own layout file made before this keeps its raw label until it is generated again.

## What was not tried?
- Webhook deliveries, web push, SMS and WhatsApp texts, marketplace and accounting service uploads, e-documents, Workspace and campaign mails, the designer's canvas, a column still in 3-byte `utf8`.

Related: docs/memory/core/output-escaping.md, docs/memory/ui/form-screen-names-escaping.md
