---
name: workspace-flows-amount-currency
description: The shop's currency beside an amount in the Flows quick setup and on the canvas (condition, find, change), and what read_flow with ready tells an assistant about a setup's amount (#22402)
---

## Which fields show a currency?
- Every field that holds an amount in the shop's own currency: "Only when" of the quick setup, a condition on a value of a record read, on a count kept in money or on a record's field, a condition of the box that finds records, a field of the box that changes a record.
- It is found from the field's own type, never from a list of names: `ws_flow_record_get_outputs()`, `ws_step_records_find_form()`, the counts and `ws_flow_shop_money()` mark it `money`; the code stands once, as `currency` of the quick setup's catalogue and of the canvas's `steps`. A count, days or stock carries no mark.
- None where the shop's code would be wrong: an ERP document, a return and a refund are in the currency of their own record (`ws_change_currency_read_money()`, `ws_change_currency_own()`), a workflow table's money column in the column's. The `amount` a payment or subscription event gives is typed in minor units and is no money type: none there either.
- Before #22402 the canvas showed none at all, and the quick setup lost the type: money became `number` on its way.

## How is it drawn?
- `currencyBeside(input, code)` of `workspace_flow.js` (`window.PGWsFlow.currencyBeside`), used by the canvas (with `shopMoney()`) and by `whenRow()` of `workspace_flow_quick.js`: an `input-group` with the code in an `input-group-text`, tied to the field by `aria-describedby`. No code, no change.

## What is typed?
- "Only when" and a condition on a value of a record: whole units, `1250.50` (`ws_flow_record_get_money()` turns the record's minor units into units before the comparison). A record's field and a change's field are kept in minor units and shown as units. Neither was changed.

## What does an assistant read about it?
- `read_flow` with `ready` and a key gives `amount` for a setup that asks for one (`ws_flow_ready_amount_told()`): the currency, that whole units are typed, the site's rates, and that a sum named in another currency is converted before it is told, with both amounts and the rate said. Without a rate it asks the person. A setup without an amount has no such line.
- It stands in the answer, not in the tool's description: the text sent with every request has no room (`workspace_ai_step_size_test.php`).
- The line in `asks` names the currency too, so the Site API and MCP read it.

Related: docs/memory/workspace/workspace-flows-quick-setup.md, docs/memory/workspace/workspace-flows-ready-list.md, docs/memory/workspace/assistant-draft-currency.md
