---
name: bug-hunt-areas-canvas-design-styles
description: Bug hunt of a .pptx opened as an agent's canvas and the canvas text styles (2026-12-09): canvas_design.php and canvas_styles.php read clean, no fix; what was tried and what is left
---

## Which area was it?
- `includes/workspace/canvas_design.php` (the pages asked for, the scene refusal, the scenes made, the source message, the report) and `includes/workspace/canvas_styles.php` (the text style presets, their sizes, the font pairs, `GET /workspace/canvas/styles`), as `POST /workspace/channels/{id}/canvases` with `design` and the edit's `add` of type `text` with `preset` use them (`workspace/agent-canvas-ready-content.md`).

## What was fixed?
- Nothing: no fault a user meets was found.

## What was tried and found clean?
- Pages: none named (every page), one page (a canvas without scenes, its own background), a repeated and unsorted list (sorted, once each), a page past the last, page 0, an empty list: refused on `pages`. 31 pages with none named: the scene refusal; 31 named pages: refused by the route's `max_items` 30.
- A .pptx with no slides, and a file that is no ZIP: "The file could not be read." on `design`, nothing written.
- The source: a message of another channel (a discussion is its own channel), deleted, without a file, a file that is no `.pptx`, a files row gone: all refused on `design`. The reader's size cap is `pg_office_open()`'s.
- The scenes match `designScenes()` (compared under Node by the ready test); the report's fonts, left kinds and pages.
- Presets on a 16 x 16, 8000 x 8000 and 8000 x 16 board: the 12-pixel floor and the share of the shorter side as `M.textPreset()`; the largest (800) is under the write's size cap 4000. A font pair's `g:<family>` is taken by an add; an unknown font is refused (`font`).
- The font pairs check matches `M.fontPairs()` (family cleaning, case-free catalogue, weight, word key, id once, twelve); every shipped pair's word key is in the Text panel's strings.

## What is left?
- A reader stopped by its size budget (`truncated`) opens only the pages read before it, and `count` is the pages read, not the file's: the report says `truncated`, so an agent can see it; not changed.
- A .pptx posted in a discussion cannot be opened as a canvas of its parent channel: the route reads "a message of this channel" by design.
