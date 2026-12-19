---
name: assistant-bind-list-checks
description: What bind_list (#15724) lets a filter and an order name, the detail page it hands a record link, and why a proposal binds a list once
module: designer_ai_bind
---

## Which fields may a filter name?
- A filter never names `form_item_view` or `submitted_form_id` (`pg_design_ai_bind_unfilterable()`): nothing stored is compared, and the list would show no record (`pg_sw_filter_sql_closed()`).

## Which fields may an order name?
- The order is a field of the collection, `submitted_date_and_time` or `submitted_form_id`; a counter (`number_of_views`, `number_of_comments`, `newest_activity_date_and_time`) only when a detail page shows the records (`pg_design_ai_bind_orderable()`). Another own field gave no order: the list kept the date's while the card named the field.

## Which page does a record link open?
- A record link (`form_item_view`) or a counter order hands the widget `detail_page_id`: the first of the collection's detail pages (`pg_design_ai_bind_detail_pages()`: a page with a form item view widget of it, then a classic one). Without it the link printed `#`.

## Can one proposal bind a list twice?
- A proposal binds a list once: a second bind_list of it, of a list inside it or of one holding it is refused (`pg_design_ai_bind_overlap()` in `pg_design_ai_apply_ops()`); the second widget row was made and then found its list gone.

Related: docs/memory/designer/assistant-bind-list.md, docs/memory/designer/assistant-bind-list-apply.md, docs/memory/designer/assistant-bind-list-hunt.md
