---
name: direct-messages-workspace-off
description: Direct messages with the Workspace off: the talk actions let through, the screen gate, slot 23's "Chat" form, the talks-only list and its "Workspace" card, where its close is kept
---

## What opens with the Workspace off?
- While direct messages are on (`ws_direct_on()`: the kind and `pg_chat_enabled()`), a team member's frame holds talks only (`ws_talks_only()`). Owner (2026-11-29, the architect's window): the chat always opens in the Workspace's frame (`ui/chat-entry-drawing.md`, boards S2, S4).
- `workspace.php` passes `ws_screen_gate($user, false, false, true)`. With the Workspace off it opens only a direct message (`?channel=N` of kind `direct`, with `?message=N`), `?direct=N`, `?new=direct` and a chat talk (`?chat`, `?chat_with`) (`ws_talks_address_allowed()`); any other channel, a view, a panel or a tool by address gets "The workspace is not switched on." No first channel is made, no tour plays; the title and heading read "Chat".
- With nothing chosen the centre says "Choose a conversation or start one." (`showHome()` with `CFG.talks`); no Today.
- Every other Workspace screen keeps `ws_screen_gate($user)`.

## Which actions answer?
- `ws_talk_actions_without_workspace()` (pure, direct.php): `ws_bootstrap`, `ws_sync`, `ws_tick`, `ws_side`, `ws_direct_people` (`ws_talk_actions_without_channel()`) and every action `ws_direct_action_classes()` classes `message` but `ws_forward` and `ws_palette`, which reach past the talk.
- `ws_action_switch_allows(…, $talks_on)` lets one through when it names a channel, a message or a call, or is one of the five. `ws_handle_action()` then asks `ws_talk_request_refusal()`: the channel named (by `channel_id`, a message's or a call's) must be a direct message. An action the Flows screen or Incoming e-mail sends keeps their gates.
- `ws_person_card_action()` opens a card with the Workspace off only from a talk's head (the same refusal).
- `ws_sync` sends no channel, discussion, group, count, tasks due or scheduled run then; `ws_bootstrap` already sent none. `ws_tick` runs only the flows' pass, as before.
- The chat's doors (`ws_direct_url_for()`) lead a talk of two team members to their direct message whatever the switch, so turning the Workspace on finds the same talks.

## How does the main menu draw it?
- Slot 23 in its "Chat" form (`output_menu()`, when `CHAT_ENABLED`, the person of the team, the Workspace off and `ws_direct_on()`): icon `chat`, title "Chat", count = `ws_direct_unread_count()` + `pg_chat_unread_total()`, the same panel. The chat's own row (slot 30) is then left out (`$ws_menu_chat_in`): only an account outside the team gets it.
- Its list is `ws_side_talks_payload()` (`talks: true`, empty nav and channels, `directs`, `chat`, `card`), printed with the page on `workspace.php` only.

## What does the talks-only list show?
- `workspace_side.js` with `talks`: the panel's head "Chat" with no gear or new channel; a search field filtering the direct messages by name ("Search a person or a conversation", "Nobody found."); "Chats" with its "+" (`?new=direct` off the screen): the people, then AI Chat for staff; "Site visitors" while a visitor conversation exists. No All / Unread, Today, channels, discussions or tools dock.
- At its foot the card: "Workspace", "Turn on the Workspace to reach more: channels, tasks, notes, flows.", the button "Turn on the Workspace" and Close.
- The button goes to Site Settings › Features › Modules and shows only for a person who may open that category (`pg_settings_may_open('features', $user)`, `ws_talks_card()`). Architect (2026-11-29).
- Close posts `tour_seen` with `chat_workspace_card.1` (`WS_TALKS_CARD_KEY`): kept in `user.tours_seen`, where the panel keeps a person's closed hint cards (`ui/launch-journey-first-week-path.md`); the card is not sent again.

Tests: `tests/workspace_direct_off_test.php`. Related: docs/memory/workspace/direct-messages-screen.md, docs/memory/workspace/mail-workspace-off.md
