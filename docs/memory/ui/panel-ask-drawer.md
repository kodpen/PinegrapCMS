---
name: panel-ask-drawer
description: Asking an assistant from the panel: the chat module pg_ask_talk.js (window.pgAskTalk, bundle pg_ask.min.js) and fn/panel_ask.php, drawn today by the dashboard's Assistant card
module: panel_ask
---

## Where is the chat now?
- Script: `assets/js/pg_ask_talk.js`, its own bundle list `includes/asset_lists/js/pg_ask.txt` (`assets/js/pg_ask.min.js`). It publishes `window.pgAskTalk`: `mount(body, data, hub)` draws the chat box into `body`; `send`, `box`, `messageUrl` are shared with the card's job box; the pure helpers `pack`, `unpack`, `chain`, `ownText` and the numbers `keep`, `lines`, `wait`.
- PHP: `includes/fn/panel_ask.php`, loaded by the card's file `includes/dashboard/v2/cards/ai.php`. It holds `pg_dashboard_v2_ai_channels()`, `_chat_max()`, `_chat_options()`, `_chat()`, `_chat_store()`, `_chat_askable()` and the limit `PG_DASHBOARD_V2_AI_JOB_MAX`. The names kept the card's prefix so no caller or test changed; a rename is not planned.
- Why: PR "The assistant chat as a module of its own" (plan `panel-ask-assistant`, PA1) moved it out of the card so a screen without the dashboard can draw it.

## What must the module keep?
- No `pgDash`: it builds its elements with its own `el()`, so it runs on any panel screen (`tests/panel_ask_test.php`).
- The classes and ids the card's styles in `pg_dash.src.css` read: `pg-dash-ai-talk`, `pg-dash-ai-talk-head`, `pg-dash-ai-chat-form`, `pg-dash-ai-status`, `pg-dash-ai-new`, `#pg_dash_ai_chat`, `#pg_dash_ai_chat_title`.
- The browser key `pg_dashboard_v2_ai_chat_store()` and the shape `pack()` keeps: a talk begun before an update is still shown after it (`dashboard-v2-ai-chat-keep.md`).

## How is it loaded?
- The dashboard (`includes/dashboard/v2/page.php`) prints `pg_ask.min.js` before `pg_dash.min.js`. The card's file sets `pgDash.aiTalk` to the module's helpers only when `window.pgAskTalk` is there: the order and visitor report screens load `pg_dash.min.js` without it and draw no Assistant card.
- The card's Node tests (`tests/dashboard_v2_ai_test.php`) read `pg_ask_talk.js`, then `pg_dash_cards_assistant.js`, in bundle order.
