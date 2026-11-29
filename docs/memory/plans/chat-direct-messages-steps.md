---
name: chat-direct-messages-steps
description: Plan chat-direct-messages, CD1: the chat's launcher and window leave the panel; the chat page (list and talk), the main menu's "Chat" row and count, the two doors, tests, screen check
---

## Where is the plan?
- `chat-direct-messages.md`; the code today: `chat-direct-messages-census.md`; boards S1, S2 and S4 of `ui/chat-entry-drawing.md`.

## CD1: what goes?
- The launcher and the window: `pg_chat_launcher_html()` is printed nowhere (`includes/fn/output.php`, `includes/designer_screen.php`), `chat_backend.min.js` loads on no other page, and the rules that kept clear of the launcher go (`--pg-chat-clearance` of `ui/save-bar-chat-launcher.md`, the designer's `body.design` rules).
- Nothing of what the window does goes: every action of `pg_chat_handle_backend_action()` and every part of a talk stays.

## CD1: what is the page?
- A root screen file of its own (the worker names it; `chat.php` stays the functions' file), for any signed-in panel account while "Chat" is on; else the sentence the actions give today.
- Two parts, built from the Workspace frame's classes with the chat's own data and script; no Workspace script or action is loaded.
- The list column: the head "Chat" with a round "+" ("New conversation": the people of today's Users tab with their presence); the field "Search a person or a conversation", which filters the rows; the conversations in two groups by their `channel`, "Direct messages" (`backend`) and "Site visitors" (`site`), a row as today's (avatar, name, last words, unread count, the closed tag); for staff "AI Chat" as the last row.
- The talk: today's conversation view in the page's main part: its head (name, presence or last seen, Close, Delete conversation and Make a support request by today's rules), the lines, the typing line, the composer (emoji, a file, voice). With no talk chosen: "Choose a conversation or start one."
- Phone: the list full screen, then the talk full screen with a back arrow (S4). The send button and every Save button are free of anything floating.

## CD1: the row, the count and the doors
- A main menu row "Chat" with the chat icon and the unread count, directly under the Workspace's row (in its place while the Workspace is off), for any panel account while "Chat" is on. It opens the page.
- The count is `pg_chat_unread_total()` at page load, asked again by `chat_unread_check` every 60 s from a few lines of `backend.src.js`; the page title keeps "(n)". On a phone the menu button carries a dot while the count is above zero.
- `window.pgChatOpenWith(userId)` and `window.pgChatOpenConversation(id)` stay, defined in `backend.src.js`: they go to the page with `?with=N` and `?chat=N`. `?chat=N` on another page goes there at once. In the visual designer and the Artifact Canvas editor they open a new tab. No caller is changed.
- The bell's chat lines (`includes/panel/notifications.php`) lead to the page.

## CD1: tests and screen check
- Tests: the launcher printed nowhere; the row's gate and count; the doors' addresses; `tests/look_page_widths_test.php` without the clearance rule; the chat's own tests pass unchanged.
- Sandbox, 1,440 and 390 px, light and dark: an edit screen's Save free (S1's fault); the page with a staff talk and a visitor's talk; a file sent; Close; the phone's list, talk and back; a door from the dashboard and from the designer.
- Translations with `tools/tr_add.php`: "Sohbet", "Direkt mesajlar", "Site ziyaretçileri", "Kişi ya da konuşma ara".

## CD1: memory
- Corrected to the page: `ui/chat-window-keyboard.md`, `ui/chat-window-contrast.md`, `ui/chat-window-send-and-unread.md`, `ui/chat-window-close-delete-ai.md`, the bubble part of `designer/designer-collab-view-mode.md`. `ui/save-bar-chat-launcher.md` is deleted. In `ui/chat-entry-drawing.md` "What waits?" names this plan.
- The PR body carries `Fixes #12515`.

Related: docs/memory/plans/chat-direct-messages.md, docs/memory/plans/chat-direct-messages-steps-2.md
