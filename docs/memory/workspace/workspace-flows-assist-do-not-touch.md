---
name: workspace-flows-assist-do-not-touch
description: The row "Do not touch" of the Site Settings card "Assistant jobs in flows": what it says (Turkish "Dokunulmayacak kayıtlar"), its drawer, the posted names and the record search
---

## What does the row "Do not touch" say?
- What the list does, then how many are on it: "An assistant job in a flow reads these records at most and never changes them · On the list: 3" (or "None yet"), the records' names as pills under it.
- In Turkish the list is "Dokunulmayacak kayıtlar", in the box too: "Dokunma listesi" could also mean what may be touched. German, French and Spanish have no such double meaning.

## How is "Do not touch" edited?
- "Edit" opens the drawer `pgset-ws-assist-never`: each entry a ticked `ws_assist_never[]` ("type:id"; untick to take it off) and the server-search combobox `ws_assist_never_add` over `workspace_assist_find.php` (role 0; `ws_ref_search()` of page, form, product, file; answers `{results:[{id:"type:id", text}]}`). The hidden `ws_assist_never_list` says the drawer came; Save in its foot saves the pane. The drawer prints `pg_fields_script()`, or the combobox stays a plain select.

Related: docs/memory/workspace/workspace-flows-assist-site-card.md, docs/memory/workspace/workspace-flows-assist-areas.md
