---
name: widget-entity-fields-hunt
description: The bug hunt of the entity values a system widget may show (W8, 2026-12-18): the member's business country in English, tax exemption differing from the classic receipt, what read clean, what is left
---

## Which area did the hunt read?
- `includes/fn/widgets_entity_fields.php` and its callers for product, event, quiz, order, order line, account and addresses: the catalog card, detail and group card, the favourites, the event view and calendar loop, the order view with its receipt e-mail and `order.items` / recipient rows, my account, the profile, the login region, the address book and the account e-mails.

## Why did `__member_business_country` read in English?
- `pg_sw_entity_account_read()` read the countries row's name on its own, so a Turkish page showed "Germany" where the classic my account page shows "Almanya".
- Now it names the country with `pg_geo_country_label_site()`, as `get_my_account.php` does: the page's language, an administrator's edited name kept, a stored name kept.

## Why did `__order_is_tax_exempt` differ from the classic receipt?
- It read `orders.tax_exempt` only while tax and the tax-exempt box were switched on. A reverse charge (a VAT id VIES confirmed) sets the same column, so it read no on a shop without the box, and yes on an order whose every line was taxed at home; the classic receipt (`get_order_preview.php`, `pg_vat_customer_billing()`) reads the opposite in both.
- Now `pg_sw_entity_order_tax_exempt()` reads it through `pg_vat_customer_billing()` with `pg_vat_order_columns()`. The order view's converted-layout flag `is_tax_exempt` reads the same row and follows.
- Test: `tests/widget_entity_fields_hunt_test.php`.

## What read clean?
- Who sees what: the order values only after the order view's gate (owner, the session that placed it, its receipt e-mail); account values only for the signed-in member or the e-mail's addressee, none in the unknown-address answer or the Preview; reward points and the affiliate code behind their programs; quiz scores only in the record's own view.
- Escaping: every caller escapes the entity map once (`array_map('h', …)` or `pg_sw_escape_token_values()`), never twice; the event date range is plain text; money symbols stored as entities are decoded by `pg_money_text()`.
- Missing records: a deleted product on an order line, a deleted event, a reservation product gone, a column a migration has not added yet, all read as `''`.
- Money: minor units through the visitor's currency, or the order's own for an order kept in another currency (lines take `charged_currency` too); nothing truncated.
- Dates: unix columns (`paid_at`, `cancelled_at`, `refunded_at`) and DATE columns each read by their kind through the widget's formatter; words (period, recurrence, refund, address type) translated.

## What is left?
- Salutations (`__member_salutation`, `__shipping_salutation`, `__recipient_salutation`) print the stored abbreviation ("Mr.") on a Turkish page, as the classic pages do ([[widget-entity-fields-account]]).
- The custom field labels of an order come from the session's billing page, else the site's first: a receipt re-sent from the panel can name another page's labels ([[widget-entity-fields-order]]).
- `__member_time_zone` is the pick list's English label, as on the classic my account page.
