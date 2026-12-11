---
name: side-stripe-hunt
description: Screen hunt of the Workspace without the coloured left bar (2026-12-11): high task badge colour, status button word on a phone, notes unread dot, pinned line read aloud
---

## What was the area?
- The Workspace's cards of a kind, chosen items and states (`no-side-stripe-places.md`, `workspace-cards-of-a-kind.md`): `workspace.js`, `workspace_side.js`, `workspace_status.js` and their rules in `backend.src.css`. Not the board view, not the designer's own screens (SS5).
- Opened on a sandbox at 1,440 and 390 px, light and dark: a channel with every card kind (status updates, check-in, poll, urgent and high tasks, pin, open items, scheduled message, record tags), the longest channel and note names, the side list's Unread filter with all read, Today, My tasks, the notes list, the team calendar.

## What did it fix?
- A high task's card in a conversation (`ws_task_card_html()`, `tasks.php`) drew "High" in urgent's rose; it is amber, as Today, the task lists and the board draw it.
- The channel's status button beside its name (`pill()`, `workspace_status.js`) keeps only its icon on a phone; its tooltip and name said only "The latest status update; click to read it". They start with the state's word now ("At risk · …").
- The notes list's unread dot (`drawItem()`, `.ws-nb-item-dot`) had an `aria-label` on a plain span, which screen readers ignore; it carries `role="img"` as the other unread dots do.
- The pinned line's button (`drawPinBar()`, `.ws-pin-text`) had its tooltip as `aria-label`, so a screen reader heard "Go to the message · pinned by …" and never the pinned words. Its name is its content again; the tooltip stays.
- Tests: `tests/workspace_state_looks_test.php`.

## What read clean?
- The side list's chosen entry: Today, a channel, a talk and a tools cell carry `active` and `aria-current="page"` on load and after an in-place move; the Unread filter's "All read" line.
- Status lines under updates (icon and word, teal/amber/rose), the check-in card, the scheduled message card, record tag cards (long names cut with an ellipsis), the open items strip with "Waiting for you", the Today card's and My tasks' priority badges, the calendar chips' state dots, the chosen person row in the calendar (toggles with `aria-current`).

## What was left?
- Today's chip "{var:1} pressing" reads "2 acil" in Turkish when one task is urgent and one high; "pressing" is "acil" in every Turkish string, a wording choice, not changed.

Related: docs/memory/ui/no-side-stripe-places.md, docs/memory/workspace/workspace-cards-of-a-kind.md, docs/memory/workflow/bug-hunt.md
