---
name: base-currency-amounts-settings
description: Base currency count, settings with an amount: minimum order, referral, points, ERP limits, cost rates, form fees, group rules, flows, goals, recurrences; the unit of each
module: store_currencies, minimum_order, referral
---

## Which settings hold an amount?
Minor units, no currency beside them, relabelled by a move, unless said. Marks: `base-currency-amounts.md`.

| # | Setting | Written by → read by | Note |
|---|---|---|---|
| 1 | `config_text` `contact_group_minimum_order` JSON | contact group form → checkout, cart | 0 = none [R] |
| 2 | `config_text` `referral_reward` | Referral programme → new store credit | later rewards are worth the new unit [R] |
| 3 | `config_text` `referral_smallest` | the same → which orders count | [R] |
| 4 | `config_text` `credit_points_smallest` | Rewards → points to credit | [R] |
| 5 | `config_text` `credit_points_per_unit` | Rewards → points to credit | points per one unit of base, a decimal: a rate the other way round [R] |
| 6 | `config.erp_auto_invoice_min_total` | Accounting settings → automatic invoice | typed whole, kept minor [R] |
| 7 | `config.erp_notify_collection_min` | Accounting settings → payment notice | typed whole, kept minor [R] |
| 8 | `config.erp_efatura_web_threshold` | e-Fatura card → System Status | a lira figure of Turkish law; 0 = off [R] |
| 9 | `config.erp_efatura_general_threshold` | the same | as 8 [R] |
| 10 | `erp_accounts.credit_limit` | account form → invoices, On Account | 0 = none; "Credit limit (USD)" reads "(EUR)" [T] |
| 11 | `erp_cost_rates.fixed` | Profitability → order profit, marketplace floor | its percent is not money [R] |
| 12 | `config.merchant_shipping_rate` | SEO settings → product markup | -1 = none [R] |
| 13 | `custom_form_pages.payment` JSON amount_min, amount_max | form's payment card → fee check | 0 = no bound [R] |
| 14 | `contact_groups.rules` JSON, condition "Total spent" | group form → members, audiences | the sum it is compared with is relabelled too [R] |
| 15 | `ws_scheduled_actions.rules` JSON, "Sales today", "Amount overdue on sales invoices" | scheduled action → run | [R] |
| 16 | `ws_flows.draft`, `ws_flow_versions.graph` JSON, amounts in conditions; `ws_flow_variables.num_value` | flow editor → runs | nothing says which number is money [R] |
| 17 | `dashboard_layout.layout` JSON, My goals target of Revenue and average order | dashboard → goal ring | whole units [R] |
| 18 | `erp_expense_recurrences.amount` | expense → next expenses | own `currency`: stays the old base, now foreign; waits for a recorded rate [R] |
| 19 | `erp_invoice_recurrences` grand_total, form_data JSON | invoice → next invoices | own currency, as 18; a draft is made without a rate [R] |
| 20 | `erp_quote_templates.form_data` JSON | quote template → new quote | own currency or none; with none its prices fill as the new base [R] |
| 21 | `ws_wtables` money columns (`ws_wtable_rows.cells`) | tables → tables, flows | own currency in the column's options, or none: printed without a code, so nothing changes [R] |
| 22 | `config.erp_remainder_limit` | Accounting settings → invoice | 0 = none [R] |

## Which settings only name a currency?
- `config.erp_fx_currencies`: a list of codes; the base is taken out when it is read, so the old base is offered only when it is in the list. `markets.currency_code`: a market in the new base stays a market [R].
- `config.iyzipay_protected_currency_code`: charged at the rebased rate, so it stays right [R].

## Which look like an amount and are not?
- Percents: `ecommerce_surcharge_percentage`, `credit_refund_bonus`, commission rates, `erp_late_fee_rate`, `products.commission_rate_limit`, `erp_profit_target_margin`, the sales watch's price drop. Points: `products.reward_points`, `config.ecommerce_reward_program_points`.
- `product_feeds` JSON names a market, no amount. Payment and carrier drivers keep no amount in their settings.

Related: docs/memory/commerce/minimum-order.md, docs/memory/commerce/base-currency-amounts.md
