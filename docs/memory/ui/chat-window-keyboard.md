---
name: chat-window-keyboard
description: The panel chat page (chat_backend.src.js) from the keyboard: rows as buttons, focus back to the row after a talk, Escape for the emoji palette, focus kept across the 15 s list refresh
---

## How do the list rows open from the keyboard?
- `activatable(node, key, handler)` gives a `div.pg-chat-row` `role="button"`, `tabindex="0"`, a `data-pg-chat-key` and Enter/Space beside the click. Keys: `user:<id>`, `conversation:<id>`, `ai`; the list head's buttons `new` (New conversation), `back` (from the people list) and `sound`, and the search field `search`.
- The rows had only a click listener: a keyboard user could reach the list but not open a conversation.
- `#pg-chat-root .pg-chat-row:focus-visible` in `chat.php` draws the ring on `--pg-focus-ring-*` (`panel-focus-ring.md`).
- In the Workspace frame's "Site visitors" the rows are links (`a.ws-channel-link`, `workspace/direct-messages-site-visitors.md`), reached and opened as a channel's.

## Where does focus go?
- The page holds no window to open or close (#12558, `chat-page.md`). Escape in the talk closes an open emoji palette and nothing else.
- Back from a conversation or the AI Chat (the phone's back arrow, Close, Delete) focuses that row once the list arrives, else the search field.
- Nothing traps Tab: on a phone the list and the talk take the screen in turn, and the page scrolls as any other.

## Why does the 15 s refresh not lose focus?
- `refreshLists()` used to call `renderListView(null)` on every tick, which emptied the panel to "Loading…" and rebuilt header and rows. Now a tick keeps the drawn list (`state.listBody`) and redraws only the rows, then focuses the control with the key that had focus. Only a first draw or a switch to or from the people list rebuilds the head, and it restores the focused key too. The list goes on refreshing while a talk is open beside it.

## How is an open conversation read and scrolled?
- `openConversationView()` makes `.pg-chat-body` `role=log`, `tabindex=0`, `aria-label` = `STR.messages` (`lang('Messages')` in `pg_chat_panel_strings()`), with `aria-live=off`. `appendMessages()` switches it to `polite` 1 s after the first fill, so the opened history is not read out but later messages are. `#pg-chat-root .pg-chat-body:focus-visible` draws an inset ring on `--pg-focus-ring-*`.
- Before, the box had no name, no role and no tabindex: Safari could not reach it, the arrow keys could not scroll earlier messages and new ones were silent (`tests/scroll_regions_tour_chat_test.php`).

## How is the .min file made?
- `chat_backend.min.js` is a `pg_js_bundles()` bundle of `chat_backend.src.js` since #12558: a PR edits the source only and the landing builds the file (`core/js-bundles.md`). It was rebuilt by hand before.

PR #2751. Test: `tests/chat_backend_keyboard_test.php`. Checked in headless Chromium on a stub page with a mocked API, light and dark.
