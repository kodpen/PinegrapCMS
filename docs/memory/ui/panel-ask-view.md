---
name: panel-ask-view
description: A list or report screen names itself to the Ask the assistant drawer: pg_panel_ask_view(), the line "Orders · Status: Unpaid", the chip "About: this list", the line in brackets, the kept hash
module: panel_ask
---

## How does a screen name its list or report?
- `pg_panel_ask_view($name, $filters)` (`includes/fn/panel_ask.php`), called before `pg_page_shell()`: `$name` the heading as it reads, `$filters` label => the value's label on the screen, '' for a filter left at "all" (left out).
- The server builds one line (`pg_panel_ask_view_line()`): "View Orders · Period: … · Status: Incomplete", plain words, at most `PG_PANEL_ASK_VIEW_MAX` (300) characters, cut with "…". A period's dates: `pg_panel_ask_view_dates()`.
- The button carries `data-pg-ask-view` (the line) and `data-pg-ask-source` (`pg_panel_ask_screen_attributes()`). A screen that names a record (`panel-ask-record.md`) names no view.
- Never in the line: a list's search text, the advanced filters' free text (names, addresses), an id or an inner key. `tests/panel_ask_test.php` refuses a call that reads `$_GET`/`$_REQUEST` or a search or query variable.

## Which screens, read with which tool?
- `pg_panel_ask_view_screens()`, screen => source: a kind `search_records` looks for, or `report:<key>` of `ws_report_ai_catalogue()`. The running script picks its row; a screen not in it names nothing.
- Lists: `view_orders.php`, `view_products.php`, `view_offers.php`, `view_contacts.php`, `view_users.php`, `view_submitted_forms.php`, `view_bookings.php`, `view_pages.php`, `erp_invoices.php`, `erp_accounts.php`, `erp_waybills.php`, `erp_quotes.php`.
- Reports: `view_order_report.php` sales, `visitors.php` visitors (its sections are traffic, top_content, search and the rest, same right), `search_console.php` search, `view_not_found_log.php` not_found, `erp_vat_report.php` vat, `erp_profit.php` profit, `erp_aging.php` aging.
- Left out, each with its reason in the test (`panel_ask_test_list_kinds_left_out()`, `_reports_left_out()`): product_group, cart_quote, receipt, edoc, calendar_event, file; customer_value, cash_flow, delivery, seo_issues and the Visitors sections. A new kind or report fails the test until it is named or left out.

## Who sees the chip?
- The drawer sends only the source with `ask_assistant_open` (`request.view`); `pg_panel_ask_view_about()` answers `view` (text, icon, remove) when the person may read it: a list kind of their `ws_ref_types()`, a report whose scope is in their `api_owner_scopes()` (an ERP one only while the ERP runs). Otherwise no chip and nothing goes. The line itself is the button's, never rebuilt in the browser.

## How is it drawn and sent?
- The PA3 chip with the list icon (`bi-list-ul`) "About: this list", or `bi-bar-chart` "About: this report"; under it `p.pg-ask-view-line` shows the whole line.
- A line sent while it shows is `<assistant tag> text (the line)`; the field's limit is lessened by the line's length and 3.
- The kept talk remembers the line's hash (`view`, eight hex digits, `pgAskTalk.hash()`, FNV-1a), never its words: the chip comes back only when the screen's line changes (another filter, another period). "New chat" and Remove act as on a record.
- A restored line drops the brackets when they hold this screen's line; a line asked on another screen shows them as sent.

## Why?
- Plan `panel-ask-assistant`, PA4 (#15423): the drawer knew a record screen but not a list or a report. Only the line leaves the screen (`plans/panel-ask-assistant-rules.md`); the assistant reads the list or report with the asker's rights.

Related: docs/memory/ui/panel-ask-record.md, docs/memory/ui/panel-ask-drawer.md, docs/memory/workspace/workspace-ai-read-report.md
