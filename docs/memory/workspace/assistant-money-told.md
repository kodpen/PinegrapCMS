---
name: assistant-money-told
description: How an amount reaches Pinegrap AI and the model assistants: text as the site shows it with its currency, the hundredths beside it under _minor where a change takes it, and what the Site API keeps
---

## How does a reading tool give an amount?
- As text in the currency it is kept in: `"total": "€64.90"`, `"¥5,000"`. One function writes it, `ws_ai_money_text()` in `includes/workspace/ai_money.php`, over `ws_order_money_out()`.
- Where a change can take the amount, the hundredths stand beside it: `"price": "$64.90", "price_minor": 6490`. The change tools name `_minor` as what they take; a decimal ("64.90", "64.00") is refused by `ws_change_value()` (`workspace-change-money-decimal.md`).
- Before #21649, `read_site`, `read_module` and `read_report` handed over bare hundredths and `read_record` text, so one order was told as 6,490.00 and then as 64.90. A card told in a later turn read "0: 6490"; now it is "price: $64.90".

## Which currency is it in?
- That of the nearest part that names one (`currency`), else the base. A return and a booking's deposit name only their order: its currency is read.
- In the base although a foreign code stands beside: `*_base`, `base_*`, an account's `balance`, `credit_limit` and `credit_owed` (`balance_fc` is the account's own), every figure of the cash flow's tills. A product's price by market is in the market's currency.
- A line's price finer than a hundredth is told from `unit_price_exact` where the read gives it, without a `_minor`: the rounded one would change the price when written back.

## How are a balance's side, a limit of nothing and a shared sign told? (#22697)
- An account's `balance` / `balance_fc` carry `balance_side` / `balance_fc_side` in the words of the account's screen ("owes you", "you owe"): a sign alone does not say who owes. A `credit_limit` of 0 is "No limit", on a card and its chip too (`ws_ai_money_side()`, `ws_ai_money_limit()`, `ws_erp_balance_out()`).
- A currency whose sign is also the base's is told with its code: "$100.00 CAD" in a USD store (`ws_ai_money_code()`).

## How is a card's amount told in a later turn? (#22697)
- `ws_ai_money_card()` by the kind of card: an order's payment, credit and refund in the order's currency, the objects of an offer, price rules and shipping rates one by one; `ws_ai_money_card_value()` writes a choice and a yes/no by the card's word, and a deletion's old values.

## How is a new amount added to a read?
- Its name goes into `ws_ai_money_names()`; a word that is a count elsewhere (`total`, `open`, `position`) names the kinds where it is money. If a change takes it, also `ws_ai_money_written()`.
- `tests/workspace_ai_money_test.php` walks every route the three tools run, on a row made from the route's declared answer, and fails on a bare number under a name of money and on a name `api_money()` writes that the list lacks.
- The amounts are written before the answer is measured, so the lists still fit the room (`assistant-tool-answer-size.md`): about a tenth longer.

- What `read_record` tells of an order, and how an answer names what it leaves out: `assistant-record-figures-not-read.md`.

## What stays in hundredths?
- The Site API and its MCP twin, also `GET` of one record for Claude: their contract (`api/api-money-sentence.md`). A Data table's money cell keeps its own form, `{minor_units, amount, currency}`, by the column's decimals.

## Do the report's sales agree with the Order Report? (tried 2026-12-26, sandbox)
- Yes, to the cent: `read_report` sales of a month and "Sales over time" gave the same orders, subtotal, discount, tax, shipping and total, with one order in EUR and one in JPY added at their own rates. Both leave cancelled orders out and refunds in.

Related: docs/memory/workspace/workspace-ai-read-site.md, docs/memory/commerce/order-charged-currency.md, docs/memory/erp/erp-fine-unit-price-lines.md
