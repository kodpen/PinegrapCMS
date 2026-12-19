---
name: assistant-bind-list-apply
description: How the Studio applies the Assistant's bind_list (#15724): the list becomes a form list widget at Apply; why the operation's guide line is the sub-topic designer/bind-list
module: designer_ai_bind
---

## How is a bound list applied?
- The tree is left as it is: the operation answers `place` `{kind: 'list', node, item, collection, bindings, cfg}` and `bound` (what the card shows). Only the Studio applies it (`pg_design_ai_place_in_studio()`); a set's Apply all, the Workspace and the API say "This change binds a list to a collection: open the page in the Page Design Studio and apply it there."
- `aiBridge().place()` hands a list to `_swBindList()` (`style_designer.src.js`). `_swBoundListTree()` makes the widget's layout: the list itself holding one loop area with a copy of the item, bound through `props._bindings` as the Bind Data panel binds, every id new. `_swBoundListConfig()` makes its settings, with the proposal's `detail_page_id`.
- `_swCreateRow()` makes the form list widget and its placement takes the list's place, inside the Apply's undo step. A list it cannot build counts in "A part the proposal places could not be built here".

## Why is bind_list in a guide sub-topic of its own?
- The designer topic stood 2 bytes under its 4096-byte limit. An operation listed in `pg_agent_guide_designer_tool_subtopics()` has its line in its own sub-topic, not in the topic's Operations; `tests/agent_guide_designer_test.php` looks for it there. The next tool does the same, never shortens a line. The sub-topic is `includes/fn/agent_guide_designer_bind.php`, also a recipe of `read_recipe`.

Related: docs/memory/designer/assistant-bind-list.md, docs/memory/designer/studio-assistant-replace-place.md
