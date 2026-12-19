---
name: assistant-bind-list
description: "Bind this list to …" in the Studio's Assistant (#15724): the bind_list operation, find_collections, the card's lines, the start row, how the Studio turns the list into a form list widget at Apply
module: designer_ai_bind
---

## What does bind_list do?
- `{"op":"bind_list","node":"ID","collection":…,"fields":{"ID":"title"},"item","filters","order","max_results"}` binds a list drawn on the page (a `.row` of cards, a column of items) to a collection's records (`pg_design_ai_bind_list_op()`, pure; the collections are read by `pg_design_ai_bind_catalog()`, from `pg_coll_pages_collections()` and `pg_sw_standard_fields()`).
- `node` holds the items; its first child, or `item`, is repeated for each record; the other items give way to the records. `collection` is its page id or name (any case).
- `fields`: an element of the item => a field by name or label (the exact name first, then the name in any case, then a label), or a record's own field (its name in any case) (`submitted_date_and_time`, `form_item_view`, `address_name`, any of `pg_sw_standard_fields()`). A heading, text, span or paragraph takes it as `text`, a picture as `src` (or `alt`), a link as `text` or `{"field":"form_item_view","as":"href"}`; a container or a table tag is refused (`data-binding-to-content.md`).
- `filters` (at most 10, fixed values, the form list's eight operators), `order` (`{field, direction}`, default desc) and `max_results` (1 to 100000) are written as the widget's `filters`, `order_by_field`, `order_by_direction`, `max_results`.
- Which fields a filter and an order may name, the detail page a record link gets, and one binding a list: `assistant-bind-list-checks.md`.
- Refused: a list inside a widget, shared component, loop area or region; a node with no children; an unknown collection, field or operator; a proposal for a shared component. Not built: a filter by a dynamic value (today, the viewer, a URL parameter); a sentence changing a list widget's placement.

## What does the card say?
- `pg_design_ai_bind_present()`, in the card's `places`: "List bound to “Blog posts”" with each element (Heading, Paragraph, Link, Image or Text in the person's language with its first words, or its own name) and its field under it, "Only records whose Category is equal to “news”", "Ordered by Date, descending", "At most 6 records", "The 2 other items give way to the records.".
- With a record link the card adds "Links open the record on the page “Post”", or with no detail page that the links open nothing until one is chosen in the list's settings.

## How does an assistant find a collection?
- Pinegrap AI: tool `find_collections` (words) answers each collection's id, name, records and fields and the record's own fields; tool `bind_list` maps to the operation (`pg_design_ai_tool_op()`). Work list lines "Looked for collections" and "Bound a list to a collection".
- Claude and the API: `forms.list` (`is_collection`) and `forms.get`; the operation is described in the guide's sub-topic `designer/bind-list` (`assistant-bind-list-apply.md`).
- Applied only in the Studio, which turns the list into a form list widget: `assistant-bind-list-apply.md`.

## Where is the start row?
- "Bind a list" in `STARTS` (`designer_ai.js`): writes "Bind this list to" (Selection) or "Bind the list on this page to" for the person to end.

## Where are the tests?
- `tests/designer_ai_bind_list_test.php`: the operation, refusals, the Studio's hand-over, the card, the tools, `_swBoundListTree()` through Node.

Related: docs/memory/designer/assistant-bind-list-apply.md, docs/memory/designer/assistant-bind-list-checks.md, docs/memory/designer/studio-assistant-replace-place.md, docs/memory/designer/designer-assistant-overview.md, docs/memory/designer/widget-placement-settings.md, docs/memory/designer/system-widget-form-records.md
