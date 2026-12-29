---
name: cut-value-hunt
description: Bug hunt of values a column cannot hold (2026-12-29), too long texts, too large numbers, words an ENUM lacks: what was fixed, how it was measured, what read clean, what was left
---

## What happens to a value the column cannot hold?
- The session is not strict (`sql-silent-wrong-results.md`): a text is cut at the column's width, a number set to the column's largest, an unknown ENUM word stored as an empty text, and the query answers true.

## What was found and fixed? (PR #23476)
- Product import: a long title, meta description, keywords, part number, brand or custom field was cut; the row is left out and named (`product-import-row-refusals.md`).
- An order over 21,474,836.47 was stored as exactly that; it is refused before the payment, on the site, at the storefront API and at the counter (`submit-order-checks-split.md`).
- Affiliate sign-up: a postcode over 10 characters lost its end; the form refuses it and keeps what was typed. The contact's company takes the first 50 letters of the affiliate name on purpose, the affiliate keeps all 100.
- Checkout: the contact got the first 10 characters of a longer postcode (`address-text-lengths.md`).
- Classic field screen: a choice's notification addresses over 100 characters ended inside an address; its label and value over 255 lost their end (`custom-form-choice-mail.md`).
- Storefront API checkout: a tax number over 20 characters lost its end (`api-text-field-limits.md`).

## How was it measured?
- On a sandbox: the form or the importer is used as its user would, the row is read back and compared with what was typed. The list came from `information_schema.columns` against every INSERT and UPDATE of the table.
- Widths of a `varchar` are characters (`mb_strlen()`), of a `TEXT` bytes (65,535).

## What reads clean?
- Contact, user, shipment, key code and short link imports; marketplace order rows, ids and states; payment transaction ids; WhatsApp and Workspace events; live chat, comments, mail queue; page and record revisions; stock counts, product prices, ERP money, donation amounts, offers, shipping methods, returns.
- Cut on purpose and harmless: names a sign-in provider sends, `pg_contact_quick_save()`.

## What is left?
- The columns too narrow for honest use: issue #23482.
- The designer cuts a choice's label and value to 255 (`pg_cf_option_list()`) without a word; read, not tried on a screen.
- Read, not tried: `product_groups.variant_price_rules` and `marketplace_order_map.lines_json` (`TEXT`) with hundreds of options or lines; `smallint` sort orders; most `ENUM` and date writers.
- Billing custom fields and gift card recipients pass their column only when the box's `maxlength` is taken off.
