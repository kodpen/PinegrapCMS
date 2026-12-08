---
name: workspace-rounder-messages
description: Channel messages in the rounder look (RL3): no bubble since #13399, the chips, the replies pill, the round jump button; the e-mail card is drawn as workspace-channel-cards.md says
---

## What did RL3 change?
- Board R1 lines 3-9 and R2 lines 3-4 of `workspace-rounder-look-drawing.md` / `-drawing-2.md` (`workspace-rounder-overview.md`, owner 2026-12-04, `workflow/decisions-made-workspace-54.md`). Only the look: no label, action or right changed.

## How is a message drawn now?
- No bubble: a message's words stand on the conversation's surface, no fill, padding or shape (#13399, owner 2026-12-05, `workflow/decisions-made-workspace-57.md`). RL3's `.ws-msg-bubble` and `bubbleKind()` are gone; a code chip keeps `--pg-bg-2`.
- The message box is unchanged: 90 rem at most, .5 rem apart, the sender's faint tint from 1700 px (`workspace-message-box-width.md`).
- Choosing messages: `.ws-pane-selecting .ws-msg.ws-msg-choosable` keeps `padding-left: 2rem`, so the tick box stands left of the avatar on every row; a weaker `.ws-msg-choosable` lost to `.ws-msg`'s later padding and put it under the avatar.
- The day chip, the reaction chips and the replies row read `--pg-radius-round`. The replies row (`threadBar()`) is one pill with a border: faces, "3 replies" in the accent, then `.ws-thread-bar-last` (the last reply's time) muted.
- The jump to the newest message (`.ws-jump-end`) is a 40 px circle (`--pg-icon-button-touch`) at the column's lower right; its count is a badge on its corner.
- A login with no address-book name keeps its rounded-square avatar (`.pg-avatar-user`): that shape marks the missing name.

## How is the e-mail card laid out?
- Since WC1 as one of the channel's cards: `workspace-channel-cards.md`. `featureHelpers()` gives `menu` (ctxMenu) and `menuButton` to the feature modules.

## What does RL5 build on?
- The same message nodes and `.ws-jump-end` at the column's lower right, where the upright rail will stand beside it.

Tests: `tests/workspace_mail_card_test.php` (`test_workspace_mail_card_order_and_foot`), `tests/workspace_channel_look_test.php` (`test_workspace_channel_look_message_has_no_bubble`, `_tick_box_left_of_the_avatar`).

Related: docs/memory/ui/look-rounder-tokens.md, docs/memory/workspace/mail-card.md, docs/memory/workspace/workspace-rounder-look-drawing.md
