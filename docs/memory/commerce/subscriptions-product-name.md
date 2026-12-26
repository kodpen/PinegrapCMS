---
name: subscriptions-product-name
description: Which product name a subscription shows (panel, My Account, e-mails): pg_subscription_product_name_sql(), the short description before the code; the panel keeps the code under it (#19219)
module: subscriptions_operator
---

## Which name is shown?
- `pg_subscription_product_name_sql()` (`includes/fn/subscriptions_operator.php`): the title the first order's line keeps (`order-line-product-title.md`), else `products.short_description`, else `order_items.product_name` (the code, also of a deleted product), else `products.name`, else `''`. The orders list and the receipt read it the same way.
- The Subscriptions screen (list and row page), My Account and the subscription e-mails (`^^subscription_product^^`, `pg_subscription_mail_send()`) use it. A new place that shows a subscription's product uses it too, never a COALESCE of its own.
- Symptom before (#19219): "D10" where the order screen said "Recurring Donation".

## Why does the panel show the code as well?
- `pg_subscription_operator_product_html()` prints the code small under the name when it differs. The toolbar's search box matches what a row prints (`ui/list-table-search-text.md`), so both the name and the code find the row, and two variants with one description stay apart.
- The filter form's own field ("Customer name or e-mail") searches the customer only.

## On a site in another language?
- My Account prints the name alone in its element, so the page's language pass finds the short description's translation. A code has none and stays.

## Which places still say the code?
- The API's `product_name` (`api_customer_subscriptions_select_sql()`) and the webhook's keep the code: integrations read it.

Tests: `tests/subscriptions_operator_test.php` (the rule on in-memory SQLite rows), `tests/subscriptions_account_test.php`, `tests/subscriptions_renewal_test.php`.

Related: commerce/subscriptions-operator-screen.md, commerce/subscriptions-account.md, commerce/subscriptions-mails.md
