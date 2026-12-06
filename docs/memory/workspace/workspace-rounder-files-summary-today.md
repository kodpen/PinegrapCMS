---
name: workspace-rounder-files-summary-today
description: The channel's Files, Summary and Decisions tabs and Today in the rounder look (RL11, boards T1-T3): .pg-round scopes, corner tokens, a file row's phone "⋯", Today's stacked buttons
---

## What did RL11 change?
- Boards T1 to T3 of `workspace-rounder-look-rest-drawing.md` (plan `plans/workspace-rounder-look.md`). Only corners, sizes and the order of controls in a row; every label, action and right stays.
- `drawCenter()` in `workspace.js` puts `.pg-round` on the pane of the tabs in `ROUND_PANES` (files, summary, decisions); the Board tab sets it in its own script (`workspace-board-rounder-look.md`). Messages, Tasks, Notes and Memory panes take none.
- `showHome()` puts `.pg-round` on Today's head (`ws-head`, so "Density" is a round icon button; a rule after the Files block makes it 40 px under 576 px, past the head's own 30 px circle) and on the view (`ws-home`).

## Which corners do the panes read?
- Files: a group card and a picture tile `--pg-radius-card`, a document's type tile `--pg-radius-chip`. Summary: its cards `--pg-radius-card`, the "Time spent" figures `--pg-radius-chip` (their grid is unchanged: two and one on a phone). Decisions: each card `--pg-radius-card`. The empty dashed card of the three: `--pg-radius-card`.
- The rules sit after `.ws-file-group .ws-file-row:hover` in `backend.src.css`; pinned by `tests/workspace_rounder_panes_test.php`.

## How does a document's row stand on a phone?
- From 576 px: the type tile, the name, "who · when", then "Preview" (when the file shows in the channel) and "Download" as pill buttons and "Show in the conversation" as a 30 px round icon button (`pg-icon-button`; the `-sm` size stays 28 px in the scope).
- Under 576 px those three are `d-none sm:d-inline-flex`; one round "⋯" (`ws-file-row-more`, 40 px) opens `ctxMenu()` with the same three, each with its icon and word. The row is a grid: the name cut on line one, "who · when" whole on line two under the name. The right-click menu (`fileMenu()`) and a press on the name or row are unchanged.
- The picture gallery is two tiles a row under 576 px.

## What changed on Today?
- In `ws_today.src.css`, `.ws-home.pg-round .pg-dash .pg-dash-btn` reads `--pg-radius-round`: Today's buttons are pills, the dashboard outside the Workspace keeps its 11 px corner.
- Under 576 px "New channel", "New private channel" and "Talk with a guest" stand one under the other at the card's width, `min-height: var(--pg-tap)` (44 px), the filled one first. The cards keep their 18 px corner, count pills and links.

Related: docs/memory/workspace/workspace-rounder-look-rest-drawing.md, docs/memory/ui/look-rounder-tokens.md, docs/memory/workspace/workspace-board-rounder-look.md
