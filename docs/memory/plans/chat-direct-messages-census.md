---
name: chat-direct-messages-census
description: Census (2026-11-29) for plan chat-direct-messages: what the chat tables hold of team talks, who may talk today, the chat's doors, and what the Workspace already has for a talk of two
---

## What do the chat tables hold?
- `chat_conversations` (2026.4.2): `channel` `backend` or `site`, `status` open or closed, `initiator_user_id`, `target_user_id`, each side's read cursor, last seen and typing time. `chat_messages`: `sender_kind` user, visitor or system, `body`, one attachment (`attachment_file_id`, kind image, file or audio, its name).
- `backend` is every talk between two panel accounts, not only the team's. `pg_chat_can_pair()`: one side is staff (role 0 to 2), or both are basic users holding the Workspace right while the Workspace is on. So a `backend` row may be staff with an account outside the team.
- Only its two sides read a `backend` talk; an administrator reads none, but may open its files (`platform/chat-attachment-access.md`). The higher rank closes or deletes it (`pg_chat_can_manage()`). A pair has one open row and any number of closed ones.
- `site` rows are a visitor's or a member's talk with the operator; the Privacy centre's "Site chats" rule picks only them.

## Where does the chat show and open today?
- `pg_chat_launcher_html()` prints `#pg-chat-root` on every panel page (`includes/fn/output.php`) and in the visual designer (`includes/designer_screen.php`). `assets/js/chat_backend.src.js` draws the launcher and the window: the tabs Conversations and Users, the talk, attachments, voice, emoji, "AI Chat" for staff, "Make a support request".
- Doors: `window.pgChatOpenWith(userId)` and `window.pgChatOpenConversation(id)`, called by the old dashboard's card (`widget_4.php`), the Workspace's person card and palette, incoming e-mail's source link, the designer's avatars, and `?chat=N` on any page (`backend.src.js`).
- Actions: `chat_*` of `pg_chat_handle_backend_action()`. Unread is asked every 60 s, the lists every 15 s, an open talk every 5 s.

## What does the Workspace have for a talk of two?
- `ws_channels.kind` is an ENUM widened three times (`guest`, `thread`, `mailbox`), each by `install_modify_column()` when the value is missing. A talk of two needs one more value and nothing else: the pair is found through `ws_channel_members`, the read cursor and the notify choice are that table's, an inbox line's kind is a VARCHAR.
- The closest precedent is a mailbox's room (`workspace/mail-room.md`): a kind that is no place among the channels, with `tests/workspace_mail_room_hidden_test.php` classing every reader of `ws_channels`. About forty queries name a kind.
- The team is `ws_rights()['member']`: staff not taken out by `ws_profiles.excluded`, and a basic user holding `manage_workspace`. It asks `ws_ready()`, not the switch.
- With the Workspace off two parts answer already, Flows and incoming e-mail: `ws_screen_gate()` takes a flag for each and `ws_action_switch_allows()` a list of actions for each (`ws_flow_actions_without_workspace()`, `ws_mail_actions_without_workspace()`). Talks are the third.
- A channel's files are gated in `get_file.php` by the channel's kind and membership; an inspection opens only a `private` channel (`ws_can_audit_channel()`).
- The main menu's Workspace row is slot 23 of `output_menu()`; its list is `workspace_side.js` on `ws_side_payload()`, printed only for a team member (`workspace/workspace-menu-list.md`).

## What does not carry over, and why?
- Architect (2026-11-29): Close and Delete conversation by rank stay the chat's. A direct message is not closed or deleted whole; each person deletes their own lines, as in a channel. The owner asked for direct messages "as in Slack" (message 15991).
- The typing line: the Workspace's channel view has none and none is added.
- "AI Chat" (staff's search of the help pages, `ui/chat-window-close-delete-ai.md`) is no direct message; it stays the chat's row.

Related: docs/memory/plans/chat-direct-messages.md, docs/memory/ui/chat-entry-drawing.md, docs/memory/workspace/mail-room.md
