---
name: panel-ask-top-bar
description: The top bar's Ask the assistant button (when it is drawn, its phone item) toggling the Assistant column; the old drawer #ask_assistant, no longer printed, and the api.php action ask_assistant_open
module: panel_ask
---

## Where is the top bar's button?
- `pg_panel_ask_button($open)`: `ul.navbar-nav.pg-ask-nav` > `button#ask_toggle` (`bi-stars`, title and hidden label "Ask the assistant", `aria-controls="assistant_panel"`, `aria-pressed`, `data-pg-assistant-toggle`), printed just before the bell by `output_header()`. It toggles the Assistant column.
- Drawn when `pg_panel_ask_shown($rights, $config, $agents)` says yes: a Workspace member (the `ws_rights()` the header already holds) and Pinegrap AI or Claude on with its application (`ws_ai_enabled`/`ws_ai_app_id`, `ws_claude_enabled`/`ws_claude_app_id` of the config row `waf_config_row()` already read).
- Or else an active registered agent (`pg_panel_ask_agents()`: `ws_agents` kind app or model, the answer kept in the session for `PG_PANEL_ASK_AGENTS_TTL`, 600 s). So a screen load runs no query for it, but for one a session every ten minutes on a site with neither Pinegrap AI nor Claude on.
- Not drawn in toolbar mode, where the bar stands in the main menu's drawer (Page Design Studio, which has its own Assistant) or on the Workspace screen; and only for a person with "May use assistants" on (`pg_assistant_panel_shown()`).
- Below 576px the bar hides `#header .pg-ask-nav` (`panel-top-bar-phone.md`) and the account menu shows `li.sm:d-none.pg-ask-menu-row` (`pg_panel_ask_menu_row()`, after My Account, `[data-pg-assistant-open]`): the column's script closes the menu, opens the column and gives the focus back to `#user_menu_toggle` when it shuts.

## How is the drawer put together?
- `pg_panel_ask_drawer()`: `<dialog class="drawer drawer-end pg-ask-drawer pg-print-none" id="ask_assistant">`. No longer printed: the Assistant column took its place; the function, `pg_ask_drawer.js` and its styles go with the drawer's leftovers.
- Body `.pg-ask-body`: the reading line (`role="status"`, spinner, "Loading...") until the action answers, then the "Assistant" picker (several only) and the talk; only the talk scrolls.
- Foot `.pg-ask-foot` (hidden till drawn and when nobody can be asked): the field "Your message" with Send and the card's note naming the channel.
- `assets/js/pg_ask_drawer.js`: on the first `show` one `api.php` action `ask_assistant_open`; a failure shows "An error occurred." (or the server's message) and the next opening asks again. `shown` puts the focus in the field (Close while there is none); `hidden` pauses the talk and gives the focus back to what opened it; Escape and a click outside close it (no `data-bs-backdrop`/`data-bs-keyboard`).
- Styles: the section "Ask the assistant" of `backend.src.css`, scoped to `#ask_assistant`; the card's rules are not copied.
- The talk wears the card's classes (`pg-dash-ai-*`, `pg-dash-card-note`) and the dashboard and the Workspace home load `pg_dash.min.css`, so each card rule there names the card's root at zero specificity: `:where(.pg-dash-cardbox[data-card="ai"])`, `:where(.pg-dash-cardbox)` for the note (`tests/dashboard_ai_card_scope_test.php`).
- Why: unscoped, the card's `flex: 1 1 12rem` drew the drawer's picker 192 px high (#15431); a reset in `#ask_assistant` would leak.

## What does ask_assistant_open answer?
- A `pg_panel_actions()` row (`dashboard.php`, `pg_panel_ask_assistant_open`, exempt, token, no write): the session, the token, then `pg_panel_ask_open($user)`: `pg_dashboard_workspace_rights()` (refused "Access denied") and `{chat: pg_dashboard_v2_ai_chat(…)}`, what the card's chat gets, under the card's browser key: the card and the drawer show one talk.
- The `pg_ask` bundle is printed by the dashboard (`pg_js_bundle_tags_once()`) for its card; the top bar prints `pg_assistant.min.js` instead.
- Why: plan `panel-ask-assistant`, PA2 (#15408).

Related: docs/memory/ui/assistant-panel.md, docs/memory/ui/panel-ask-drawer.md, docs/memory/ui/panel-top-bar-phone.md
