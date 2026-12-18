---
name: direct-messages-site-visitors
description: The chat's talks in the Workspace frame: the list's "Site visitors", the talk at workspace.php?chat=N, PGChat.mount's parts, "Other accounts", the page only outside the team, the phone dot
---

## Which mount does a person get?
- `pg_chat_viewer_mount()` (chat.php) = `pg_chat_mount_for(member, WORKSPACE_ENABLED, ws_direct_on())`: `'frame'` for a person of the team whose menu draws slot 23, else `'page'` (`conversations.php` and the "Chat" row, slot 30).
- `conversations.php` sends a person of the frame on with `pg_chat_frame_url()`: `?chat=N` to `workspace.php?chat=N`, `?with=N` to `?chat_with=N` (after the direct message's door), else `workspace.php`.

## How does the chat's script mount?
- `window.PGChat.mount({root, parts, config, frame})` in `chat_backend.src.js`: `both` on the chat page (which then defines the doors), `list` in "Site visitors", `talk` in the channel view's place. A mount whose root left the page stops its timers.
- `pg_chat_page_config()`, `pg_chat_page_styles()` and `pg_chat_script_url()` serve both; `pg_chat_frame_assets()` prints the rules, the config and the script on `workspace.php`, ahead of the screen's.
- The lines take a Workspace channel's classes in both mounts: `.ws-msg` with face, name and time, `.ws-msg-body.pg-chat-text`; one author's lines within five minutes grouped; ticks beside the time on `--pg-fg-2` / `--pg-primary-fg-emphasis`; a closing note `.ws-msg-system`. No bubbles.

## What does "Site visitors" hold?
- A section of the list under "Chats" (`workspace_side.js`, key `visitors`, closable), Workspace on or off, while `ws_side_chat()` is not null (`pg_chat_enabled()`): it carries `url`, `unread`, `script`, `config`.
- Shown only while the person has a conversation: the mount's `frame.rows(n)` says how many it lists (`state.chatTalks`); before it has, an unread count above 0 shows it. With none the section stays in the list `hidden`, so its mount keeps counting.
- Its rows are drawn by the chat's script (loaded once from `chat.script`): the person's chat conversations (a visitor's, a member's, an account's outside the team), newest first, each `a.ws-channel-link` to `workspace.php?chat=N`. The list mounts it with `frame.ai = false`: staff's "AI Chat" (`?chat=ai`) is the last row of the assistants in "Chats" (`workspace-menu-chats.md`). The talks-only search filters them.
- An open, unread conversation of the person's own counts 1, as `pg_chat_unread_total()` counts it; the section's head shows that total. The rows stay in the list while it is shut, so the 15 s count goes on; a changed count moves slot 23's sum (`rowSum()`).

## Where is the talk answered?
- `workspace.php?chat=N`, `?chat=ai`, `?chat_with=N` (`ws_chat_talk_asked()`; allowed with the Workspace off by `ws_talks_address_allowed()`): `showChat()` in workspace.js mounts the talk in `#pg-chat-root.pg-chat-frame`. Its head keeps Close, Delete conversation and Make a support request by the chat's rules; leaving, closing or deleting goes back to the screen.

## What does New direct message add?
- For staff (`ws_direct_others_offered()`: role 2 or above it, chat on), `ws_direct_people` answers `others` (`ws_direct_others()`, from `pg_chat_online_users()`): the picker shows "The team" and "Other accounts"; choosing an account opens `workspace.php?chat_with=N`.

## What does a phone show?
- Slot 23's "Chat" form carries `data-pg-chat-dot`: below 576 px a dot on the menu button while its count is above 0 (`.pg-chat-unread`), set at load by `backend.src.js`, moved by the list's `paintRowBadge()` (board S4).

Tests: `tests/chat_frame_mount_test.php`. Related: docs/memory/workspace/direct-messages-screen.md, docs/memory/ui/chat-page.md, docs/memory/ui/chat-entry-drawing.md
