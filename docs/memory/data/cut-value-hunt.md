---
name: cut-value-hunt
description: Bug hunt of values a column cannot hold (2026-12-29), too long texts, too large numbers, words an ENUM lacks: what was fixed, how it was measured, what read clean, what was left
---

## What happens to a value the column cannot hold?
- The session is not strict (`sql-silent-wrong-results.md`): a text is cut at the column's width, a number set to the column's largest, an unknown ENUM word stored as an empty text, and the query answers true.

## What was found and fixed? (PR #23476)
- Product import: a long title, meta description, keywords, part number, brand or custom field was cut; the row is left out and named (`product-import-row-refusals.md`).
- An order over 21,474,836.47 was stored as exactly that. The columns are bigint since 2026.11.0; above the largest an order holds (`commerce/order-largest-total.md`) it is refused before the payment, on the site, at the storefront API and at the counter.
- Affiliate sign-up: a postcode longer than its column lost its end; the form refuses it and keeps what was typed.
- Checkout: the contact got the first characters of a postcode longer than its column (`address-text-lengths.md`).
- Classic field screen: a choice's notification addresses, label and value longer than their columns lost their end, now `pg_cf_choice_lengths()` (`custom-form-choice-mail.md`).
- Storefront API checkout: a tax number longer than its column lost its end (`api-text-field-limits.md`).

## How was it measured?
- On a sandbox: the form or the importer is used as its user would, the row is read back and compared with what was typed. The list came from `information_schema.columns` against every INSERT and UPDATE of the table.
- Widths of a `varchar` are characters (`mb_strlen()`), of a `TEXT` bytes (65,535).

## What reads clean?
- Contact, user, shipment, key code and short link imports; marketplace order rows, ids and states; payment transaction ids; WhatsApp and Workspace events; live chat, comments, mail queue; page and record revisions; stock counts, product prices, ERP money, donation amounts, offers, shipping methods, returns.
- Cut on purpose and harmless: names a sign-in provider sends, `pg_contact_quick_save()`.

## What is left?
- The columns too narrow for honest use (#23482) were widened: `release/columns-open-issues-step.md`.
- The designer cuts a choice's label and value to their columns (`pg_cf_option_list()`, 1,000) without a word; read, not tried on a screen.
- Read, not tried: `product_groups.variant_price_rules` and `marketplace_order_map.lines_json` (`TEXT`) with hundreds of options or lines; `smallint` sort orders; most `ENUM` and date writers.
- Billing custom fields and gift card recipients pass their column only when the box's `maxlength` is taken off.
