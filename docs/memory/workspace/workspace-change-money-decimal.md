---
name: workspace-change-money-decimal
description: A proposed or applied change refuses a money value with a point or a comma ("31.00", 31.0, "31,00") and says that 31.00 is sent as 3100: which doors, who sends amounts, what is not caught
module: order_currency
---

## How is an amount sent in a change?
- As a whole number of hundredths, in every currency (`api/api-money-sentence.md`): 3100 or "3100". A value with a point or a comma is refused by `ws_change_value()`, and `ws_change_value_refusal()` names the form: "31.00 is sent as 3100".
- `ws_change_money_decimal()` is the one test. A JSON number with a decimal point (31.0) counts too: PHP reads it as a float, and the Site API's own money parameters refuse one as well (`api_money_is_whole()`).
- The example is written with the decimals of the shop's currency (31, 31.00, 31.000); the hundredths beside it are 3100 in all three.

## What was wrong before?
- "31.00" passed as 31 hundredths, because its value is whole; "32.50" was refused. A flow's assistant box asked for 31,00 dollars sent "31.00" after "31,00" was refused without a word on the form, and at "apply" the product stood at $0.31 (#22350).
- A job reads the form before it sends one too: `value` of its `propose_change` (`ws_assist_tools()`) says it where one of the job's kinds holds an amount. A talk reads it beside each field (`ws_ai_changes_guide()`).

## Which doors does it hold for?
- Every one that reads a value through `ws_change_value()`: an assistant's and an application's proposal, a job, a chain, the Change a record box, a scheduled action, a bulk change (set, values, rows).
- A price by market (`ws_pr_prices_value()`); "0.00" there still takes the price off.
- A bulk change's "add" on a money field, which has a reader of its own (`ws_bulk_input()`); its percentage may have decimals.
- An amount named in another currency: `ws_change_currency_walk()` leaves such a value unconverted, else "100.00" lira reached the check as a whole number.

## Who is not touched?
- The panel's boxes, the canvas, `/price` and a file's price column: they turn what a person types into hundredths before the check.
- A flow or a client that sent "3100.00" for 3100 is refused now, in words: the box fails as it runs, the API answers 422. It was never the documented form, and nothing tells it from 3100 dollars.

## What is not caught?
- An amount inside an offer's conditions, a table or board cell or an ERP line sent as a JSON number 31.0: their readers, shared with the Site API, refuse the text "31.00" but take a whole float.
- A plain "31" for 31 dollars: it is 31 hundredths by its form. Only holding the amount against the person's sentence finds it (#22318, `change_currency.php`).

Tests: `tests/workspace_change_money_decimal_test.php`. Related: docs/memory/workspace/assistant-money-told.md, docs/memory/workspace/assistant-card-currency.md
