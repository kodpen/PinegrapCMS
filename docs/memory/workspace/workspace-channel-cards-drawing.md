---
name: workspace-channel-cards-drawing
description: Drawing of a channel's message cards on the real screen (2026-12-08, phone 360 px): one shell, a tinted round tile, the warning inside the e-mail card, the status pill, soft poll options
---

## Where is it, and how was it made?
- `workspace/workspace-channel-cards-drawing/` (removed once built; in git at `592ad1f18a`): `cards.html` (on `ui/look-sheet/sheet.css` and `boards.css`), `cards-dark.jpg`, `cards-light.jpg`; the pictures `today-phone-` and `new-phone-` in both themes; the rules `cards.css`; `cards.js`, which puts the cards' own parts in the drawn order.
- Each picture is `workspace.php?channel=1` on a sandbox of `development`, 360 px at twice the density, with three e-mails, a checklist, a poll, an approval request and a task in the channel. The new one has `cards.css` and `cards.js` laid over the page; every rule reads a token of the look.
- `pg-draw-*` class names are the drawing's own. Built in WC1 as: shell `.ws-card`, head `.ws-card-head`, tile `.ws-card-tile`, heading `.ws-card-heading`, title `.ws-card-title`, number `.ws-card-num`, quiet line `.ws-card-sub`, warning `.ws-card-warn`, pills `.ws-card-pills`, foot `.ws-card-foot`, push `.ws-card-push`, count `.ws-card-count`, even foot `.ws-card-foot-even`; the tone is `--ws-card-tone` (`workspace-channel-cards.md`).
- Chosen by the owner on 2026-12-08 (`workflow/decisions-made-workspace-65.md`).

## Which boards?
- 1 Today, for the difference. 2 The new cards, eleven numbered parts. 3 Each part and its rule: the table a step builds from.

## What changes (board 2)?
- One shell for `.ws-mail-card`, `.ws-poll`, `.ws-approval`, `.ws-task-card`: `--pg-surface-1`, an inset hairline (`--pg-border-color-translucent`), `--pg-shadow-card`, `--pg-radius-card`, `.875rem` padding, `.5rem` under the message's head. No side bar.
- Head: a 1.75rem round tile in the kind's tone (e-mail `--pg-tone-blue`, poll `-violet`, approval `-amber`, task `-teal`; fill at `--pg-tint-from`), the title (`--pg-text-status-title`, `--pg-weight-title`), a quiet line (`--pg-text-2`, `--pg-fg-3`).
- E-mail: "Sender not verified" is an amber line under the sender inside the card; the badge in the message's head is not printed. Subject, sender, three lines of the letter.
- E-mail foot, one line under a hairline (`--pg-list-table-line`): "Reply" (`pg-button-quiet`), "Open" (`pg-button-ghost`), the status as a `pg-pill` button with a chevron, the menu. The two select boxes are gone: the pill opens the status and assignee menu.
- Poll: each option a soft bar (`--pg-quiet`, `--pg-radius-field`), the count at its end; the foot holds the count of answers, "Close" and the menu.
- Approval: "Approve" is `pg-button-fill`, the one filled button on the channel's cards; "Reject" quiet; the menu.
- Task: number before the title; due date and person in the quiet line; status and priority as `pg-pill` (gray, rose for high); foot "Start", "Done", "Open".
- Checklist: a line and its "make a task" button stay on one line.

## What is not drawn?
- The file, voice, form, page and change cards. A wide screen: the same rules hold there, the task card keeping its `36rem`.
- States not on the pictures (a closed poll, a decided approval, a done task) keep today's parts inside the new shell.
- The assignee showing only in the pill's menu is the architect's proposal, taken with the drawing.

## What was tried?
- 320 px: every foot stays on one line (`padding-inline: .5625rem` on its buttons).

Related: docs/memory/workflow/decisions-made-workspace-65.md, docs/memory/workspace/workspace-channel-cards.md, docs/memory/workspace/workspace-channel-drawing.md, docs/memory/workflow/drawing-is-real.md
