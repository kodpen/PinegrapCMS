---
name: workspace-flows-template-last-day
description: The forms, orders and chain flow templates (R1b, #2787): counts since the last run once a day, the orders webhook, chain a manual start a "Start a flow" box starts
---

## How did forms, orders and chain come over? (#2787, #2753 answer 2a)
- Forms and orders run once a day and count since their last run (`workspace-flows-count-window.md`); their texts say so.
- forms: daily 09:00 (tomorrow), `forms_new` > 0, tell; its help says "visitors and customers sent"; its title is new ("every day"; the test lists it in `ws_flow_templates_test_reworded()`). Needs `forms_new`.
- orders: daily 18:00 (today) so "Sales today" is the day's, `orders_new` > 0, a webhook box (url '' asked by the url setting, format text). Needs `orders_new` and `sales_today`.
- chain: a manual start telling `{{source}} finished: {{source_result}}`; a "Start a flow" box of another flow starts it and fills both (`ws_flow_chain_context()`). Offered to everyone.

Related: workspace-flows-template-format.md
