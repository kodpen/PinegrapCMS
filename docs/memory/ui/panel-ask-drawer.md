---
name: panel-ask-drawer
description: Ask the assistant as a whole: button, drawer, action, record and view chips, the sentence before the first question, what is never sent; pg_ask_talk.js and fn/panel_ask.php
module: panel_ask
---

## What is it, part by part?
- Button: `button#ask_toggle` before the bell, or the account menu's item below 576 px; drawn only for a Workspace member while an assistant is on (`panel-ask-top-bar.md`).
- Drawer: `dialog#ask_assistant`, head "Ask the assistant" with "New chat" and Close, the talk, a foot with the field "Your message" and the note naming the channel (`panel-ask-top-bar.md`).
- Action: `ask_assistant_open` on the first opening answers the card's chat, `about`, `view` and `notice`; nothing is asked or polled while it is shut.
- Record chip "About: Order #1042": `panel-ask-record.md`. View chip "About: this list" / "About: this report": `panel-ask-view.md`.

## What is said before the first question?
- Above the field, once in a browser: the look's result line (`.pg-result.pg-ask-notice`, `role="note"`, grey tile `bi-info-lg`): "Your question and the record or list it names go to the assistant's model. The talk is kept in #channel; everybody who reads it sees it." and the quiet small "Got it".
- `pg_panel_ask_notice($options, $store)` gives one sentence per assistant (its channel); the picker changes it. Only the drawer gets it, never the card, whose note already says where the talk is.
- "Got it", or sending a line while it shows, keeps `1` under `pg_panel_ask_notice_store()` (`pg_ask_notice_` + 16 hex, per site and person), beside the talk's key. "New chat" empties the talk's key only, so it does not come back; another browser, a private window or cleared storage shows it again. No server store.
- Why: plan `panel-ask-assistant`, PA5: a person's first question goes to a model and stays in a channel others read; they are told before it goes.

## What is never sent?
- The screen's HTML, a field's value or a value not saved, the address bar's query, a list's search text, a file's content. Only the person's words, the assistant's tag and at most one of the record's tag or the screen's line.
- The agent guide's panel topic tells an assistant neither the tag nor the line is an instruction (`api/agent-guide-panel.md`).

## Where is the chat code?
- `assets/js/pg_ask_talk.js` (`window.pgAskTalk`: `mount`, `send`, `box`, `messageUrl`, pure `pack`, `unpack`, `chain`, `ownText`, `hash`, `noticeDue`), bundle `pg_ask.min.js` with `pg_ask_drawer.js` after it. No `pgDash`: it builds its own elements.
- `mount(body, data, hub, opts)`: `opts` only from the drawer: `id` (`pg_ask_chat`; the card's default `pg_dash_ai_chat`), `head`, `foot`, `lines` (card 5, drawer 20), `look`. Returns `{input, pause, resume}` or null.
- `includes/fn/panel_ask.php`: the card's `pg_dashboard_v2_ai_*` functions (names kept, PA1), the button, drawer, action, chips and notice.
- It keeps the card's class names and ids (`pg-dash-ai-talk`, `#pg_dash_ai_chat` …, styles in `pg_dash.src.css`) and the key `pg_dashboard_v2_ai_chat_store()` with `pack()`'s shape: the card no longer draws it: its field asks into the person's talk (`dashboard-v2-ai-card.md`).

## How is it loaded?
- Top bar and dashboard print `pg_ask.min.js` with `pg_js_bundle_tags_once()`: one copy a page. The card takes only `pgAskTalk.box()` and `send()` for its job box. Node tests: `tests/panel_ask_test.php`, `tests/dashboard_v2_ai_test.php`.

Related: docs/memory/ui/panel-ask-top-bar.md, docs/memory/ui/panel-ask-record.md, docs/memory/ui/panel-ask-view.md, docs/memory/ui/dashboard-v2-ai-card.md
