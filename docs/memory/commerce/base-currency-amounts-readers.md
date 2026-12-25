---
name: base-currency-amounts-readers
description: Readers that look at the base currency's code or symbol when they draw, add, export or refund a past record: order functions, panel, ERP, payment drivers, API, exports
module: order_currency, store_currencies
---

## Which functions decide an order's currency?
In `includes/fn/order_currency.php`; most readers go through them [R]:
- `pg_order_amount_currency()`: an empty `charged_currency` is the base's code. Read by the payment drivers (Stripe, PayPal, PayTR, iyzico), `payments/callback.php`, the API's order, subscriptions, ad conversions.
- `pg_order_money()`, `pg_order_money_symbol()`: the base's symbol for the same orders.
- `pg_order_base_sql()`, `pg_order_base_amount()`: an order as it is when its code is empty or equals the base, else times `charged_rate`.
- `pg_order_card_rate()`: 1.0 for the same orders, else `charged_rate`.
- `pg_order_charged_pair()`: writes `''` for the base's code. An order charged in EUR while the base was TRY keeps `EUR`; once EUR is the base it is read as a base order and its rate is not used.

## Who prints the base's symbol without asking the record?
- `prepare_amount()` and `BASE_CURRENCY_SYMBOL` on: Gift Cards and Edit Gift Card, Commissions, Customers Report, customer rhythm, Visitor Report, Referrals Report, Order Report, OSS report, My Account's credit and affiliate parts (`includes/templates/my_account*.php`), Marketplace Products, the dashboard cards, Workspace `ws_money_out()`.
- Exports: the orders export's `currency_code`, the customer rhythm CSV, personal data export (`includes/fn/privacy_export.php`, every order but a marketplace's).

## Which ERP readers compare a document's code with the base?
All through `erp_base_currency()` (`includes/erp/fx.php`):
- `erp_accountant_base()`: a line as it is on a document in the base's code at rate 1 (`erp_document_in_base()`), else times the document's rate. Profit, VAT report, Accountant package.
- `erp_till_in_base()`: whether a till is added into totals (Cash and Bank, Cash Flow, Aging).
- `erp_fx_post_difference()`: an exchange difference only for a document not in the base, or in its code at a rate that is not 1.
- `erp_stock_post_invoice()`, a purchase's cost: `erp_to_base()` by the same question.
- `erp_order_invoice_currency()`: an order without a code is invoiced in the base of today. Xero and QuickBooks sync ask it too.
- `erp_credit_draft_adding()`, `erp_edoc_invoice_redate_allowed()`, the account's second balance (`edit_erp_account.php`, reconciliation letter), "Total in …" on an invoice and its PDF (`includes/erp/document.php`).
- `erp_currency_marks()`: the base's symbol for the base's code, `currencies.symbol` for another, the bare code when the currency was deleted.

## Which readers are not moved by the base?
- `subscriptions.currency`, `product_price_history.currency` (`pg_price_history_row_other_currency()` skips a row in another code), `marketplace_price_log.currency`, `ad_conversion_events.detail`.
- `pg_currency_rate()` asks for rows of the base of today; after a move also for the old base's (`base-currency-move-settings-job.md`).

## Which API answers name no currency beside an amount?
- Gift cards, customer credit, returns, commissions, products, shipping methods, `GET /reports/sales`. The one place a client reads the base is `GET` of the site's meta (`includes/api/resources/meta.php`).

Related: docs/memory/commerce/order-currency-screens.md, docs/memory/ui/panel-money-base-currency.md, docs/memory/commerce/base-currency-amounts.md
