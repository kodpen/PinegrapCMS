---
name: panel-ask-assistant-pa2
description: Plan panel-ask-assistant, step PA2 in detail: the top bar's "Ask the assistant" button, when it is drawn, the drawer's head, talk, field and note, its states in words, the phone
priority: 6
---

## Where is the button?
- In the panel's top bar, a `navbar-nav` list just before the bell (`$output_bell_button`, `includes/fn/output.php`): `<button id="ask_toggle" class="nav-link nav-link-sm no-popover" data-bs-toggle="drawer" data-bs-target="#ask_assistant">`, icon `bi-stars` (the Assistant card's), a `title` and a hidden label "Ask the assistant".
- Drawn when `pg_panel_ask_shown($user)` says yes: `pg_dashboard_workspace_rights()` answers and the site has an assistant switched on (Claude ready, Pinegrap AI on, or a registered agent). Whether this person has a channel to ask in is learned when the drawer opens.
- Not drawn in toolbar mode or in the Page Design Studio. Where the bar's controls sit in the main menu's drawer, it goes with the bell.
- Below 576 px the bar is full (`ui/panel-top-bar-phone.md`): the bar's button is hidden there, as the quick note is, and the account menu gains the item "Ask the assistant", which opens the same drawer.

## How is the drawer put together?
- `<dialog class="drawer drawer-end" id="ask_assistant">` printed beside the bell's drawer, never inside `.navbar` (`ui/notifications-menu.md`), width `min(30rem, 100vw)`, `pg-print-none`. Parts from Design examples: "Drawer", `pg-button-quiet`, the icon button.
- Head: the title "Ask the assistant", the quiet button "New chat" (hidden while the talk is empty), the Close icon button.
- Body: the "Assistant" picker, only when several can be asked ("name · #channel"), then the talk. Only the talk scrolls: the kept talk's last 20 lines, the newest at the foot, each answer with its "Open it" link.
- Foot, always in reach: the field "Your message" with the Send button, and under it the card's one note, which names the channel and says that everybody who reads it sees the talk.
- The chat is drawn by `pgAskTalk.mount()` (PA1) with the card's sentences; the drawer's styles are a section "Ask the assistant" of `backend.src.css`, with no copy of the card's rules.

## How does it get its data?
- On the first `show`, one `api.php` action `ask_assistant_open` (the gate of `pg_dashboard_workspace_rights()`, the token) answers what `pg_dashboard_v2_ai_chat()` gives the card. Nothing is asked before the button is pressed.
- A new source `assets/js/pg_ask_drawer.js` joins the `pg_ask` bundle, loaded with `defer` wherever the button is drawn.

## Which states, in which words?
- Reading: the look's loading line.
- Nobody to ask: the card's sentence "There is no assistant you may ask in a channel you write in." and no field.
- Waiting, late and failed: the card's three sentences (`pg_dashboard_v2_ai_chat()`: `wait`, `late`, `failed`).

## What must not be skipped?
- `panel-ask-assistant-rules.md`, "What may a screen load cost?": the query count of one list screen before and after, in the PR body.
- Answers are polled only while the drawer is open; closing it stops the timer, opening it reads the talk again.
- `shown` puts the focus in the field; Escape and a click outside close it; closing gives the focus back to what opened it.
- The bell, Ctrl+Q, the search and the quick note work as before: `tests/bell_drawer_test.php` and `tests/panel_header_phone_test.php` pass, the second with the button's rule below 576 px.
- A new `tests/panel_ask_test.php`: when the button is drawn and when not, the drawer's markup, the action's gate, the bundle's list.
- `ui/panel-ask-drawer.md` gains the button, the drawer and the action; `ui/panel-top-bar-phone.md` the button's line.

## Screen check?
- At 1440 and 390 px, light and dark: the bar with the button; the drawer empty; a talk with an answer; several assistants; nobody to ask; at 390 px the account menu's item and the drawer at full width.

## Done when?
- Every state is in "Screen check"; the three tests, `check_look.php` and `check_bs6.php --strict` pass.
