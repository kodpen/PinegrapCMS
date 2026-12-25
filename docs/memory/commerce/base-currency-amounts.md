---
name: base-currency-amounts
description: Every amount kept in the base currency or read as it, the map (#18273): how the count was made and is complete, the rows per group, what is not known, where a conversion with round() loses
module: store_currencies, order_currency
---

## Which file lists what?
- Past records, 41 rows: the shop's `base-currency-amounts-past-shop.md` (24), the ERP's `base-currency-amounts-past-erp.md` (17).
- Balances, 8 rows: `base-currency-amounts-balances.md`.
- Catalogue and settings, 44 rows: `base-currency-amounts-catalogue.md` (22), `base-currency-amounts-settings.md` (22).
- What a sandbox printed before and after: `base-currency-amounts-tried.md`. Who looks at the base's code on a past record: `base-currency-amounts-readers.md`.

## How is a row read?
- Minor = integer hundredths. "Own code" = a currency is stored beside the amount. "Relabelled" = the figure stays and is read in the new base. [T] tried on a sandbox, [R] read in the code. The files hold facts only.

## What does a changed base write today?
- `currencies` only: `base` and the rebased `exchange_rate` (`currency-form-rules.md`). It also notes supplier feeds whose rate moved; the general job then writes new `products.price` for them [R].

## How was the list made complete?
- The installed schema of 2026.11.0 (481 tables, made by the installer and every migration) was read from `information_schema`: each numeric column whose name says money, then every other numeric column that is no id, time or counter, then all text, JSON and `config_text` columns.
- The `CREATE TABLE` names in the code were compared with the installed ones: only `local_sale_history*` (dropped in 2026.1.5) and `erp_parasut_log` (renamed `erp_edoc_log`) are extra.
- Second way in: the readers of `BASE_CURRENCY_CODE`, `erp_base_currency()`, `pg_normalize_amount()` and `pg_parse_amount()`, and the `pg_config_text_save()` keys.

## What is not known?
- Amounts typed as text (a page's "free over $50", an e-mail, a legal text, a Workspace message) cannot be found by column.
- Whether a payment service refuses a refund asked in the new base's code: no service was called.
- What Paraşüt, Xero, QuickBooks, Mailchimp and the marketplaces do with an old record sent after the move.
- Which orders of a shop were already charged in iyzico's protected currency: the order does not keep it (`includes/payments/iyzico.php`).
- A shop that moved its base earlier: nothing marks which orders are older than that move. The nearest traces are the Site Log line "Currency (…) was modified", `product_price_history.currency` and `currency_rates.base_code`.
- Not tried: a renewal charged by a service, the storefront's My Account, a live supplier feed, a marketplace send.

## Where does a conversion with round() lose something noticed?
- Endings: 63 of 64 sample prices ended in ,00 ,90 ,95 or ,99; at 0.8 only 16 did.
- Small unit rates multiplied later: shipping weight and item rates, `erp_product_costs.avg_cost`, `erp_cost_rates.fixed`. At 0.02, 0.24 becomes 0.00 and 0.99 becomes 0.02; a rate of 0 is free.
- A small balance, discount or threshold may become 0. For limits and minimums 0 often means "none": minimum order, credit limit, the e-Fatura thresholds, the fee's bounds.
- Sums: 504 order totals rounded one by one were 4 minor units away from the rounded sum. ERP balances are sums of rows: rounded apart, a balance and its rows differ.
- There and back at 0.8 and 1.25, 30 of the 504 orders missed their old total.
- A currency without minor units (JPY, KRW; `pg_currency_minor_step()`) needs whole units: 100 is one yen.
- `erp_efatura_*_threshold` and goals are typed in whole units; a converted one has decimals the box does not show.

Related: docs/memory/commerce/currency-form-rules.md, docs/memory/commerce/order-charged-currency.md
