---
name: designer-proposal-compare-card
description: Compare on an Assistant proposal card (#15380): which cards have it, which preview it asks, Now and After, the window's Apply, the details rows, the refused and unchanged states
---

## What does Compare on a proposal card do?
- Opens the Compare window with the page now on the left and the proposal applied on the right, so the change is seen before Apply (#15380; the feature as a whole: `designer-proposal-compare.md`). Opening it writes nothing.
- Code: `compare()`, `compareButton()`, `applyCard()` in `assets/js/designer_ai.js`; pure rules on `window.PgDesignerAICompare` (`offered`, `path`, `state`, `fields`).

## Which cards have it?
- A ghost button "Compare" beside Apply on an open card, beside "Apply again" on a card applied on the canvas, and on a set's open card. Apply stays the one accent button. A picture's card (Place) and a closed or stale card have none (`offered()`).

## Which preview does it ask for?
- It follows the card's own Apply (`path()`): the tab's page → `ai_preview` with the tab's tree and settings (Now "as it is in the designer"); a set's other page or component → `ai_preview_page` (Now is its `before`, "as it is saved"); any other page → the saved page, with Apply off and the card's "other page" sentence.
- After is the preview's `tree`, never built in the browser (`designer-assistant-apply-preview.md`). The canvas path draws both sides with the tab's system widgets (bridge `widgets(tree)`).

## What does the window's Apply do?
- It runs `applyCard(proposal)`, the same function as the card's Apply button; the window closes first (`designer-compare-given-side.md`). In view mode Apply is off with the view-only sentence.

## Where are the details rows?
- `opts.fields` `[{ name, before, after }]`, drawn first in "What changed", always open, with Before and After. Built by `fields(details, before, labels)`: page fields in the settings' order, then the design's; a flag as On / Off, meta tags as "name = content", nothing as Empty. Before is the tab's `details()` on the canvas, `details_before` for a saved page.
- A proposal that changes details only: the pictures are the same, the note says "The page looks the same; only its details change."

## What are the two states?
- Cannot be applied (`state()` `refused`: any outcome but `would_apply`): `opts.refused` is Apply's own sentence, shown as the note over Now alone (`PgCompareLook.layout('refused')`) and in the list; foot "The proposal cannot be applied to the page as it is."; Apply off with the reason. A saved page refused has no Now tree: the reason stands alone, no picture.
- Changes nothing (`unchanged`): foot "The proposal changes nothing on this page.", Apply off.
- Otherwise the foot reads "N changes between the page now and the proposal." (tree rows plus details rows).

## Where are the tests?
- `tests/designer_ai_compare_test.php` (the four rules, the card and the window's Apply in the source), `tests/designer_compare_look_test.php` (`refused` layout, `fields()`).
- `tools/check_lang.php` scans `designer_ai.js` for `_sdT()` keys as the server's key scan does; the file reads `_sdT` through the bridge (`sdT`).

Related: docs/memory/designer/designer-proposal-compare.md, docs/memory/designer/designer-compare-given-side.md, docs/memory/designer/designer-assistant-apply-preview.md, docs/memory/designer/designer-assistant-overview.md
