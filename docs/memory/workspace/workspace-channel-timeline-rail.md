---
name: workspace-channel-timeline-rail
description: The conversation timeline's upright rail (RL5, #13399): 34 px, 20 px under 992 px, its switch, the whole state, day names and their room at the top, the window, counts, wheel, keys, card
---

## Why upright?
- Owner (2026-12-04, `workflow/decisions-made-workspace-54.md`, canvas in agent channel message 282): on a wide screen the timeline stands at the conversation's right edge in the scrollbar's place. Board R3 of `workspace-rounder-look-drawing-2.md`, step RL5 of the rounder look.

## Where does it stand?
- Where shown (switch below): the rail (`mount(…, 'rail', …)`, `.ws-ctl.ws-ctl-rail`) in `.ws-pane-row` beside the messages pane, Messages tab only; 34 px from 992 px, 20 px under it (#13399, owner 2026-12-05: "mobilde de menü içine gizlenmek yerine yerinde olsun"). The pane draws no scrollbar; the jump to the newest message (`.ws-jump-end`) steps aside (`.ws-center.ws-has-rail`). A discussion pane stands to the rail's right.
- On the other tabs `drawCenter()` sets `.ws-app.ws-ctl-narrow`, so Channel info holds the timeline there; a rail measured under 8 px (`RAIL_PX`) does the same from the script.
- The layout is one along either axis: `setAlong()` writes a turn's `left`/`width` as `top`/`height` on the rail.

## How is the rail drawn?
- Top to bottom, oldest first. No tube: no fill and no line. Bars 8 px in its middle, round at a run's two ends. A day's name reads flat in the gap between days (`writing-mode: horizontal-tb`, on `--pg-bg-body`); its hairline is hidden. The zoom buttons are two round icon buttons at its foot, no hairline. A cut end fades over 22 px.
- A day's name stands 13 px before its day (`margin-top: -13px`, `DATE_LIFT_RAIL`); the strip starts 17 px down (`PAD_START_RAIL`, a day gap; the well 6 px) and the port's ends are square, so the first name reads whole at every zoom and in `.is-whole`. Scrolled, a cut day's name stands past the 22 px fade (`timelineDayLeft()`'s lift). #14791: it stood 7 px above the top, cut off.
- Under 992 px: bars 6 px, a day as its hairline, no names, no zoom buttons.
- The part on the screen is a quiet thumb behind the bars (`.ws-ctl-here`, `--pg-quiet`, inset accent line at 55 %): dragging it scrolls the conversation to the message at its top (`hooks.reach()`, `timelineReach()`, loaded messages only); a click elsewhere opens the message.
- Counts (`hooks.marks()`, `timelineMarks()`): an accent badge at the "New" line with its count (`newLineAt()`) an amber one where an open discussion has unread replies (`thread.unread`); when each goes: `workspace-channel-timeline-rail-badges-read.md`.
- The wheel moves along the rail while it is longer than the rail; else it scrolls the conversation. Up and Down step a message the rail's way (Down is newer). The card stands at the rail's left, level with the message, two lines.
- Card chips (`timelineChips()`): "Discussion" and its replies on a loaded message. Corners `--pg-radius-menu`.

## How is it switched, and what if the whole conversation fits?
- `railSwitch()` (workspace.js): `.ws-ctl-toggle`, pressed while shown; from 992 px in `.ws-ctl-zoom`, else `.ws-ctl-toggle-float` in `.ws-composer-wrap`. Hidden: `.ws-center.ws-rail-off`, rail unmounted, thin scrollbar. Kept as `pg_ws_ctl_rail` (`on`/`off`); none kept: shown from 992 px.
- Nothing to scroll: `.is-whole`, laid out at `timelineFitScale()`, no window, zoom disabled, kept zoom untouched; `frame()` redraws when it changes.

## What is left of the tabs-row strip?
- The rules on `.ws-channel-card > .ws-ctl` (old holder) draw nothing and still stand in `backend.src.css`: deleting them is open work.

## How was it checked?
- On a sandbox at 1440, 900 and 375 px, light and dark (RL5 PR); 1920 and 390 px in #13399 and #14791. `test_workspace_conversation_timeline_rail` in `tests/workspace_conversation_timeline_test.php` pins the rules.

Related: docs/memory/workspace/workspace-channel-timeline.md, docs/memory/workspace/workspace-channel-timeline-zoom.md, docs/memory/workspace/workspace-channel-timeline-card.md
