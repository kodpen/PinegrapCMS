---
name: assistant-panel-screen
description: The top bar's Ask the assistant button and its phone item, and what a panel screen names to the Assistant column: its record or its list or report line
module: assistant_panel
---

## Where is the button and when is it drawn?
- `pg_assistant_panel_button($open)`: `ul.navbar-nav.pg-assistant-nav` > `button#assistant_toggle` (`bi-stars`, title and hidden label "Ask the assistant", `aria-controls="assistant_panel"`, `aria-pressed`, `data-pg-assistant-toggle`), printed by `output_header()` just before the bell. It toggles the column (`ui/assistant-panel.md`).
- `pg_assistant_panel_offered($rights, $config, $agents)`: a Workspace member with "May use assistants" on, and Pinegrap AI or Claude on with its application (the config row already read), or an active registered agent (`pg_assistant_panel_agents()`, kept in the session for `PG_ASSISTANT_PANEL_AGENTS_TTL`, 600 s): a screen load runs no query for it.
- Below 360 px the bar hides `#header .pg-assistant-nav`; from 360 px it shows (#17370, `panel-top-bar-phone.md`). The account menu's `li.pg-assistant-menu-row` (`pg_assistant_panel_menu_row()`, `[data-pg-assistant-open]`) opens the column; it still carries `sm:d-none` (shown below 576 px only) until the follow-up drops it, so it shows at every width as #17370 asks.

## How does a screen name its record?
- `pg_assistant_panel_subject($kind, $id)` before `pg_page_shell()`; the button then carries `data-pg-assistant-kind` / `data-pg-assistant-id`, nothing else of the screen. A kind not in `pg_assistant_panel_kinds()` (kind => screen) or an id of 0 (`add_product.php` calls nothing) names nothing.
- The screens: view_order, edit_product, edit_product_group, edit_offer, view_cart_quotes, edit_contact, edit_user, edit_submitted_form, edit_calendar_event, edit_booking, edit_erp_account, edit_erp_invoice, edit_erp_waybill, erp_receipt, erp_inbox_document, edit_erp_quote, edit_page.
- The column resolves it for the asker (`pg_assistant_panel_about()` > `pg_assistant_panel_record_about()`, `ws_refs_resolve()`): kind, id, label, icon, or nothing when they may not open it or it is gone.

## How does a list or report screen name itself?
- `pg_assistant_panel_view($name, $filters)` before `pg_page_shell()`: one line "View Orders · Status: Unpaid · Period: This month" (`pg_assistant_panel_view_line()`), plain words, at most `PG_ASSISTANT_PANEL_VIEW_MAX` (300) characters; a filter left at "all" is passed as '' and left out; dates by `pg_assistant_panel_view_dates()`. The button carries `data-pg-assistant-view` and `data-pg-assistant-source`.
- `pg_assistant_panel_view_screens()`, screen => a kind `search_records` reads or `report:<key>` of `ws_report_ai_catalogue()`. A screen that names a record names no view.
- `pg_assistant_panel_view_about()` answers an icon only when the person may read it: a list kind of their `ws_ref_types()`, a report whose scope is in their `api_owner_scopes()` (an ERP one only while the ERP runs).
- Never in the line: a list's search text, a free-text filter, an id, `$_GET`/`$_REQUEST`.

## What do the tests hold?
- `tests/assistant_panel_screen_test.php` lays `ws_ref_types()` and `ws_report_ai_catalogue()` against both maps and their lists left out, each with its reason (file, task, plan, channel; product_group, cart_quote, receipt, edoc, calendar_event; customer_value, cash_flow, delivery, seo_issues, the Visitors sections): a new kind or report fails until it is named or left out.

Related: docs/memory/ui/assistant-panel.md, docs/memory/ui/panel-top-bar-phone.md, docs/memory/workspace/workspace-ai-read-report.md
