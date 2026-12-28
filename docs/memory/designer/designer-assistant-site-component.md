---
name: designer-assistant-site-component
description: A shared component as a place of its own in a site request to the designer Assistant (SW4): component_id, the proposal with node_id *component:ID, its card, apply and take back
---

## How does the agent reach a shared component?
- Only in a request for the whole site (`designer-assistant-site-request.md`). `list_pages` and `find_text` name it by `component_id`; system widgets are never offered.
- `read_page {component_id}` answers component_id, name, `pages` (how many pages place it, `pg_design_ai_component_pages()`), html, built_on (the page the person stands on) and a note that a change shows on every page that places it and that the component stays one element. How the stored tree is read and written: `designer-assistant-component-tree.md`.
- `page_set`, `page_replace`, `page_insert`, `page_remove` take `component_id` in place of `page_id` (`pg_design_ai_tools()` adds it for a site request only; `page_id` is then not required). `page_css` and `page_rewrite` are refused for a component: it has no CSS of its own.
- Inside a page a component stays a `<pg-keep>` part; the site prompt line says to change its words through the component, never through the page.

## How is the place kept in the conversation?
- `pg_design_ai_place_key()`: a page by its id, a component as `'c' . id`. `pages_read`, the per-place calls in `proposals.pages` (items carry `component_id`), `pg_design_ai_group_pages()` and both limits use it, so page 7 and component 7 are two places.
- A component counts as one of the 30 places read and the 20 places changed (`PG_DESIGN_AI_SITE_READS`, `PG_DESIGN_AI_SITE_PAGES`); the limit's words say "Shared component N".

## How does a proposal name a component without a new column?
- `design_proposals.page_id` 0, `style_id` 0 and `node_id` `*component:<id>` (`PG_DESIGN_AI_COMPONENT`, `pg_design_ai_component_node_id()`); a data-pg id never starts with `*`, as SW1's `*site`. `pg_design_ai_proposal_component_id()` reads it back (0 for a page). No schema change.
- `pg_design_ai_proposal_present()` adds `component_id` (0 for a page), and for a component `page_name` = its name, `component_pages`, and `edit_url` `edit_system_style.php?component=<id>` (`shared-component-opened-alone.md`).

## How is it applied and taken back?
- From its card or Apply all, through `pg_design_ai_apply_to_page()`: `pg_design_ai_write_component()` writes `shared_components.tree_json` as the editor's `update` does (loop check, audit line, `pg_tr_owner_saved('shared', id)`); `before_tree` is the stored JSON byte for byte, `after_hash` as for a page. Take back (`pg_design_ai_revert()`, `pg_design_ai_revertible()`) reads the component through `pg_design_ai_proposal_target()`.
- There is no lock on a component, so it is never `held`. `pg_design_ai_apply_to_editor()` refuses it: an editor tab holds a page.
- The panel then calls the editor bridge's `reloadShared(id)`, which prefetches the stored row and redraws; an unsaved change of that editor's own is kept.

## What does the card show?
- `designer_ai.js` `drawSetCard()`: "Shared component: <name> · on N pages · 2 changes", the button "Open the component" (a new window on the component alone).
- A Workspace channel's card: the name, "on N pages" and the designs on a line of their own, Apply, Dismiss and Take back; no preview or Compare. Before, it looked up page 0, said the page was gone and had no Apply (PR #22252).

## Where are the tests?
- `tests/designer_ai_component_test.php`: node_id round trip, place keys, grouping and limits with a component, component_id only for a site request, the prompt line. The site prompt hash in `tests/agent_guide_designer_test.php` changed with the new line. Component trees of each shape: `tests/designer_ai_component_tree_test.php`.

## Which sub-action applies a card of another place?
- `ai_apply_page`: routed in `includes/panel/designer.php` beside `ai_apply`, and among the page cache's writing sub-actions (`pg_page_cache_panel_sub_actions()`), as it writes a page or a component every page shows.
