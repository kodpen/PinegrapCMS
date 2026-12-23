---
name: base-currency-move-settings
description: Which amounts in settings a base currency move converts (BC5b; owner poll 369, architect 2026-12-23): bounds, limits, goals, points; the rate history, stored sums, what it cannot find
module: store_currencies
---

## Which amounts in settings are converted?
Rows as in the count, `base-currency-amounts-settings.md`; the rule is the owner's (`workflow/decisions-made-product-293.md`), the list the architect's.
- A customer group's minimum order amount; the referral reward and its lower bound; the lower bound for points.
- The lower bounds of automatic invoices and of collection notices; the e-Fatura thresholds; an account's credit limit.
- The fixed part of a cost rate; the shipping fee in product markup; the lower and upper bound of a form's fee.
- "Total spent" in a group rule; conditions with an amount in scheduled actions; the dashboard's goals.

## What is converted the other way?
- Points per unit of money: divided by the rate.

## How are they rounded?
- What is typed in whole units (thresholds, goals, lower bounds) is rounded to a whole unit. 0 and -1 mean "none" and stay. An amount that is not zero never becomes zero.

## What is not touched?
- A repeating expense and invoices that have their own currency; the money columns of Data tables.
- A quote template with no currency gets the old base's code written; its prices are not converted.

## What can the move not find?
- Numbers in flow conditions, amounts in the texts of pages and e-mails. It leaves them.
- When it ends it writes to the Site Log and one notice the counts group by group and what to look at by hand: price endings, flows, texts, marketplace prices. The question's screen shows the same list before the answer (`base-currency-move-door.md`).

## What else is in this step?
- The rate history: when `currency_rates` has no row for the new base on a day, the cross rate is read from that day's rows under the old base. No row is written.
- Sums kept with no code in the visitor and customer summaries (`customer_values` and the like): converted, or computed again where a pass builds them.

Related: docs/memory/commerce/base-currency-move-rules.md, docs/memory/commerce/base-currency-move-catalogue.md, docs/memory/plans/base-currency-move.md
