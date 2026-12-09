---
name: bug-hunt-areas-panel-search-screens
description: Bug hunt of the panel search box's screen chips and their gates (includes/fn/panel_screens.php), 2026-12-09: one fault fixed (shipping chips with shipping off), what read clean
---

## What was looked at?
- `pg_panel_search_viewer_gates()`, `pg_panel_search_screens()`, `pg_panel_search_screen_label()`, `pg_panel_search_screen_action()`, `pg_panel_search_chip_gates()`; the chips' use in `includes/panel/search.php` and the guide's panel topic. Tests: `tests/panel_search_chips_test.php`, `tests/agent_guide_panel_test.php`.
- Every chip's address against the check at the top of its screen (`validate_area_access()`, `validate_ecommerce_access()`, `validate_ecommerce_report_access()`, `validate_visitors_access()`, `validate_contacts_access()`, `validate_calendars_access()`, `validate_email_access()`, the ad region count) and against its `output_menu()` entry, for roles 0 to 3, each role 3 right and each module switch.

## What was fixed?
- Shipping Methods and Shipping Zones were offered with shipping switched off (`ECOMMERCE_SHIPPING`), while the menu lists both only with it on. They now sit under their own gate `shipping`: commerce on, shipping on, and role below 3 or `manage_ecommerce`. Pinned by `test_search_chips_shipping_follows_its_switch`.

## What read clean?
- Designer (1) above Manager (2): Menus, Page Styles, Themes, Design Files, regions, Experiments and Find & Replace for roles 0-1; Dynamic Regions for role 0 with the switch on.
- Role 3: Pages, Files, Comments, Content review need an edit folder (`validate_area_access()` refuses role 3 without one); Create Page also `create_pages`; Order Reports its own right; Contacts and Calendars the query-backed rights.
- Every label and noun is a key of the Turkish shards; no two chips share a label or an address; the System tools chips skip an address a screen chip already has.
- The address is `PATH . SOFTWARE_DIRECTORY` plus the file, so a site in a subfolder keeps its folder; the shortcuts chip stays a `#` fragment.

## What was left, and why?
- Page Speed and AI Visibility chips are offered before their tables exist, while the menu waits for them: the sections draw their own "not ready" state, so nothing breaks.
- Supplier feeds, Markets and Search Console are offered before their upgrade has run, as the menu does: the screen says to run the update.
