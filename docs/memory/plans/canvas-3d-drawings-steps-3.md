---
name: canvas-3d-drawings-steps-3
description: TH6-TH8 of plans/canvas-3d-drawings.md: a talk's design and a channel's canvas with later changes, the API, MCP and a picture for Files, the editor's 3D mode where a person finds a thing and places it
---

## What does TH6 build?
- The same tools for `draw_canvas` and `edit_canvas`, in a talk and in a channel, a model assistant too. `draw_canvas` takes `drawing` as the ground under its SVG or layers; since no board is there yet, the recipe's `size` stands and the canvas takes the drawing's shape.
- `edit_canvas`: an add of type `drawing3d`, `on` for a text or picture, and the operation `redraw` { layer, drawing }: the new pixels and recipe in the same layer, words with `on` moved to their new places.
- "Make the box green and turn it a little": `read_3d_guide` with `layer`, `draw_3d` with `from` that layer and a small `change`, `redraw`.
- The outline and `ws_canvas_read()` tell a drawing's things with their boxes, its free side and word places, not the recipe.
- Trials with the stand-in: a cover with a title and a price on a tag, then its colour changed; the same page in English.

## What does TH7a build?
- `GET /files/drawings/3d-guide` (`files:read`); `POST /files/drawings/3d-drafts` (`files:write`): `scene`, or `from` with `change`; `GET …/3d-drafts/{id}` its state and places, `GET …/{id}/picture` its look (`mcp` false).
- `POST /files/drawings` takes `drawing` where it takes `file`: one call makes a blog cover whose words are text layers, so the site translates them. The Studio's `draw_picture` takes it too and its request gets the two tools.
- While 3D is not offered the routes answer 403 `drawing_off`. The guide gets the topic "3d".

## What does TH7b build?
- Over MCP the look comes with the answer: `pg_mcp_tool_answer()` learns a picture block (`type: image`), used by this tool alone, within the answer's size limit.
- `POST /workspace/messages/{id}/canvas`: the add and `redraw` of TH6, in the `of` list.
- The tools are left out of `tools/list` while 3D is not offered. The applications' share of the day (`-platform.md`), set on Connections beside the day's numbers.

## What does TH7c build?
- 3D for Claude in the Studio's own chat, and the Studio's work-list row of a 3D draft. `on` for `POST /files/drawings` comes as a small PR of its own. None waits for the release.

## What does TH8 build?
- A mode `drawing3d` after Photos in the Photo group (`M.RAIL_GROUPS.photo`, both rail profiles), icon `bi-box`, label "3D".
- The panel is the Photos mode's, part by part (`ui/image-editor-photos-mode.md`): the mode bar; the part "3D things" with the search field "Search 3D things"; a select of groups, "All groups" first; tiles in two columns, the name under the picture, 24 at a time; the row button "More things"; last, where the Assistant tab shows, the row button "Ask the assistant for a scene", which opens that tab.
- The search reads every name, `words` and the group, whatever the accents. The panel shows a thing's name in its own language, English where the catalogue has none (`-platform.md`). The eighteen groups go through `lang()`; an unknown one keeps the catalogue's words.
- A press lays the thing in the middle of what is seen, a cut-out (`stage` see-through, 1200 x 1200) at most 40 % of the board, chosen; the tile's picture stands there faded until the draft comes. The mode stays open.
- Action `drawing3d_things` (`q`, `group`, `page`) answers from the kept catalogue with the tiles' pictures as data: addresses (24 are 130 KB); those not kept yet are asked for side by side.
- States: "Loading things…", "No things found.", "3D things cannot be loaded for now. Try again later."; the day used up or nobody drawing: that sentence above the tiles, which are then disabled.
- Screen check: tiles, search, each state, a thing drawn; 1440 and 390 px.

Related: docs/memory/workspace/agent-canvas-assistants.md, docs/memory/workspace/assistant-claude-canvas-routes.md, docs/memory/ui/image-editor-photos-mode.md
