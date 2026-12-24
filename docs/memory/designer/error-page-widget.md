---
name: error-page-widget
description: The error page system widget: when it is shown, which block shows for 404, maintenance and other errors, its tokens, and the browser title of a 403, 429, 500 and 503.
---

## When is the designed error page shown?
- `output_error()` records the message and the code (`pg_sw_error_context()`); `get_error_screen()` renders the first designed page carrying an `error_page` widget (`pg_sw_error_page_id()`) before the legacy `error` page type. Opened directly, the widget reads as "not found" and the page answers 404.
- Never for a panel screen's error (a role 0-2 user on a script of the software directory, `pg_error_panel_link()`): `output_error()` draws that in the panel's own frame before it records anything (#9024, `core/error-screen-language-and-status.md`).

## Which page carrying the widget is chosen?
- `pg_sw_error_page_id()` → `pg_sw_error_page_pick()`: only a page in a **public** folder (`get_access_control_type()`): `get_error_screen()` draws it with no access check; among those a page of the home page's design (`pg_sw_home_style_id()`, the published design) first, else the lowest page id. No such page: the legacy `error` page.
- Why: without the folder check a design tried out as a draft (a private folder) became every error screen of the live site. Test: `tests/system_page_pick_test.php`.

## Which block shows for which error?
- Flags from `pg_sw_error_flags($code, $maintenance_block)` (`includes/fn/widgets_error.php`): `is_not_found` (404), `is_maintenance` (503; maintenance mode is the only sender), `is_other_error` (any other error), `has_error_code` (code 400 and up).
- A page with an `is_maintenance` block shows maintenance only there. A page designed before PR #692 has no such block, so for it `is_other_error` still covers maintenance (its "503", "Something Went Wrong" and the maintenance sentence); `pg_sw_error_tree_shows()` looks for the block.
- The starter tree (`case 'error_page'` in `style_designer.js`) has three blocks: Not Found, Maintenance (heading "Down for Maintenance", the software's sentence bound to `__error_message`, no links: every page answers with this screen until it ends) and Other Error. The canvas shows all three.

## Which title does the error screen carry?
- `get_page_content.php` asks `pg_sw_error_title()` before it writes `<title>` (the share title follows), on the designed and the legacy page alike: "Down for Maintenance" for a 503, "You do not have access" for a 403, "Too Many Requests" for a 429, "Something Went Wrong" for a 500 (PR #19781), otherwise the page's own title.
- Why: the shipped error pages are titled "Page Not Found", which a refused reader read too (#19421). The refusal's title never names the page. `lang()` puts them in the visitor's language.
- Every other code (400, 409, 410, 413, 502) keeps the page's title; no 401 is sent.

## Which tokens does it fill?
- `__error_code`, `__error_message` (its words, and of its links only each `<a class="pg-error-link">`, `pg_sw_error_message_html()`), `__requested_url` (the visitor's address; in the editor's Preview and the search index pass the page's own, `pg_sw_error_requested_url()`), `__site_name`, `__home_url`, `__back_url`.
- `__back_url` (`pg_sw_error_back_url()`): the referrer's path when it is on the same host and is not the failing address, compared encoded since IIS hands that address over decoded; else '' and the link drops. The link goes back in history (`pg_sw_error_back_links()`), so a refused form keeps its text.
- Every element bound to `__requested_url` gets `text-break` at render (`pg_sw_error_break_urls()`): a long address pushed the page wider than a phone.
- Tests: `tests/error_page_test.php`.

## Which address is the error screen's canonical?
- The one the visitor asked for (`REQUEST_URL`), on the designed page as on the legacy `error` page: `get_page_content.php` checks `pg_sw_error_context()`. The language pass builds the language switcher's links and the alternates from it; they led to the error page's own address before (bug hunt 2026-12-08).

Related: docs/memory/designer/account-widget-forms.md
