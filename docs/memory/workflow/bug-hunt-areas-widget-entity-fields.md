---
name: bug-hunt-areas-widget-entity-fields
description: Bug hunt of the record values a system widget shows beyond its tokens (includes/fn/widgets_entity_fields.php), 2026-12-06, PR #13887: three faults fixed, what read clean, what was left
module: widgets_entity_fields
---

## What was the area?
- Given by a coordinator on 2026-12-06: `includes/fn/widgets_entity_fields.php` (the W8 allow-list per entity, how each kind is read, formatted and escaped, what must never be reachable) and `tests/widget_entity_fields_test.php`. Start files `designer/widget-entity-fields.md`, `designer/page-record-values.md`.

## What did it fix?
- Order currency: the money kind printed `__order_refunded_amount`, `__order_gift_card_discount` and a line's `__item_vat` of an order kept in another currency (`orders.charged_currency`) as base amounts converted to the visitor's currency, while the order view's totals use `pg_order_money()`.
- The fix: now `pg_sw_entity_order_read()` reads `charged_currency`, `pg_sw_entity_select('order_line')` adds `order_id`, `pg_sw_entity_order_line_event()` gives the line its order's currency (one query per order), and `pg_sw_entity_money_in_order()` decides.
- Privacy: a text box bound to the contact's e-mail (`form_fields.contact_field = 'email_address'`) became a public `__record__field_<name>` on the form item view's page; e-mail fields stay off, so `pg_sw_entity_field_values()` now skips it too.
- A custom field answered `0` printed without `__order_custom_field_<n>_label` (gate `when` reads `'0'` as empty); the new `filled` option asks only for a non-blank answer, like `pg_ov_layout_flags()`.

## What read clean?
- The allow-lists against the owner's Never list (password, keys, card data, IP, referrer, UTM, notes, roles, accounting and marketplace ids): none listed. The callers of the account, order and address values pass the viewer's own id or an order whose ownership the order view checked.
- One escape: every caller applies `h()` (or `pg_sw_escape_token_values()`) once to the plain values; `pg_money_text()` decodes an entity symbol first. Post values decode entities before the later escape; `pg_sw_entity_post_image()` refuses `javascript:` and relative pictures.
- Kinds: zero and NULL rules, `number` keeping `0`, `day` with `0000-00-00`, the words of period, recurrence, refund and place. The selected columns exist in the default schema; only `tax_rate` and `tax_total` need `pg_schema_has()`.

## What was looked at and left?
- A text box bound to the contact's phone or address still becomes a record field: no decision calls them private (only e-mail). The designer's field list (`_sdPageRecordFieldOptions()`) still offers an e-mail-bound text box, which now prints empty; the server is the gate.
- `pg_sw_entity_post_values()` takes an office-use field with an RSS role as the title or summary, as the record's page title and meta description already do.
- `__item_event_date` uses `get_calendar_event()`'s English day and month names, as the classic receipt does.
