---
name: image-editor-assistant
description: The Artifact Canvas's Assistant tab: the panel's tab holder Layers | Assistant, the talk in it, the scope Selection or Canvas, the outline a line carries
module: image_editor
---

## Where is the tab?
- Part `assistant` (`assets/js/pg_image_editor_assistant.js`, bundled after every panel part and before `menu` (which must stay last), so its `renderPanel()` wraps every other part's), labels `pg_image_editor_strings_assistant()`, rules under its line at the end of `pg_image_editor.src.css`.
- The right panel (`aside.pgie-panel`) gets a tab holder at its top: the tab line `.pgie-tabline.pgie-tabs` (`image-editor-panel-parts.md`) "Layers" | "Assistant", More's place and, on a small screen, the sheet's close. "Layers" holds what the panel held before, unchanged, under the holder. The tab chosen is kept in `localStorage` `pgie.panelTab`.
- "Assistant" is a holder `.pgie-assist` drawn once and put back on every redraw, so the talk keeps its field, scroll and polling: `.pg-assistant-context`, `.pg-assistant-about`, `.pg-assistant-talk`, the scope row, `.pg-assistant-foot`. On a phone the sheet holds it.

## When is it offered?
- `pgImageEditorConfig.assistant` (`pg_image_editor_assistant_config()`, from the signed-in row, no query): null for nobody signed in; `{off: true, note}` when "May use assistants" is off.
- On: the tab shows only where `window.pgAssistantTalk` is on the page, which the panel's top bar prints for a member who may use an assistant (panel screens and the Workspace). The Studio (its own Assistant tab) and the live site print no talk script, so the canvas opened there shows no tab.
- Off: the tab stays and `ws_assistants_off_note()` stands in place of the box; no line is read. Not drawn in the mini bar mode or the language view.

## What is drawn in it?
- `pgAssistantTalk.mount(holder, data, opts)` after `assistant_talk_open`, read the first time the tab opens (and again after the picker), paused only while the editor is shut: behind Layers it stays on the page hidden (a talk off the page stops reading), so a running request's answer arrives. opts: `place: 'canvas'`, `placeId` (the saved file's id, a function), `extra` (a function answering the outline), `here: 'canvas'` (lines asked elsewhere fold).
- Above the writing box: a segment "Selection" | "Canvas" and a target line, "3 layers chosen" or the canvas's name ("Untitled canvas" before it has one). Selection is disabled while nothing is chosen; with nothing chosen the scope is Canvas (`M.assistScope()`).
- The talk's Escape (a reply taken off) stops at the holder; any other Escape is the editor's. Keys typed in the field never reach the editor (`onKey()`'s typing test). `.pgie button` keeps off the holder's buttons, which keep the panel's look.

## What does a line from it carry?
- Place `canvas[:<file id>]` (`pg_assistant_panel_place()` takes `canvas`; `ws_talk_place_for()` keeps the file only when the asker may open it). Its place line reads "Artifact Canvas · <file>" (`ws_talk_place_words()`).
- `canvas`: a JSON outline from `M.assistOutline()` (model section `ASSIST`): name, size, scenes and the open one, scope, chosen, layers bottom first (id, kind, name, box rounded, text cut to 200, fill), at most 200 with `left_out`. Never a picture's bytes. The editor keeps `assistAsked` (scope, layers chosen) for the answer's steps.
- `M.assistAllowed(asked, op)`: with Selection an operation on a layer outside it is refused (reason `outside`); a new layer is allowed.

## How does the server take it, and what comes back?
- Checked, kept on the request and told as a `canvas` block: `workspace/assistant-talk-canvas.md`. The answer's steps run on the canvas: `image-editor-assistant-steps.md`.

## Tests?
- `tests/assistant_canvas_test.php`: the outline's limits, an oversized or misshapen one refused, the block, the place, and under Node the outline built in the browser and an operation outside the selection.

Related: image-editor-parts.md, assistant-panel-talk.md, workspace/assistant-screen-block.md, workspace/assistant-talk-overview.md
