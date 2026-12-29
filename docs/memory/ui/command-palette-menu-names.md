---
name: command-palette-menu-names
description: How the panel's Ctrl+K box finds every name of the main menu (read from output_menu(), Workspace places from ws_nav_groups()), what is left out, the cost, the test that draws the real menu
module: panel_screens
---
## Where do the names come from?
- `pg_panel_search_actions($user, $gate)` (`includes/panel/search.php`) lists the screen chips and the settings, then `pg_panel_search_menu_actions()` adds the main menu's names (`includes/fn/panel_screens.php`).
- `pg_panel_menu_entries_of($user)` draws `output_menu()` for the viewer and `pg_panel_menu_entries()` reads its links: rights, switches and language are the menu's own. A new menu entry needs no line for the search.
- The Workspace panel is filled by a script, so its places come from `ws_nav_groups()`, by full and short name, when the menu holds that panel and the Workspace is on.
- Before (#23327) 84 of 200 English and 55 of 201 Turkish menu names found nothing: the list was kept by hand.

## Which name does an entry with `data-pg-menu-label` go by?
- By both: the label (the row's short name, "Orders", which `markMenuCurrent()` compares so the row shows no hint) and the visible words ("All Orders"), which end before a count.
- Symptom before (#23444): "All Orders", "All Products", "All Offers" and "All Shipping Methods" found nothing in any language, and the test read the label too, so it stayed green.
- The label stays the name a line is drawn with; the visible words are one more key, so the short names keep their results and order.

## How is a name joined to the list?
- By address: one the list already offers gets the menu's names as more keys; any other gets a line at the end, "Shipping - All Containers" (row, then name), as two rows may hold one name.
- A link the menu asks before following (Purge Cache, its address holds a token) gets no line: System Tools' own line opens the screen that asks. "Other" only opens a second panel and is no screen.
- Not places, so not found: the commands inside the Workspace list (its search, new channel, the notice that direct messages are off).

## What does it cost?
- Drawing the menu: about 35 ms and 21 queries in a sandbox with every module on; the answer grew from about 100 to 120 KB (19 to 23 KB gzipped). Load More asks for records alone and gets no list.
- The dashboard's pin card reads the same list; `pinChoices()` offers only what `pg_dashboard_v2_pins_clean()` stores, so no address with a fragment or of another site.

## How is it tested?
- `tests/panel_search_menu_names_test.php`: `tests/helpers/menu_search_run.php` draws the real menu with a stand-in database, a process for each role and each single right, and for a shop switched off that still holds orders, in all five languages; every name, whole and by its first word, must lead to the menu's address under Node, and nothing the viewer's menu lacks may be offered. It reads the words a person sees beside `data-pg-menu-label`.

Related: docs/memory/ui/command-palette-chips.md, docs/memory/ui/main-menu-overview.md
