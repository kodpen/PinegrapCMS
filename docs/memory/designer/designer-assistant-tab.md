---
name: designer-assistant-tab
description: The Page Design Studio's Assistant as the right column's third tab (SA1): pane, bar button and Ctrl+J, the scope and what it sends, the start's rows, refusals, narrow form
---

## Where does the Assistant stand?
- The right column's third tab, Assistant (`#sd-rcol-tab-assistant`, pane `#sd-rcol-assistant`), built by `initRightPanel()` only where the part `ai` is handed over (`_sdAiAvailable()`); its rail button is `bi-stars`. Nothing is appended to the body; the floating card is gone (plan `studio-assistant`, SA1, board A).
- The part `ai` (`assets/js/designer_ai.js`) still loads on demand: `_sdRcolShow('assistant')` runs it and calls `PgDesignerAI.shown()`; leaving the tab calls `hidden()`, which stops the 700 ms selection sync. The part builds `#sd-ai-panel` into the pane the bridge gives (`aiBridge().pane()`).
- The bar's Assistant button and Ctrl+J (`_sdAiToggleTab()`, also from the canvas and from the writing box) open the tab, opening the docked column's drawer; when the tab is already in sight they go back to Options. The canvas menu's "Ask the assistant about this" opens it on that element.
- Only full designers get it (`pg_design_ai_editor_config()`), so a content-level user never sees the tab or Whole design; `aiBridge().full()` still guards Whole design.
- Claude and Pinegrap AI both taken out of the Workspace: `retireIfUnset()` calls the bridge's `retire()`, which hides the tab and its rail button.

## What does the scope send?
- One segmented control: Selection, Page, Whole design (narrow: Design). `ai_ask` gets `scope` `selection` with the selected node's id, `page` with none, or `site` (`pg_design_ai_ask_scope()`, `tests/designer_ai_scope_test.php`). Selection with no id is refused ("Select an element on the canvas first."); `page` with an id keeps the id, for an editor opened before the tab.
- The tab opens on Selection when an element is selected, otherwise on Page. Selecting an element moves Page to Selection; clearing the selection moves Selection back to Page; Whole design stays until changed. Page or Whole design clears the selection.
- The line under it: `section.hero` (tag and first class), the element's name, "· page"; for Page the page and "every element of this page"; for Whole design the design and "every page of the design".

## What does the start show?
- While nothing was asked on the page: "What shall we change?", "Write it, or start with one of these.", then rows in two columns. A row writes a sentence for the scope into the box; nothing runs before Send.
- Rows live in `STARTS` (`designer_ai.js`); a row whose step has not landed is not drawn. After SA1 only "Fix this"; the other rows, the wide row and the Recipes link come with their steps (`studio-assistant-drawing.md`, board E).
- Under 300 px the rows stand in one column; past four, the rest wait behind "More".

## Which refusals are drawn (board D3)?
- No assistant ready: "No assistant is ready on this site." with "Open Assistants and agents" (the Workspace settings link).
- A Send with no answer or one that cannot be read: "The assistant did not answer. Nothing was changed." with "Try again", which sends the box again. The site's own sentence (page not saved, too many waiting) is drawn as it is, without Try again.
- Allowance refusal, Context, ring: `designer-assistant-context.md`.
- Stop, Go on, Start again: `designer-assistant-work-list.md`.

## What is the narrow form (board D4)?
- Under 300 px (`.sd-rcol-narrow`): the tabs not chosen are their icons, the chosen one its word; the scope loses its icons and says Design; the line drops the class code.

## Where is the look?
- `style_designer.css`, block "ASSISTANT TAB": the writing box is a 16 px rounded box, the assistant's name with a caret opening a menu, Send a 30 px round button, quiet until something is typed. Only `--sd-*` values; the editor is dark in both schemes.

Related: docs/memory/designer/studio-assistant-drawing.md, docs/memory/designer/designer-right-column.md, docs/memory/designer/designer-assistant-site-request.md
