---
name: panel-ask-view
description: A list or report screen names itself to the Ask the assistant drawer: pg_panel_ask_view(), the line "Orders · Status: Unpaid", the chip "About: this list", the line in brackets, the kept hash
module: panel_ask
---

## How does a screen name its list or report?
- `pg_panel_ask_view($name, $filters)` (`includes/fn/panel_ask.php`), called before `pg_page_shell()`: `$name` the heading as it reads, `$filters` label => the value's label on the screen, '' for a filter left at "all".
- The server builds one line (`pg_panel_ask_view_line()`): "Orders · Status: Unpaid · Period: This month", plain words, at most `PG_PANEL_ASK_VIEW_MAX` (300) characters, cut with "…".
- Work in progress (plan `panel-ask-assistant`, PA4).
