---
name: direct-messages-screen
description: Direct messages on the Workspace's screens: the list's "Direct messages" and "Site visitors", the row's count, New direct message, ?direct=N and the doors, the talk's head, bar, composer and commands
---

## Where are direct messages in the list?
- `workspace_side.js` draws the people first in "Chats" after Channels, over the tools dock, the assistants under them (`workspace-menu-chats.md`; key `directs`). Data: `ws_side_payload()['directs']` = `ws_direct_side(ws_directs_for())` while `ws_direct_on()`, else null; the sync (`ws_sync`) sends the same, so the channel screen keeps it current (`BOOT.directs`).
- A row: the person's face with the presence dot, the name, the unread count; the open one marked; newest line first; 20 (`WS_DIRECTS_SHOWN`), then "Show all (n)". All / Unread applies. No drag, pin, group or row menu.
- Under "Chats" the section "Site visitors", while a visitor conversation exists: the chat's talks, answered at `workspace.php?chat=N` (`direct-messages-site-visitors.md`).

## How does the Workspace row count?
- Slot 23's badge = `ws_notice_count()` + `ws_direct_unread_count()` (unread lines of the person's direct messages) + the chat's `pg_chat_unread_total()`. The list repaints it with `rowSum()`.
- A team member's own "Chat" row (slot 30) is not drawn while slot 23 is (`$ws_menu_chat_in` in `output_menu()`); `?chat=N` on another page still goes to the chat page when either row is there.

## How is one started?
- The section's "+" and every Message door end at `workspace.php?direct=N`: `ws_direct_open()` finds or makes the talk, then `?channel=N`. An error sentence otherwise.
- "+" on the channel screen opens "New direct message" (`directPicker()`): a search field, the team but the reader (`ws_direct_people`, action of the same name), online first, then away, then the rest, each with role title and presence or last seen. Elsewhere "+" goes to `?view=home&new=direct`.
- `directMessage(userId)` in workspace.js (person card's Message, the person menu, the palette's person) goes to `?direct=N` while `CFG.direct`; else the chat's door.
- The chat's doors: `pg_chat_direct_url()` (chat.php, asks `ws_direct_url_for()` in access.php: direct messages on, whatever the Workspace's switch, both of the team). `conversations.php?with=N` redirects there; `chat_open` answers `direct_url`, which the chat page follows, so its "New conversation" leads there for a person of the team.

## What does the talk show?
- `drawCenter()` hands a channel with `direct` (`ws_channel_detail()['direct']` = `ws_direct_present()`: person with `last_seen`, `gone`, `read_only`, `commands`) to `drawDirect()`.
- Head: way back on a phone (the arrow alone below 768 px, named by `aria-label`), face and name (a press opens the person card; `ws_person_card` is classed `message`), "Online" or "Last seen: …" in the chat's words, search, the call buttons while it can be written in, "…" with Notifications only. No tags, people, tabs, share mark or info.
- Lines as a channel's. Bar (`directActions()`): the reaction and Reply; More: Copy text, Edit and Delete on one's own (`tests/workspace_message_bar_test.php`).
- Composer: "Message {name}"; `@` offers nobody; `/` offers `ws_direct_commands()` only (search, notify, help, each a `message` action). `ws_command_offered()` and `ws_command_run()` refuse any other command and every application command in a direct message: "A direct message takes messages only."
- Empty: "This is the start of your direct messages with {name}." Other person out of the team: "{name} is no longer in the team. The talk can still be read." in the composer's place.

- With the Workspace off: `direct-messages-workspace-off.md` (the "Chat" row, the talks-only list, the card).
- Chat off, a team of one, the bell's two rows, the `/` words: `direct-messages-first-use.md`.

Tests: `tests/workspace_direct_screen_test.php`. Related: docs/memory/workspace/direct-messages.md, docs/memory/workspace/workspace-menu-list.md, docs/memory/ui/chat-page.md
