---
name: direct-messages-first-use
description: Direct messages on first use: the list's "Direct messages are off. Turn on Chat" row, New direct message in a team of one, the person card, the bell's two rows, the "/" words, Turkish "direkt mesaj"
---

## What does the list show while "Chat" is off?
- Workspace on, "Chat" off: for a person who may open Site Settings › Communication, "Direct messages" keeps its head with one row, "Direct messages are off. Turn on Chat", to `welcome.php#settings/contact/pgset-chat` (the Chat card). Anybody else sees no section.
- Data: `ws_side_payload()['direct_door']` = `ws_direct_door(true, ws_direct_on(), ws_direct_switch_url($user))` while `ws_direct_ready()`; drawn by `workspace_side.js` (not in the talks-only list, which is empty while Chat is off).
- The Chat switch's text: "Team members write each other direct messages, and visitors chat on the site when the bubble is on. Off, no chat and no direct message shows anywhere." Site Settings' search finds the card by "direct message" and "direkt mesaj" (its keywords).

## What does New direct message say with nobody else?
- `ws_direct_people` answers `empty` = `ws_direct_picker_empty(count, role, add_user.php)`: "There is nobody else in the team yet." and, for a role under 3 (administrator, designer, manager), the button "Add a user" to Create User. A search without a match keeps "Nobody found.".

## Why did the person card show "A direct message takes messages only."?
- `ws_person_card` is answered in `pg_panel_ws()` before `ws_handle_action()`, which names the action (`ws_action_current()`); unnamed, `ws_direct_refusal()` treated it as an unclassed action. `ws_person_card_action()` now names it first, so the card shows what it shows in a channel.

## What does the bell offer in a direct message?
- "Tell me about every message" and "Never" (`ws_direct_notify_choices()`); a kept `mentions` is marked as every message (`ws_direct_notify_shown()`), as the other person is told of every line. `ws_channel_notify` still takes the three values.

## What does the "/" list say there?
- `ws_direct_present()['command_texts']` = `ws_direct_command_texts()`: search, notify ("all or never", example "/notify never") and help speak of "this conversation". `directCommandRows()` gives the rows `wrap`; `.ws-picker-wrap` puts the description whole on its own lines under the command.

## Which Turkish word?
- "direkt mesaj" everywhere the Workspace says it ("Direkt mesajda yalnızca mesajlaşılır.", "Direkt mesajlar açık değil."); "doğrudan mesaj" is not used.

Tests: `tests/workspace_direct_first_use_test.php`. Related: docs/memory/workspace/direct-messages-screen.md, docs/memory/plans/chat-direct-messages.md
