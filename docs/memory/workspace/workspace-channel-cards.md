---
name: workspace-channel-cards
description: A channel's e-mail, poll, approval and task cards since WC1: the shared .ws-card shell, head and foot, the e-mail status pill, each card's foot buttons, the checklist line
---

## What do the four cards share?
- Owner (2026-12-08): built in WC1 (#14339) as the third drawing (`workflow/decisions-made-workspace-65.md`, `workspace-channel-cards-drawing.md`). Only where a control stands and how it looks changed; no action, status or right.
- `.ws-card` (backend.src.css): `--pg-surface-1`, inset hairline plus `--pg-shadow-card`, `--pg-radius-card`, `.875rem` padding, no border or side bar. Each card sets only `--ws-card-tone` (e-mail blue, poll violet, approval amber, task teal) and its width (mail 50 rem, poll and approval 34 rem, task 36 rem).
- `.ws-card-head`: `.ws-card-tile` (1.75 rem round, tone at `--pg-tint-from`), `.ws-card-heading` with `.ws-card-title` and `.ws-card-sub` lines whose parts are parted by a middle dot. Not `--pg-tone`, so pills inside keep theirs.
- `.ws-card-foot`: one line edge to edge under `--pg-list-table-line`, never wrapping; `.ws-card-push` sends a part to the end, `.ws-card-count` is the poll's sentence, `.ws-card-foot-even` shares the line evenly. A short word on a button keeps the full name in `aria-label` and `title`.

## How is the e-mail card drawn?
- `ws_mail_card_html()`: tile (`bi-envelope`; WhatsApp, SMS, automatic answer and a sent answer their own sign, their word or send badge in the quiet line), subject, address, `.ws-mail-card-state` (status badge and holder, from `ws_mail_status_html()`), then `.ws-card-warn` "Sender not verified" for an `auth` other than pass. No badge goes to the message's head: workspace.js no longer moves one.
- `PGWsMail.node(…, card)` calls `cardFoot()`: the parts `footKeys(message, hasLink, canForward)` names (WhatsApp, SMS, Reply, Open, Send again, the pill, "⋯" with Forward). Reply and Open show `mail_reply_short` / `mail_open_short`. Why an answer cannot go (`mail_reply_off`, a closed WhatsApp or SMS window) is `.ws-mail-card-note` above the foot.
- The status pill (`statePill()`): a `button.pg-pill pg-tone-blue` with a chevron, its label `pillLabel()`: the status word, `aria-label` "Status: … · Held by: …". It opens ctxMenu with the statuses, "Held by" and the people (`holders()`); both call `ws_mail_conversation` as the select boxes did. Enter and Space open it, the menu's arrows move, Escape closes and gives the focus back. The pill removes `.ws-mail-card-state` from the quiet line.
- Without a card (a later mail, the E-mails pane) the old row with select boxes stays (`state()`).

## Which foot does each other card get?
- Poll: count, the voter's plain buttons, Close (ghost, "Close" named "Close the poll"), the asker's menu. Rows: [[poll-box]].
- Approval (`PGWsApprovals.footKeys()`): Approve (`pg-button-fill`, the one filled button of the cards) and Reject (quiet) for the people asked, See the result once decided, "⋯" with Take back or Close. No foot when none applies. The quiet lines: who asked and the rule; the count; the closing time or outcome.
- Task (`ws_task_card_foot_buttons()`): Start ("Begin", named "Start work") while to do, Done ("Done", named "Mark done") while open, both only for a reader who may change it; Open ("Open it", named "Open task") always. Number before the title, due date and people in the quiet line, status (gray) and priority as `pg-pill`s, high amber and urgent rose (`side-stripe-hunt.md`).

## The checklist line?
- `.ws-msg-body .ws-check` does not wrap: the label takes the room, its "make a task" button and the ticker's name keep their size. A task's own checklist in its drawer keeps its own rules.

## Tests?
- `tests/workspace_channel_cards_test.php` (the pure parts under Node, the markup, the shared rules), `tests/workspace_mail_card_test.php`.

Related: docs/memory/workspace/workspace-channel-cards-drawing.md, docs/memory/workspace/mail-card.md, docs/memory/workspace/poll-box.md
