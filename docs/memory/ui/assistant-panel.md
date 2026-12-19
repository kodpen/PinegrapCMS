---
name: assistant-panel
description: The panel's Assistant column #assistant_panel: when it is drawn, docked/over/covering widths, the kept open state, its parts
module: assistant_panel
---

## What is it?
- Owner (2026-12-14, `workflow/decisions-made-product-233.md`): the panel shows the person's own talk with an assistant (`workspace/assistant-talk-server.md`) in a third column at the screen's right edge, open from screen to screen.
- Frame: `pg_assistant_panel_column()` (`includes/fn/assistant_panel.php`) printed by `output_header()` beside the bell's drawer. Talk and box: `pgAssistantTalk.mount(holder, data, opts)` (`assets/js/pg_assistant_talk.js`); column, toggle, state: `assets/js/pg_assistant_panel.js`. One bundle `pg_assistant.min.js`.

## When is it drawn?
- With the top bar's button `#assistant_toggle` (`pg_assistant_panel_offered()`, `ui/assistant-panel-screen.md`), once the talk's step 11.0.323 has run (`ws_talk_ready()`), for a person whose "May use assistants" is on: `pg_assistant_panel_shown($button, $user)` reads the row `validate_user()` loaded, no query. Before the step the column stays hidden.
- Not in toolbar mode, the Page Design Studio (bar in the menu's drawer) or the Workspace screen (`workspace.php`), where the top bar's button is a link to the talk there (`workspace/assistant-talk-workspace-screen.md`).

## How does it sit on the screen?
- Fixed below the top bar, full height, only the talk scrolls. From 1200 px docked: `body.pg-assistant-open .software-content` gets a right margin of `clamp(18rem, 24vw, 22.5rem)`. 768–1199 px it lies over the page's right edge (22.5rem); below 768 px it covers the screen; a back arrow replaces Close.
- Owner (2026-12-15): a column at every width, never a card or drawer: square corners, no shadow, no gap to the top bar or the screen's edges, one line on its left.
- Open or shut is kept in the session (`$_SESSION['pg_assistant_panel_open']`, `api.php assistant_panel_state`), so the next screen prints it as it was.
- `window.pgAssistantPanel.open(from, fresh)` opens it from elsewhere, as the dashboard's field does (`dashboard-v2-ai-card.md`).

## What are its parts?
- Head: "Assistant", "Open in Workspace", More (New conversation, Compress, Context), Close. Under it the Context row (`ui/assistant-panel-context.md`).
- About line: tag "Asking about", the record's label or the list's line, and a close button that leaves it off the lines sent after. What the screen names: `ui/assistant-panel-screen.md`. The record goes as the line's place (`place_kind`, `place_id`); a list's line is added to the words in brackets.
- Talk: day line ("Today", "Yesterday", a day; with its year when not this year), a place line when the place changes, the person's bubble at the right, the answer as text, a refusal as a quiet line; newest 30 (`WS_TALK_LINES`), "Show earlier" above.
- Lines asked in another place than the panel (each line's `origin`: studio, canvas, workspace, dashboard) are one folded row a run, "Studio · Home page · 6 lines" with a chevron, opened in place (`pgAssistantTalk.rows()`, `opts.here`).
- Box: field "Ask the assistant" (Enter sends, Shift+Enter a new line), "+" ("Add a file": `assistant-writing-box.md`), the assistant's picture and name, the context ring, round Send that is Stop while a request runs; under it "Only you see this · type / for commands". The commands: `ui/assistant-panel-context.md`.

## What leaves the screen?
- What the person typed, the assistant's tag, and at most one of: the tag of the screen's record (PA3), or the screen's name with its named filters in words (PA4).
- Never the screen's HTML, a field's value, a value typed and not saved, the address bar's query, a text typed into a list's search field, a file's content.
- The person sees what goes before it goes: the chip above the field shows it, and its close button takes it off.

## Where are its states, actions, keys and tests?
- `ui/assistant-panel-talk.md`; every part of the talk: `workspace/assistant-talk-overview.md`; `tests/assistant_panel_test.php`, `tests/assistant_panel_screen_test.php`.
