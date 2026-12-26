---
name: studio-assistant-component-alone
description: The Studio's Assistant tab on a shared component opened on its own (?component=): the sentence, the page it links, each state's sentence with no saved page, what asking there would take
module: designer_ai_alone
---

## What does the tab say on a component opened alone?
- "The Assistant does not work on a shared component opened alone; open a page that carries it and ask there with “Whole design” chosen." and the link "Open the page · <name>" in a new window, so an unsaved change of the component stays (#21813, PR #21820).
- "Whole design" is named because only a request for the whole design takes `component_id` (`designer-assistant-site-component.md`); a request about the page keeps the component as it is.
- The page is the first of `pg_shared_component_usage()` that is out of the Recycle Bin, opens for the person and is one the Assistant reads (`pg_design_ai_page()`). A component inside another one counts by the pages of the outer one.
- No such page: "…, and no page carries this one yet; place it on a page and ask there with “Whole design” chosen.", no link.
- Only Claude ready: "…; change it here yourself.", no link: over the API a proposal changes pages only, so a page would not help either.
- The scope, the line under it, the box and its "+" are off there: `componentAlone()` in `designer_ai.js`, from the bridge's `component()`.
- Symptom before: "Save the page once before asking an assistant to change it." though there is no page and saving the component changed nothing.

## Who gives the sentence?
- `pg_design_ai_alone()` (`includes/fn/designer_ai_alone.php`, loaded by its callers) for `ai_state` (with `problem_page`, name and url), `ai_ask` and `ai_attach_folder`; the browser sends `component_id` with each.
- The API and MCP have no such state: a proposal is made for a page (`POST /design/pages/{id}/proposals`), and `component_id` there is refused as an unknown field.

## What do the other states without a page say?
- A new page, a design without a page and a design started from a template: "Save the page once…", which is true there: after Save the tab reads the page.
- A template's tour is a preview (`design_preview.php`), not the Studio: it has no Assistant.
- An upload for a page deleted since says "The page was not found.", not to save it.

## What would asking about the component itself take?
- Counted 2026-12-26 by reading, not built: about 680 product lines, against a limit of 400 given for that fix.
- There already: the proposal's row (`*component:<id>`), its checks, apply to the stored component, the card's "on N pages", `reloadShared()`.
- Missing on the server, about 300: a request that names a component (every reader tells a Studio request by `page_id` > 0, 21 calls in 12 Workspace files), its tree as the editor holds it, the first message and instructions, tools shut to every other place, the talk's place.
- Missing in the browser, about 230: a scope "Component", the card outside a set, Compare, Apply on the open component with Ctrl+Z. Today's Apply writes the stored row, and a later Save of the open tab would write over it.
- Missing for Claude, about 150: reading a component and proposing for it over the API and MCP.

Tests: `tests/designer_ai_alone_test.php`. Related: docs/memory/designer/designer-assistant-tab.md, docs/memory/designer/designer-assistant-site-component.md, docs/memory/designer/shared-component-opened-alone.md
