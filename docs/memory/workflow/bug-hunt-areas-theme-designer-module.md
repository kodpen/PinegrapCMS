---
name: bug-hunt-areas-theme-designer-module
description: Bug hunt of the Theme Designer's module loader (get_theme_designer_module.php): what was read, the five faults fixed, the pure helpers in includes/fn/theme_designer_module.php, what was left
module: theme_designer_module
---

## What was read?
- `get_theme_designer_module.php` (the answer the Theme Designer loads when a module heading is opened), its `output_theme_designer_module()`, `pg_theme_designer_background_field()`, and the session and save code in `theme_designer.php` it shares keys with.
- Checked: theme file given, missing, sent as an array or without designer settings (404, from earlier hunts); access (`validate_area_access(..., 'designer')`); the save, which is `theme_designer.php`'s POST with `validate_token_field()` (the module endpoint only reads).

## What was fixed?
- An ad or menu region module read every module's rules of that region (no `module = ?` in the query). A module never saved (Menu Item of a region with only Background set) showed a sibling's values, and Save stored them into it. Both region queries now filter the module.
- A region named like a module part ("menu") lost its module: `menu_region_menu_menu_region_menu_item` became `__item` and opened the region's base form. The region name is now cut off by length.
- The module id's object went unescaped into element ids and `onclick` handlers (reflected markup and script). A module id with a character outside `A-Za-z0-9_-` (region names allow no other, `pg_tag_name_error()`) is answered 404 before the session keeps it.
- Only properties with a value are stored, so each blank field logged "Undefined array key" (and `$matches[1]` for a region object). `pg_theme_designer_module_properties()` fills the blanks.
- Width, height, font size, line height, margin and padding put the stored amount into a regex unquoted; `pg_theme_designer_split_length()` splits as text.

## Where are the pure parts?
- `includes/fn/theme_designer_module.php`, loaded by the endpoint with `require_once`: `pg_theme_designer_module_parse()`, `pg_theme_designer_split_length()`, `pg_theme_designer_module_properties()`. Tests: `tests/theme_designer_module_test.php`.

## What was left?
- `theme_designer.php` prints region names unescaped into its accordion markup; names are limited to `A-Za-z0-9_-` by the region forms, so nothing reaches it today. Not in this hunt's file.
- The second `case 'site_wide_text'` in the switch is unreachable; the first (font and line height) answers. No user effect.
