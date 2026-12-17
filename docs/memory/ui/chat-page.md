---
name: chat-page
description: The panel chat's own page (conversations.php, #12558): no launcher, the main menu's "Chat" row (slot 30) and its count, the list and the talk, the doors
---

## Where is the chat in the panel?
- On its own page, `conversations.php`, for an account outside the team (a person of the team is sent to the Workspace frame, `workspace/direct-messages-site-visitors.md`) while "Chat" is on (`pg_chat_enabled()`); off, it answers "Chat is not available right now." like the actions. `pg_chat_render_page()` in `chat.php` prints the root, its inline styles, the config and `chat_backend.<suffix>.js`.
- Nothing of the chat floats over a panel page or the visual designer: `pg_chat_launcher_html()` and the window are gone, and so are the rules that kept clear of the launcher (`--pg-chat-clearance`, the designer's `body.design #pg-chat-root` rules). Issue #12515: the launcher lay on the Save buttons.
- The site's own balloon (`#pg-chat-site`), the "Chat on the site" switch and every `chat_*` action are unchanged.

## What does the page show?
- `#pg-chat-root.ws-app.pg-chat-page`: the Workspace frame's box with two parts, the list column (`.pg-chat-list`) and the talk (`.pg-chat-talk`), down to the window's bottom (the foot is hidden).
- The list: head "Chat", the bell (sound) and a round "+" (New conversation: the people list with presence, a back arrow); the field "Search a person or a conversation" filters the drawn rows; groups "Direct messages" (`channel` backend) and "Site visitors" (site); staff's "AI Chat" last.
- The talk (lines in a Workspace channel's classes, as in the frame: `PGChat.mount` with `both`): head with Close, Delete conversation, Make a support request by the old rules; lines, typing line, composer). Nothing chosen: "Choose a conversation or start one."
- Below 576 px one part fills the screen: `.pg-chat-talking` on the root shows the talk, whose back arrow (`.pg-chat-back`, a phone's only) returns to the list.
- The list refreshes every 15 s, also beside an open talk; an open talk polls every 5 s.

## Where is the "Chat" row, and how does its count move?
- Slot 30 of `output_menu()`, built by `pg_chat_menu_row()` (includes/fn/output.php), drawn right under the Workspace's row (`pg_menu_categories()`: 0, 26, 31, 23, 30, 24, 27, 28), lit on `conversations.php`. Icon `chat` in `pg_menu_icon()`.
- Its count is `pg_chat_unread_total()` at page load. `backend.src.js` asks `chat_unread_check` every 60 s on other pages; `window.pgChatUnread(count)` redraws the row's pill, the title's "(n)" and, below 576 px, a dot on `#menu_mode_toggle` (`.pg-chat-unread`). On the page the list's answer feeds it.
- A team member gets no row while slot 23 is drawn: its list's "Site visitors" holds the talks and its count the chat's (`workspace/direct-messages-site-visitors.md`).

## Where do the doors lead?
- `window.pgChatOpenWith(userId)` and `window.pgChatOpenConversation(id)` are defined in `backend.src.js` (`pg_chat_doors_init()`): they go to `conversations.php?with=N` / `?chat=N`, in a new tab from the visual designer (`window.StyleDesigner`) or an open Artifact Canvas (`.pgie`). On the page `chat_backend.src.js` redefines them to open the talk in place. Callers are unchanged.
- A person of the team, while direct messages are on: `?with=N` and `chat_open` lead to their direct message (`pg_chat_direct_url()`), so the page's "New conversation" does too.
- `?chat=N` on another page (an old banner address) goes to the page at once (with row 30 or 23 drawn); the push banners (`pg_chat_unread_for_push()`) carry `conversations.php?chat=N`.
- The tour of the frame's chat step points at `#menu_item_30`.

## What is left for later?
- `view_folders.php` still adds `has-chat-launcher` when `#pg-chat-root` exists (never there now); left while #12485 held the file.
- `chat_backend.min.js` is a `pg_js_bundles()` bundle; the landing builds it (`core/js-bundles.md`).

Tests: `tests/chat_page_test.php`. Related: docs/memory/ui/chat-entry-drawing.md, docs/memory/workspace/direct-messages-site-visitors.md
