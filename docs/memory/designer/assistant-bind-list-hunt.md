---
name: assistant-bind-list-hunt
description: Bug hunt of the Studio Assistant's "Bind this list to …" (bind_list, find_collections, the card, Apply): what was fixed in #16992, what read clean, what was left
module: designer_ai_bind
---

## Which area was it?
- The bind_list operation and find_collections (`includes/fn/designer_ai_bind.php`), its guide sub-topic, the tools and their work-list lines, the card, the start row and the Studio's Apply (`_swBindList()`, `_swBoundListTree()`, `_swBoundListConfig()`).

## What was fixed? (#16992)
- A field named by the request matched another field's label before its own name ("name" bound the field labelled Name); the exact name now wins, then the name in any case, then a label. A record's own field is found in any case.
- A record link (`form_item_view`) printed `#`: the widget had no detail page. A counter order fell back to the date. A filter on `form_item_view` or `submitted_form_id` closed the list. An order by another own field was silently the date's (`assistant-bind-list-checks.md`).
- The card named elements in English ("heading “…”"); it now says Heading, Paragraph, Link, Image or Text in the person's language.
- Two bind_list of one list (or nested lists) in a proposal made two widget rows and failed the second at Apply; now refused.
- A node whose type, tag or words were a list gave "Array to string conversion" warnings; read as words now.
- #16979, in the same PR: `pg_design_ai_island_kind()` warned the same way on a list where `type` or `contentType` belongs (the Assistant's check reads every node); it reads such a value as no word.
- The guide line of the operation carried a stray quote.

## What read clean?
- Who sees collections: the tools run only for a full designer (`pg_design_ai_tools_allowed()`), or an app holding the design scopes; full designers see every form.
- The list checks: the page root, a list inside a widget, shared component, loop area or region, an item that is not a child, an element outside the item, a container or table tag, more than 30 fields or 10 filters, `max_results` 0, negative, a string or above 100000, `as` against the element's kind.
- Filter values reach SQL only through `pg_sw_form_list_filter_sql()` (escaped); order fields through the whitelist of `$_resolve_order`.
- Apply keeps the list's own classes, props and attributes (the shell is a clone), gives every node a new id and removes the hand-drawn list in the same undo step.
- The start row and the work-list lines.

## What was left?
- A picture's `src` may be bound to a field that is no picture, and a date shows as stored (no format suffix); the Bind Data panel allows the same.
- A later operation of the same proposal may remove or change the bound list; Apply then counts it as "could not be built".
- With several detail pages the first is taken; the person changes it in the list's settings.
