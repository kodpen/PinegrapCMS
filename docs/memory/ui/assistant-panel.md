---
name: assistant-panel
description: The panel's Assistant column #assistant_panel: when it is drawn, docked/over/covering widths, the kept open state, its parts
module: assistant_panel
---

## What is it?
- Owner (2026-12-14, `workflow/decisions-made-product-233.md`): the panel shows the person's own talk with an assistant (`workspace/assistant-talk-server.md`) in a third column at the screen's right edge, open from screen to screen.
- Frame: `pg_assistant_panel_column()` (`includes/fn/assistant_panel.php`) printed by `output_header()` beside the bell's drawer. Talk and box: `pgAssistantTalk.mount(holder, data, opts)` (`pg_assistant_talk.js`); column, toggle, state: `pg_assistant_panel.js`. One bundle `pg_assistant.min.js`.

## When is it drawn?
- With the top bar's button `#assistant_toggle` (`pg_assistant_panel_offered()`, `assistant-panel-screen.md`), once the talk's step 11.0.323 has run (`ws_talk_ready()`), for a person whose "May use assistants" is on: `pg_assistant_panel_shown($button, $user)` reads the row `validate_user()` loaded, no query. Before the step the column stays hidden.
- Not in toolbar mode or the Page Design Studio (bar in the menu's drawer). On the Workspace: `workspace/assistant-talk-workspace-screen.md`.

## How does it sit on the screen?
- Fixed below the top bar, full height; only the talk scrolls. From 1200 px docked: `body.pg-assistant-open .software-content` gets a right margin of `clamp(18rem, 24vw, 22.5rem)`. 768–1199 px it lies over the page's right edge (22.5rem); below 768 px it covers the screen; a back arrow replaces Close.
- Owner (2026-12-15): a column at every width, never a card or drawer: square corners, no shadow, no gap to the top bar or screen edges, one line on its left.
- Open or shut is kept in the session (`$_SESSION['pg_assistant_panel_open']`, `api.php assistant_panel_state`), so the next screen prints it as it was.
- `window.pgAssistantPanel.open(from, fresh, key)` opens it from elsewhere, on `key`'s talk, as the dashboard's field does (`dashboard-v2-ai-card.md`).

## What are its parts?
- Head: "Assistant", "Watch my screen", Conversations (`assistant-conversations-list.md`), More, Close. Under it the Context row (`assistant-panel-context.md`).
- About line: tag "Asking about", the record's label or the list's line, a close button that leaves it off the lines sent after (`assistant-panel-about-strip.md`, `assistant-panel-screen.md`). The record goes as the line's place (`place_kind`, `place_id`); a list's line is added to the words in brackets.
- Talk: day line ("Today", "Yesterday", a day; with its year when not this year), a place line when the place changes, the person's bubble at the right, the answer as text, a refusal quiet; newest 30 (`WS_TALK_LINES`), "Show earlier" above.
- Lines asked in another place than the panel (its `origin`; the Workspace and the dashboard card are the panel's, #24403: a question from the card stood folded in the column it had opened) are one folded row a run, "Studio · Home page · 6 lines" with a chevron, opened in place (`pgAssistantTalk.rows()`, `opts.here`). A note's or task's line stands on its own (#22812).
- Box: field "Ask the assistant" (Enter sends, Shift+Enter breaks), "+" ("Add a file": `assistant-writing-box.md`), the assistant's picture and name, the context ring, round Send, Stop beside it while a request runs (Claude: instead); under it "Only you see this · type / for commands". The commands: `assistant-panel-context.md`.

## What leaves the screen?
- What the person typed, the assistant's tag, and at most one of: the tag of the screen's record (PA3), or the screen's name with its named filters in words (PA4).
- Never the screen's HTML, a field's value, an unsaved value, the address bar's query, a list's search text, a file's content, unless "Watch my screen" is on (`workspace/assistant-screen-view.md`).
- The person sees what goes before it goes: the chip above the field shows it; its close button takes it off.

## Where are its states, actions, keys and tests?
- `assistant-panel-talk.md`; every part of the talk: `workspace/assistant-talk-overview.md`; `tests/assistant_panel_test.php`, `tests/assistant_panel_screen_test.php`.
