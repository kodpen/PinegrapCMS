---
name: designer-assistant-component-tree
description: Shared component trees in the assistant: read inside a root that is never stored, one element, byte for byte on Take back; "The page could not be read." for headers and footers
module: designer_ai_component_tree
---

## In what shape is a shared component stored?
- `shared_components.tree_json` starts with the component's own element (`semantic` such as header, nav, section, footer; a container; a content element). A few start with a `root`: system widgets, and a component made of several parts or holding one other component.
- `pg_design_ai_tree()` takes a tree whose type is `root` only. Given a component as stored it answers null, and `read_page`, `page_set`, Apply and Take back all said "The page could not be read." for every ordinary component (issue #21928, PR #21935).

## Who puts the root on and takes it off?
- `includes/fn/designer_ai_component_tree.php` alone, loaded where it is used. `pg_design_ai_component_tree()` reads the element inside a root whose id is `component-root` (`PG_DESIGN_AI_COMPONENT_ROOT`) and fills missing ids, the same on every reading; `pg_design_ai_component_json()` stores it without that root.
- The id is the mark: a tree whose root is `component-root` was wrapped. It is never stored. A component stored with a root of its own is read and written with it.
- Everything in `designer_ai.php` that reads a place calls `pg_design_ai_place_tree()` (a page or a component), never `pg_design_ai_tree()` on a component's row.

## What stays byte for byte?
- A write that changes nothing keeps the stored bytes. Take back writes `design_proposals.before_tree` as it is, which for a component is the stored JSON itself.
- After a real change, nodes stored without `_id`, `props` or `children` get them, as a page's do.

## Why does a component stay one element?
- Every page places it as one node, and the Studio keeps the component's variants, options and field order on its top element (`_variants`, `_options`, `_openOrder`).
- `pg_design_ai_component_kept()`, called from `pg_design_ai_apply_ops()`, refuses a change that removes the top element or puts one beside it, and tells the model to work inside it. When the top element is written anew it carries those three keys over.
- `read_page`'s note names the element and says so; the system text is untouched.

## Where are the tests?
- `tests/designer_ai_component_tree_test.php`: components that start with nav, section, footer, a container, a text, one holding another component, and with a root; reading, `find_text` ids, Apply, Take back, variants, locks and rights.
