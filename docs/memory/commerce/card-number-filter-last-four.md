---
name: card-number-filter-last-four
description: Order Report's Card Number filter: a save keeps and compares the last four digits, older saved reports are cut once at the update, no size operator, how a saved value is shown
module: order_report_saved_filters
---

## What does a Card Number filter keep and compare?
- A save keeps the last four digits and no more, for everybody: `pg_order_report_filter_value_kept()` in `includes/fn/order_report_saved_filters.php`, loaded by the screen alone. A digit of any script counts; a value of four digits or fewer stays as typed. A new place that writes a filter's value passes it through that function.
- "Contains", "does not contain", "is equal to" and "is not equal to" compare the last four digits of both sides, also for whoever may see card data (`pg_order_report_card_number_operands()`). An encrypted number has none that SQL can read.
- The size operators are not offered for this field (`no_sizes` in `$field_options`, `update_filter_rules()` in `backend.src.js`). A report that has one runs as it did; its save is refused until another operator is chosen, since four digits would give other figures.
- `help` of a field option is a line under the row's value box.

## How is a saved Card Number value shown?
- As the person may see it (`pg_order_report_filter_value_shown()`); four digits or fewer as saved. A row whose shown value is not the saved one itself carries the hidden field `filter_<n>_kept` with the saved filter's id, also through a save that came back with an error.

## What happened to the reports saved before that?
- Step `upgrade_2026_11_0_report_card_numbers()` cuts every `card_number` value of `order_report_filters` with more than four digits by the save's own rule, `pg_order_report_card_number_last_four()`, whatever the operator. It cannot be undone; that is the owner's choice.
- A report with an older size operator is cut too. It then compares the order's card number, read as a number, with those four digits: a full number is always greater and a masked one (`************1111`) reads as 0, so it may list other orders than before. Its save still asks for another operator.
- The step says how many reports it cut and never a digit: a failed write reports MySQL's error number alone, since the runner would print the statement and the server's message.

## Which roads give a saved report's filters back?
- The report's own form alone. No Site API or MCP endpoint names saved Order Reports (`GET /reports/sales` works out its own), the screens have no export and no copy of a report, and the print is the page. A database backup holds the table as every other.

Tests: `tests/order_report_saved_filters_test.php`, `tests/order_report_card_numbers_step_test.php`, `tests/order_card_number_filter_test.php`.
Related: docs/memory/commerce/order-report-filters.md, docs/memory/commerce/card-last-four-with-gateway.md
