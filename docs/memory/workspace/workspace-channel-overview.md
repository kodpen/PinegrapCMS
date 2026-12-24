---
name: workspace-channel-overview
description: A Workspace channel screen as a whole: header, tabs and the channel bar's chips, messages, writing box, info panel, the tabs, export, icon; which file holds each
---

## What is it?
- The screen a channel opens on (`drawCenter()` in `assets/js/workspace.js`): a card in the channel's colour with the header and tabs, the conversation, the writing box, a side panel for the channel info or a discussion.
- Redrawn on 2026-10-31, its card look on 2026-11-10/11; every feature stayed, a rare one behind More or the menu.

## Which decisions bind it?
- The redraw, the phone rules, who changes the design, the card look and what it left alone: `workspace-channel-screen.md` (`workflow/decisions-made-workspace-5.md`, `-13.md`).
- What the channel menu may hold: `workflow/decisions-made-workspace-2.md` (a key rule). The tour: `workflow/decisions-made-workspace-6.md`. Export: `workflow/decisions-made-workspace-10.md`. When a channel makes a sound: `workflow/decisions-made-workspace-14.md`, built in `workspace-channel-sound.md`.
- Each part's file below holds its own owner lines.

## Which parts are there? (label on screen, code name)
- Header: name with its tags, people, search, Channel info, New task, the tour, the ⋯ menu (`workspace-channel-head.md`). Search in this channel, "Only in #channel", reads its discussions too (`workspace-channel-search-scope.md`).
- Beside the tabs: the channel bar's chips and their panel (Shared outside, While you were away, Pinned message, Waiting for you): `workspace-channel-bar.md`; counts with an empty due date: `workspace-channel-greeting-task-counts.md`.
- Messages: grouped lines, the hover bar (reaction, Reply, discussion, Make a task of it, More), the decision tag, the discussion line, Convert to text (`workspace-channel-messages.md`); a reply's box `reply-box-channel.md`; system lines `channel-event-lines-rule.md`.
- Writing box: one row, Aa for the marks, a phone's tools switch (`workspace-channel-composer.md`).
- Menu groups, Mark as unread, typing line, Make the owner: `channel-comforts.md`.
- Channel info panel, in a discussion's place: Purpose, Status, Members, Add people, Notifications, Time spent (`workspace-channel-panels.md`).
- Tabs: Board (`workspace-channel-board-tab.md`, `-look.md`, `-automations.md`); Decisions, Files as cards (`workspace-channel-panes.md`, `workspace-channel-decisions-tab.md`, `workspace-channel-files-tab.md`); Summary, empty states (`workspace-channel-summary-board-memory.md`).
- The card, its colour wash, pill tabs, the day chip and the send, bounce and slide-in motions: `workspace-channel-identity-motion.md`.
- A channel's icon, set in the channel form (`workspace-channel-icon.md`), and what a template gives it (`workspace-channel-icon-templates.md`).
- Export in the channel menu: Markdown or a print page (`workspace-channel-export.md`).
- Conversation timeline by the tabs: `workspace-channel-timeline.md`.
- Channel group webhook events: `workspace-channel-group-events.md`; tags that wake agents: `channel-item-tags.md`.

## Where is each part?
- Screen code: `assets/js/workspace.js` (`drawCenter()`, `messageNode()`, `composer()`, `draw<Tab>()`); Board `workspace_board_channel.js`, Memory `workspace_memory.js`; styles `backend.src.css`.
- Server: `includes/workspace/` (`briefing.php` catch-up, `channel_export.php`, `channel_icons.php`, `groups.php` events, `threads.php` search scope).
- What every change keeps, a phone's rules, card titles: `workspace-channel-screen.md`. Voice on the screen: `workspace-voice-overview.md`. Mail channels: `mail-compose.md`.

## How is a part added?
- Into the channel menu only the channel's own settings and actions (`channelMenu()`, `tests/workspace_channel_menu_test.php`); onto the hover bar only through `messageActions()`' `tool` number (`tests/workspace_message_bar_test.php`).
- Check it at desktop and 390 px, light and dark, against `workspace-channel-screen.md`; access through `ws_can_read_channel()` and its siblings.
- A new tab or panel part gets its own `workspace-channel-<name>.md`, named in the parts above.
