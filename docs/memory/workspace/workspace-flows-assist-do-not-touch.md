---
name: workspace-flows-assist-do-not-touch
description: Site Settings › Assistants and agents, the row "Do not touch" (Turkish "Dokunulmayacaklar"): the site's list for flow boxes and the Site keeper, who can only add to it, its drawer, the posted names
---

## Where does the site's list "Do not touch" stand?
- A folded row of its own, `ws-never`, second in "What they may do", section `pgset-ws-never` (`ws_assist_never_card_html()`, `includes/workspace/assist_site_card.php`). Its line says how many records are on it. It was a value row of "Assistant jobs in flows"; it moved because the list holds for the Site keeper too, and a rule for all was read as a flow setting (#23728).
- The card: one help line, a quiet "Edit" (administrator only), the records as rows with their kind, five, then "Show all N" in the drawer `pgset-ws-never-all`. The Site keeper is named only where its row is offered.
- Turkish: "Dokunulmayacaklar" on the row, in the box and in the Site keeper's fold. Never "Dokunma listesi": it could mean what may be touched.

## Who can add to it?
- A flow's box and a duty of the Site keeper; neither takes a record off. Both show the site's list above their own, locked: the box's Permissions tab ("The site's list", "Added by this box"), the duty's fold ("The site's list", "Added for this duty", `ws_keeper_allow_touch_html($duty, $site)`). An empty site's list draws neither heading.
- The names come from `ws_assist_site_never_named($viewer)`, one read a request and one query a kind; a record the reader may not see is "#4".

## How is "Do not touch" edited?
- "Edit" opens the drawer `pgset-ws-assist-never`: each entry a ticked `ws_assist_never[]` ("type:id"; untick to take it off) and the server-search combobox `ws_assist_never_add` over `workspace_assist_find.php` (role 0; `ws_ref_search()` of page, form, product, file; answers `{results:[{id:"type:id", text}]}`). The hidden `ws_assist_never_list` says the drawer came; Save in its foot saves the pane.
- The hidden `ws_assist_never[]` value "was:type:id,…" says what was drawn, so a save takes off and adds only what was done in the drawer and keeps what somebody else saved meanwhile (`ws_assist_site_never_input()`). At most 200 records; one more is refused with a sentence.
- The drawer prints `pg_fields_script()`, or the combobox stays a plain select.
- The list is stored with the settings of the flow jobs (`ws_assist_site_settings()['never']`) and saved with `ws_assist_card`, as before the move.

Tests: `tests/workspace_assist_site_card_test.php`, `tests/site_keeper_allow_test.php`.

Related: docs/memory/workspace/workspace-flows-assist-site-card.md, docs/memory/workspace/workspace-flows-assist-areas.md, docs/memory/workspace/keeper-permission-step.md
