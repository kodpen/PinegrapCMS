---
name: panel-ask-assistant-pa1
description: Plan panel-ask-assistant, step PA1 in detail: the dashboard card's chat moves into a script and a function module of its own, with no change on the screen, so the drawer can use it
priority: 6
---

## What is built?
- Nothing a person sees. The chat of the dashboard's Assistant card becomes a part two places can draw: the card today, the drawer in PA2.
- It is a step of its own because it moves about 500 lines: with the drawer in the same PR nobody could read the change.

## What moves in the script?
- Out of `assets/js/pg_dash_cards_assistant.js`, into a new `assets/js/pg_ask_talk.js`: the chat (`chat()`), its pure helpers (`talkPack`, `talkUnpack`, `talkChain`, `talkOwnText`, `positive`, `plain`), the browser store (`storeRead`, `storeWrite`), and what the chat shares with the job box (`send`, `box`, `messageUrl`).
- The new file publishes `window.pgAskTalk`: `mount(body, data, hub)` draws the chat into `body` as `chat()` does today, and the helpers under the names `pgDash.aiTalk` has (`pack`, `unpack`, `chain`, `ownText`, `keep`, `lines`, `wait`). `pgDash.aiTalk` stays, pointing at them.
- It does not need `pgDash`: it builds its elements itself or through a small `el` helper of its own, so it runs on a screen that has no dashboard.
- The card's renderer calls `pgAskTalk.mount()` where it called `chat()`; the job box uses the shared `send` and `box` from the module.
- A new bundle list `includes/asset_lists/js/pg_ask.txt` (`assets/js/pg_ask.min.js`) holds `pg_ask_talk.js`; `pg_dash.txt` no longer lists the chat. The dashboard asks for both keys, `pg_ask` first. The built `.min.js` files are never in the PR.

## What moves in PHP?
- Out of `includes/dashboard/v2/cards/ai.php`, into a new module `includes/fn/panel_ask.php`, names unchanged: `pg_dashboard_v2_ai_channels()`, `pg_dashboard_v2_ai_chat_max()`, `pg_dashboard_v2_ai_chat_options()`, `pg_dashboard_v2_ai_chat()`, `pg_dashboard_v2_ai_chat_store()`, `pg_dashboard_v2_ai_chat_askable()`.
- The card's file loads the module. The functions keep their names so that no caller and no test line changes; a rename is not part of this plan.
- The new file has the Pinegrap header block and the gate constant; the memory file `ui/panel-ask-drawer.md` is started here and names the module in its `module:` line.

## What must not be skipped?
- The card looks and works as before: `tests/dashboard_v2_ai_test.php` passes with its assertions untouched. Only the lines that read the script by its file name may change (`dashboard_v2_ai_talk_node()` reads `pg_dash_cards_assistant.js`: it now reads the module first, then the card's file).
- The classes the chat draws (`pg-dash-ai-talk`, `pg-dash-ai-talk-head`, `pg-dash-ai-chat-form`, `pg-dash-ai-status`, `pg-dash-ai-new`) and its ids keep their names: the card's styles in `pg_dash.src.css` are not touched in this step.
- The kept talk survives the landing: the store's key and the shape of what is kept do not change, so a talk begun before the update is still shown after it.
- `php tools/build_js.php` is run to try the two bundles and the bundles are checked out again; `php tools/check_copies.php` and `php tools/lint.php` pass.
- `ui/dashboard-v2-ai-card.md` is corrected where it names the files.

## What is not done here?
- No button, no drawer, no new sentence, no change to what the chat sends.

## Done when?
- The card's tests pass (its Node tests draw the card from the two files in bundle order) and `build_js.php` builds both bundles. No "Screen check" is owed: nothing on the screen changed; the PR body says so.
