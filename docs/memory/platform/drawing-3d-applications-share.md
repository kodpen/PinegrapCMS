---
name: drawing-3d-applications-share
description: The share of the day's 3D drawings that applications over the API and MCP may draw, all together: half without a setting, the card "Applications" on Connections, what counts, what is told past it
module: drawing_3d_share
---

## How many 3D drawings may applications make in a day? (#21312)
- Half of the day's number, set in percent under System tools › Connections › 3D drawings › "Applications" (0 to 100; 0: none). Of the licence's number or this site's share of it, the smaller, rounded up; drafts and full sizes each by their own number.
- All applications together, not each: two at half each would leave people nothing. People, Pinegrap AI and Claude's requests do not count in it.
- Why: people in the panel still draw when an application has asked for its last (`plans/canvas-3d-drawings-platform.md`).

## What counts?
- An order whose context has `applications` (`pg_drawing_3d_order()` hands it to `pg_drawing_3d_share_order()`): every route of `file_drawings_3d.php`, the full size of `POST /files/drawings` and of an application's channel canvas.
- Counted before it goes out, given back when nothing was drawn (refused, failed, away). A drawing the site has already costs nothing.
- Kept in `state.json` (`applications`: until, draft, final, long) until the day's end; changed under a lock (`state.lock`, `pg_drawing_3d_state_change()`), as every value of the state is now.

## What is told past it?
- 429 `quota_exceeded` with `Retry-After`: "The share of today's 3D drawings that applications may make is used up.", with `limit` and `resets_at` as at the day's limit (`api/api-3d-draft-day-number.md`). A draft's `left_today` counts down to it. The guide and drafts that are there are still read.
- A full size past it: the draft stands with `want`; whoever opens the picture next has it drawn.
- "Today" on the page shows "Applications: 3 of 25" once they have drawn.

## Where is the figure kept?
- `config_text` row `drawing_3d`, field `applications`, beside the site's mark (`site`), which is never touched.

Tests: `tests/workspace_api_canvas_drawing_3d_test.php`.

Related: docs/memory/platform/drawing-3d-client.md, docs/memory/platform/drawing-3d-refusals.md, docs/memory/ui/connections-drawing-3d-page.md
