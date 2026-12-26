---
name: visit-conditions-panel
description: "Show by the visit" (Options › Advanced) on an element outside a widget: wired without a binding list in the card (#20955), its undo steps, what the trial walk saw
module: page_facts
---

## Why did "Show by the visit" do nothing outside a widget?
- `_wireDataBindingProps()` (`style_designer.src.js`) returned at once when the card held no `.sd-sw-bind-sel`. Outside a widget the card holds the condition rows alone, so no listener stood on them: the list showed the choice, no operator came, Undo stayed off, and the choice was gone at the next selection. A condition set before could not be changed or taken off either (#20955, fixed by #20990).
- The same held inside a widget for an element without a binding list (the link of the Cart Link widget): its "Show only when a value…" rows were dead too.
- Now it has no such early return: every part it wires is looked up by its own class, and a part the card does not hold is skipped. A new row in the card needs no binding list beside it.

## What does a change do?
- A value, an operator, the join: one undo step each; a word typed in the compared text: one step. "Add a condition" opens an empty row and is no step until a value is chosen in it.

## What did the trial walk see? (sandbox, 2026-12-25)
- Device, country, campaign source and name, member, group, experiment, returning, signed in, cart has products, cart count, alone and joined (All of two, Any of two, All of three), each on a heading, a paragraph and a section: set in the panel, saved, published.
- 15 visitors, on the page and on its /en/ address: the served HTML held exactly the elements each one fits, and no marker or token of the others.
- A page with device, country, member, group, signed-in and cart conditions alone, page cache on: the second view of each visitor was right too, `Cache-Control: private`.
- Left: the canvas chip prints the stored code ("device is equal to phone"), not the name chosen in the list (#21007).

## Tests?
- `tests/visit_conditions_panel_test.php` runs the function under Node on a card without a binding list.

Related: docs/memory/designer/page-conditions.md, docs/memory/designer/audience-conditions.md, docs/memory/designer/widget-condition-rows.md
