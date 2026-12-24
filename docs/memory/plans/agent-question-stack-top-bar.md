---
name: agent-question-stack-top-bar
description: Plan agent-question-stack, the channel bar (CT1): tabs left and four chips right in one row in place of the share row, the catch-up, pinned and open items lines; widths and the phone
---

## What does the bar replace?
- Today `drawCenter()` (`assets/js/workspace.js`) draws under the head: the share bar while a link is open, the tabs, then `.ws-strip` with the catch-up line, the pinned line and the open items line. Measured on the drawing: 203 px under the head on a wide screen, 123 px on a phone.
- After CT1 one row stands there, the tabs row: the tabs at the left as they are (names, order, pill look), the chips at the right. `.ws-strip`, `shareBar()`'s row, `catchupNode()`'s line, `drawPinBar()`'s line, `drawOpenItems()`'s line and `placeCatchup()` are gone; their data and their actions move to the chips' panel (`plans/agent-question-stack-top-panel.md`). 49 px on the drawing.
- The drawing: `plans/agent-question-stack/channel-top.html`, five frames, wide and phone side by side.

## Which chips, in which order?
A chip is drawn only while it has something to say; a quiet channel's row holds the tabs alone. Each is a round pill as high as the tabs (`--pg-quiet`, icon, count), a button with its sentence as tooltip and accessible name.

- "Shared outside" (`bi-eye`, amber tint): only while a link is open, as the share row was. It keeps its words wherever the row is 576 px or wider: it is a safety notice. With no link open the head's `.ws-head-share` button stays as it is.
- Catch-up (`bi-clock`): the count of new messages, the word "new" when it fits, and an accent "@" dot when the reader was mentioned; when only tasks are late, the count of late tasks. Shown and taken away by today's rules (`catchupShown()`, `catchupSeenAfterGo()`, `workspace/workspace-channel-catchup-dismiss.md`).
- Pin (`bi-pin-angle`): while a message is pinned.
- "Waiting for you" (`bi-list-check`): amber with the count of the reader's own open items (`mine`) and "waits for you" / "wait for you" while there is one, else quiet with the count of all (`open_items`); the tooltip and the panel head name both figures where they differ, own items listed first (architect, 2026-12-24). No item, no chip.

## How wide is it?
- The chips never wrap and are never clipped; the tabs take what is left and, when that is not enough, scroll sideways under a fading right edge.
- A chip's words show only while the whole row fits unclipped; they leave in this order: "new", "wait for you", and "Shared outside" last and only under 576 px. Icon and count always stay.
- Under 576 px at most three chips: when four apply the pin chip is not drawn, its part stays in the panel.
- With the keyboard up (`body.ws-keyboard`) the row hides as the tabs and the strip do today. With an earlier version of the conversation open there is no catch-up and no "Waiting for you" chip, as their lines had none.

## Colour and state?
- Amber means one thing in the row: something needs the reader (an open link they should know of, an item waiting for their answer). Everything else is quiet gray; the mention dot is the accent.
- The chip whose part is open in the panel carries the pressed ring (`aria-expanded`).

## Which Design examples parts?
- The pill tabs, the round chip and the count badge are there; "Channel bar" (tabs with status chips and their panel) is the new pattern CT1 adds.

## What does CT1 test?
- `barChips(state)` (pure, workspace.js, run under node): which chips apply for a link open or not, a catch-up with and without a mention, late tasks only, a pin, open items with and without the reader's own; their order; the phone's cap of three.
- `tests/workspace_channel_catchup_test.php` and `workspace_open_items_test.php` stay green: the server gives the same data.

Related: docs/memory/plans/agent-question-stack.md, docs/memory/plans/agent-question-stack-top-panel.md, docs/memory/workspace/workspace-channel-catchup.md, docs/memory/workspace/channel-open-items-line.md
