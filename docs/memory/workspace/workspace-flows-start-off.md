---
name: workspace-flows-start-off
description: A flow start the site offers but never raises as it is set up ("A product runs low in stock" without a threshold or a minimum): the one sentence, the dimmed template, the canvas warning (#21112)
---

## What is it?
- `ws_flow_starts_off_here()` (`flow_start_gone.php`): start event => code. Now only `stock.low` => `stock_line`, while the shop has no threshold ("Low in stock at" or the constant) and no product a minimum that counts (`commerce/low-stock-one-answer.md`).
- `ws_flow_start_off_text($code)`: the one sentence naming what to set; the ERP's Minimum stock is named only while the ERP is on.
- Another start that needs a setting: one line in `ws_flow_starts_off()` and its sentence.

## Who says it?
- Gallery and `GET /workspace/flow-templates`: the template is not usable, code `stock_line` (`ws_flow_template_usable()` by the fill's `starts_off`; `ws_flow_template_unusable_reason()` gives the sentence).
- Canvas: a warning on the start box (`ws_flow_warnings()`, code `start_off`). Not a problem: the flow may be published and starts once the setting is there.

## When is the start raised?
- Once on each fall to the line, from the stock write itself, never by looking through the products; `api/api-webhook-stock-events.md` lists the writers that stay quiet.
- An ERP document that lowers stock raises it too; until #21112 it announced only `inventory.changed`.

## What does the look cost?
- One row of `erp_stock_minimums` at most, only while no threshold is set: 0.06 ms with 50,000 products and 50,000 minimums (MariaDB, 2026-12-25).

Tests: `tests/workspace_flow_templates_usable_test.php`.
