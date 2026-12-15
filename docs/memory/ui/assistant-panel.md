---
name: assistant-panel
description: The panel's Assistant column #assistant_panel: when it is drawn, docked/over/covering widths, the kept open state, its parts
module: assistant_panel
---

## What is it?
- Owner (2026-12-14, `workflow/decisions-made-product-233.md`): the panel shows the person's own talk with an assistant (`workspace/assistant-talk-server.md`) in a third column at the screen's right edge, open from screen to screen. It replaces the drawer `#ask_assistant`, which nothing opens any more (its code goes later).
- Frame: `pg_assistant_panel_column()` (`includes/fn/assistant_panel.php`), printed by `output_header()` where the drawer was. Talk and box: `pgAssistantTalk.mount(holder, data, opts)` (`assets/js/pg_assistant_talk.js`); column, toggle, state: `assets/js/pg_assistant_panel.js`. One bundle `pg_assistant.min.js`.

## When is it drawn?
- With the top bar's button `#ask_toggle` (`pg_panel_ask_shown()`, `ui/panel-ask-top-bar.md`), once the talk's step 11.0.323 has run (`ws_talk_ready()`), for a person whose "May use assistants" is on: `pg_assistant_panel_shown($button, $user)` asks `ws_user_may_use_assistants()`, the one answer every place asks. Before the step nothing more is asked and the column stays hidden (`tests/assistant_panel_test.php`).
- A screen load asks at most the right's one cached query; the talk is read only by the actions.
- Not in toolbar mode, the Page Design Studio (bar in the menu's drawer) or the Workspace screen (`workspace.php`: no button there until the talk is opened in the Workspace).

## How does it sit on the screen?
- Fixed below the top bar, full height, only the talk scrolls. From 1200 px docked: `body.pg-assistant-open .software-content` gets a right margin of `clamp(18rem, 24vw, 22.5rem)`; a wide table scrolls in its own holder, never the page (checked at 1280 px: Orders, Products, dashboard). 768–1199 px the same column (22.5rem) stays on top of the page's right edge. Below 768 px it covers the screen, a back arrow replaces Close.
- Owner (2026-12-15): a column at every width, never a card or drawer: square corners, no shadow, no gap to the top bar or the screen's edges, one line on its left.
- Open or shut is kept in the session (`$_SESSION['pg_assistant_panel_open']`) by `api.php assistant_panel_state`; the header prints the column without `hidden` and the body class, so the next screen does not slide it in.
- The button is a toggle (`aria-pressed`, `data-pg-assistant-toggle`); below 576 px the account menu's item `[data-pg-assistant-open]` opens it.

## What are its parts?
- Head: "Assistant", "Open in Workspace" (link to `workspace.php` for now), an empty `.pg-assistant-more` slot for the More menu, Close.
- About line: tag "Asking about" (not "About", whose Turkish is a site's "About us"), the record's label or the list's line, and a close button that leaves it off the lines sent after. The record goes as the line's place (`place_kind`, `place_id`); a list's line is added to the words in brackets, as the drawer did.
- Talk: day line ("Today", "Yesterday", a day), a place line when the place changes, the person's bubble at the right, the answer as text, a refusal as a quiet line; newest 30 (`WS_TALK_LINES`), "Show earlier" above.
- Lines asked in another place than the panel (each line's `origin`: studio, canvas, workspace, dashboard) are one folded row a run, "Studio · Home page · 6 lines" with a chevron, opened in place; a line with no place stays with its run; a new day starts a new row (`pgAssistantTalk.rows()`, `opts.here`).
- Box: field "Ask the assistant" (Enter sends, Shift+Enter a new line), "+" ("Add a file": one file shown above the field until sent, with the line, through `assistant_talk_attach`), the assistant's picture and name, a ring slot, round Send that is Stop while a request runs; under it "Only you see this · type / for commands". Lines go as text: no / command runs yet.

## Where are its states, actions and keys?
- `ui/assistant-panel-talk.md`.

## Tests?
- `tests/assistant_panel_test.php`, `tests/panel_ask_test.php`.
