---
name: erp-stock-measure-notice
description: A document line in square metres, kilograms or another measure moves a stock counted in pieces one for one; what the document says of it and of a purchase's cost, and where (#20743)
---

## What does a line in a measure do to the stock?
- It moves it one for one, as a line in pieces does: 240 square metres take 240 from a stock that may count boxes. A product carries no stock unit of its own.
- Architect (2026-12-25): the stock moves as before and the document says it once; no question stops the issue and there is no setting. A stock unit on the product is a later plan (#20743, choice 3).

## What is said?
- One notice, a sentence a product: "Oak plank: 240 square metre on the document, −240 in the stock, which now holds 60.", then that a measure counts one for one and the way to Stock counts (`includes/erp/stock_measure.php`).
- The figure of the stock is what the move really changed (`erp_stock_moves.stock_changed`): 70 m² of a stock of 60 says −60, beside the shortage warning. A move that changed nothing is not named.
- Lines of one product in one unit are added up; a bundle names its part with the bundle in brackets and the bundle's figure. The screen names ten products and counts the rest.
- A line with a part of a unit moved nothing and keeps its own warning (`erp_stock_fraction_warnings()`); the notice names it for its cost alone.

## What does a purchase say of the cost?
- A purchase in a measure makes its price the cost of one in stock: 2.625 m³ at 380.00 of a board counted in pieces costs each board 380.00, and the stock value, the margins and a count's difference follow it.
- So a purchase also names each tracked product's average cost with the unit it came from (`erp_stock_measure_cost_texts()`), whole quantity or part of a unit, on the same screens and in the API's `warnings`.
- The way out it names: cancel the invoice, which takes the cost back, and enter the line in the counted unit at the price of one. Neither a stock count nor Opening costs corrects a cost a purchase gave.

## Which units?
- `erp_waybill_measure_units()`, the one list. Hours, days and months are in it on purpose: "3 day" of a tracked machine takes three machines. A service tracks no stock, so it is never named.
- Left out: pieces, boxes, packages, sets, a line without a unit, a code outside the list (the kilowatt hour too).

## Where is it said?
- Screens: issuing from the form or from a draft, a return, a cancel (`erp_stock_measure_notice()`), on the page of the document. Drafts made from a quote, a purchase order or a delivery note go through the draft screen.
- API and MCP: `warnings` of issue, cancel and return, plain sentences for all products (`erp_stock_measure_api_warn()`). The dry run says nothing: nothing moved. The shortage and the part of a unit are still said on screens alone.
- A repeating invoice issued by its run: on the repeat (`last_error`), after what it already says, as many products as fit 255 characters (`erp-recurring-invoice-run.md`).
- An order's invoice moves no count, so it says nothing; the invoice list issues none.

Tests: `tests/erp_stock_measure_test.php`, `tests/erp_invoice_repeats_run_test.php`.

Related: docs/memory/erp/erp-stock-moves-and-cost.md, docs/memory/erp/erp-stock-shortage-message.md, docs/memory/erp/erp-line-unit-shown.md, docs/memory/commerce/sale-by-weight-hunt.md
