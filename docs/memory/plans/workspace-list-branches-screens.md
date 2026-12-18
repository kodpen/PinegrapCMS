---
name: workspace-list-branches-screens
description: Plan workspace-list-branches, step WL1 in words: a channel's followed discussions as a one-line branch under its row, the fold and its sum, Unread, the keys, the touch screen
---

## The branch (boards 2, 3 and 6)
- A channel with followed discussions is drawn as `div.ws-side-ch` (it carries the channel's colour as `--ws-ch`) holding the channel's row as today, `button.ws-branch-toggle` as the row's sibling, and `div.ws-side-branch`.
- Which discussions: the ones "My discussions" lists today (`ws_threads_for()`: open, the person in them). The "My discussions" section and its heading go.
- A discussion's row, `a.ws-channel-link.ws-branch-link`: one line, 26 px (less in the compact density, through `--ws-row-y`), the title only (`--pg-text-2`, `--pg-fg-2`), cut with an ellipsis and whole in its tooltip. No icon, no channel name.
- Its marks are a channel row's: a mention count in the accent pill, unread in the quiet pill, the draft's pencil; with something new the title is `--pg-fg-emphasis`, `--pg-weight-title`. The open discussion takes today's chosen fill and its channel's row stays chosen.
- The branch stands 16 px in from the left on a 1.5 px line of the channel's colour at 45 % (`--pg-border-color` for a channel without one), the groups' line; rows have corners on the right only. It has no scroll of its own.
- Where: wherever its channel is drawn (pinned, in its group or subgroup, among the rest). In a shut group it is hidden with the group, whose sum counts it.
- Order: latest activity first; an opened discussion does not jump. Over five, the first four and a row "{n} more discussions" (`button.ws-branch-more`, 24 px, `--pg-text-meta`, `--pg-fg-3`) that carries the hidden rows' notices; pressed it shows all and reads "Show less". The open discussion is never behind it.
- A channel the person has not joined but follows a discussion in is listed in place, with its dim row and its branch, not behind "N channels you can join".
- A press goes to today's address (`?channel=K&thread=T`), opened in place on the channel screen.

## The fold (boards 3 and 6)
- `button.ws-branch-toggle`: 20 × 20, 4 px from the right, 5 from the top; icon `--pg-text-count`, `--pg-fg-3`; ground `--pg-hover` when pointed at. The row leaves 28 px for it; counts and row tools stand at its left. Shown when the row is pointed at, on focus and while shut: the group chevron's rule.
- Open `bi-chevron-down`, shut `bi-chevron-right`; `aria-expanded`, `aria-controls` the branch; named "Hide discussions" / "Show discussions". Focus: a 2 px accent ring, 1 px off.
- Shut, the channel's row carries its own count and its discussions' together: the accent pill when any is a mention, else the quiet one. A branch comes open; a shut one is kept in the browser (`ws-branches-closed`).

## Unread and the keys (board 4)
- Unread: a channel whose discussion holds something new stays listed as the place, with no count when it is read itself; its branch lists only the new ones and the open one, and has no fold.
- Tab reaches the fold after the channel's row; Enter or Space folds. Alt+Up and Alt+Down walk the rows as drawn, a channel and then its discussions, passing a shut branch; with Shift, the next new one.

## On a touch screen (board 5)
- `@media (hover: none)`: the fold is always shown, 28 px wide, right of the row's "⋯"; a discussion's row is 30 px.

Related: docs/memory/plans/workspace-list-branches.md, docs/memory/plans/workspace-list-branches-chats.md, docs/memory/workspace/workspace-list-branches-drawing.md
