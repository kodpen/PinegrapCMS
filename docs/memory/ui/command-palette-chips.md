---
name: command-palette-chips
description: Which screens and settings the panel's Ctrl+K box offers a viewer (the main-menu entry's gate), how typed text matches their names and keys, their order, Enter, fast typing and reopening
---
## Which chips does a viewer get?
- The chips follow the main-menu gates: each one is offered under the rule of the `output_menu()` entry (`fn/output.php`) that opens the same screen, module switches included. `pg_panel_search_chip_gates()` (pure) takes the role, the rights and the query-backed rights read once for role 3 (`no_acl_check()`, `validate_contacts_access($user, true)`, `validate_calendars_access($user, true)`, an ad region) and returns one flag per group.
- Shipping Methods and Shipping Zones have their own flag `shipping`, which also needs `ECOMMERCE_SHIPPING`, as the menu's Shipping entries do.
- Before, the chips were gated by hand and ended on "Access denied" for some and were missing for others. Pinned by `tests/panel_search_chips_test.php`.

## Where is the list of screen chips?
- `pg_panel_search_screens()` (`includes/fn/panel_screens.php`): gate, main-menu group, English label (a `lang()` key), icon, address, keys; `pg_panel_search_screen_action()` draws a chip, the settings chips sit between the list's two parts. The gates: `pg_panel_search_viewer_gates($user)` there reads the rights, calls `pg_panel_search_chip_gates()` and adds `content_review`. The guide's panel topic reads the same list (#10725, `api/agent-guide-panel.md`), less the rows marked `more`.
- A new screen of the main menu gets its row there, with its menu name and its menu row's gate. Before, 24 screens of 2026.11.0 (Returns, Subscriptions, Automation flows …) stood in the menu alone and typing their name found nothing. Old list screens (Key Codes, Containers, Commissions …) still have none.

## How is a chip named and found?
- By the menu's name in its own key, not a shared short one: the states list is `lang('States/Provinces')` ("Eyaletler/İller"), the zones list `lang('Shipping Zones')` ("Nakliye Bölgeleri"); the shared `States`/`Zones` keys ("Şehirler", "Bölgeler") stay for other screens.
- A chip's keys carry the menu's words: states `iller`, `eyaletler`, `province`; zones `nakliye bolge`, `shipping zone`, so "nakliye bölge" lists it beside Shipping Methods (whose key `nakliye` it also matches) (#4428, PR #4456; `tests/panel_search_shortcut_names_test.php`).
- The add chips read like the menu: `Create {var:1}` with the menu's noun (Page, Product, Page Style); the style list chip is `Page Styles`; Create Page Style opens `add_custom_style.php`, not the deprecated `add_style.php` redirect.

## How does typed text match a chip's keys?
- `screenRank()` (`pg_panel_search.js`): a key that starts with the query always matches; a query that starts with a key matches only when the key has four letters or more, equals the query or is followed by a space in it. Before, the short abbreviation keys (`ad`, `ip`, `kis`) matched every longer word: "adres" offered Ads, "ipek" four IP settings chips. Pinned in Node by `tests/panel_search_box_test.php`; `tests/settings_search_test.php` mirrors the rule in PHP.
- The screen's own name matches too, from its start; a settings section by the part after "Settings - ", so "settings" alone does not list every section. Before (#22475) only `keys` were read and many screens were not found by the name the menu gives them ("Ürün Grupları", "E-posta Kampanyaları").
- Order: the name typed whole, a key equal to the query, then a label that starts with it, then the list's order; Enter opens the first.

## What do Enter and fast typing do?
- Enter opens the active line; before the answer to the last words is drawn it opens nothing (`search-window.md`). An answer to older words is dropped.

## What does the box show when it opens again?
- The last query, selected, searched again at once over its old lines: the first key typed replaces it. Before #9071 the caret sat at the end and a new word was added to the old one (#8996). Emptied, it says "Type for results".

