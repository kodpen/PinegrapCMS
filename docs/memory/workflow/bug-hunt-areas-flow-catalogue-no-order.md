---
name: bug-hunt-areas-flow-catalogue-no-order
description: Bug hunt of the flow box catalogue and the "has not ordered for N days" start (flow_catalogue.php, flow_no_order.php), 2026-12-08: three catalogue faults fixed, the scan read clean, what was left
---

## What was looked at?
- `flow_catalogue.php` whole: the settings read from the normalizers, overrides, fixed words, shapes and hints, `ws_flow_draft_checks()`, `ws_flow_validate()`, `ws_flow_choice_kinds()` against `paletteItems()`, `ws_flow_choices()`.
- `flow_no_order.php` whole: rule, refusal, start key, threshold window against the SQL range, last order, pick, budget against `ws_flow_start_refusal()` and the member cap, the page loop, the run insert; the trigger values in `steps.php`.
- Every text setting of every kind was sent an unknown word, every list a list of ids, to find settings the catalogue typed differently from what the normalizer keeps.

## What was fixed?
- `retry_after` on every step box and `change.closes_in` were listed as text; they are numbers left empty for none (`blank`). `ws_flow_setting_overrides()` now takes `*.key` for a setting every box keeps alike. Pinegrap AI's catalogue text reads `retry_after (integer: …)` too.
- A Constants box's `rows` was listed as a list of integers: a client sending ids lost every row. Now a list of objects, with a shape hint (`{"key","type","value"}`).
- `approval.answer` (none, text, number), `assist.on_close` (dismiss, apply) and `assist.partial` (go, none) were listed with no words; an unknown word became the default unseen. Listed now; a test sends every text setting an unknown word and asks for listed words where the normalizer swaps it.

## What read clean?
- The no-order scan: the window test and the SQL range agree at both ends, the budget matches the run-start checks, keys outlive the window (swept 30 days after a run ends), the trigger values are read only while the owner holds both rights and may open the contact.
- Validate: only the owner gets the publish check; the palette kinds match the canvas.

## What was left, and why?
- A busy shop: the scan's pages count every customer with an order in the window, also those who ordered again later, so past 5,000 such customers a lapsed one is started later than day N (the oldest leave the window first, so none is lost). A tighter query is a performance change, not a fault fix.
- The canvas days field (`noOrderFields()`, `workspace_flow.js`) saves 1 when it is left empty; outside this hunt's files.
