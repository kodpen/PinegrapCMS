---
name: market-order-money-hunt
description: Bug hunt of an order charged in another currency than the shop's base (2027-01-01, #24033) through cancel, ERP refunds, shared invoice, receipts, store credit: what was fixed, read clean and left
module: order_currency
---

## What was the area?
- An order with `orders.charged_currency` (EUR, JPY, ISK on a USD shop) and a rate that moved since: cancel, a part paid back from a USD till, automatic receipts, one invoice for several orders, store credit.

## What was fixed? (#24033)
- The automatic payment back counted money from another till at the receipt's rate: ¥3,300 paid back in full with $22.00 took ¥157.14 more out of the yen till ([[erp-auto-receipt-taken-back]]).
- The question about money on another invoice did the same: 57.50 USD for the free 50.00 EUR asked to take 2.27 EUR off the other invoice ([[refund-money-used-elsewhere]]).
- A cancelled order owed 95.83 of the 100.00 EUR that came in as 115.00 USD ([[order-cancel-deposit-owed]]).
- After a part paid back in dollars the ERP card, the banner and store credit named parts of a yen or króna: ¥12,234.50 ([[erp-order-refund-currency]]).
- The Workspace card of steps on many orders named a €24.95 order as $27.45 ([[assistant-chain-many-orders]]).

## What is the rule behind four of them?
- Money in another currency than the order's counts at the rate of the day it moved: `erp_fx_money_sum()` with `erp_fx_day_rate()`, or `erp_fx_units_of_home()` for one amount. Never divide `amount_base` by a document's rate.

## What was clean when tried?
- View Order, the Orders list, the dashboard, the cancellation and store credit e-mails in EUR, JPY and ISK.
- One invoice for several orders: another currency is refused by name; a receipt marks each order paid; one of them cancelled, paid back in part in USD and the rest given as store credit.
- Store credit of a whole refund on the ERP account, before and after its invoice is cancelled.

## What was only read?
- A changed subscription (another currency than the store's changes its quantity alone, in whole units), counter sales (always in the base currency), the API's `currency` of an order, payments out to Xero and QuickBooks, the credit limit's paid orders.

## What was left?
- An order whose whole payment came in yen for an invoice in euros: a part return's share is not rounded to whole yen (`erp_order_flow_money_count()`).
- Store credit after a payment back from another till: in won the last few won a cent cannot name stay as a rest.
- Not tried: returns in parts, My Account, webhooks, a real payment service.

Related: [[order-charged-currency]], [[order-currency-screens]], [[erp-store-credit-other-currency]]
