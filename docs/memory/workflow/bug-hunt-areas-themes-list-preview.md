---
name: bug-hunt-areas-themes-list-preview
description: The bug hunt of the All Themes list and the page panel's theme and style preview (slug themes-list-preview): ids that name no theme or style, what was fixed, read clean and left
module: theme_preview
---

## Which area was it?
- `view_themes.php` (Design > All Themes, cells and quick edit in `includes/fn/theme_list_edit.php`) and the preview run from the page panel's Preview Page Styles & Themes: `preview_theme.php` (the theme kept in `$_SESSION['software']['preview_theme_id']`, Close Preview), `preview_style.php` (the style pick and its Set button), the preview stylesheet in `get_page_content.php`.

## What was fixed?
- A theme id that names no theme (deleted, another kind of file, typed by hand) was kept as the preview theme: every page then linked the site's home page as its stylesheet and logged a null-offset warning. `preview_theme.php` reads the id through `pg_theme_preview_requested_id()` ('' is -None-, a number a theme, anything else null) and previews the activated theme when `pg_theme_preview_theme_exists()` is false.
- A theme deleted while it is previewed: `get_page_content.php` links no stylesheet when its row is gone, as -None- draws the page.
- A style deleted in another window after it was picked: Set wrote it as the page's style and the page was drawn blank for visitors. The pick (mode `preview`) and Set keep only 0 or a style that exists (`pg_theme_preview_style_exists()`); Set also writes no `preview_styles` row for a previewed theme deleted since it was chosen.
- Helpers: `includes/fn/theme_preview.php`; test `tests/theme_preview_requests_test.php`.

## What was read and found clean?
- Who sees what: the list is the Designer area (`validate_area_access('designer')`), its quick edit asks role 1 or lower; the preview needs Manager, and a Manager sees every page's panel (`pg_page_properties_visible()`), so Set needs no folder check.
- Names are escaped with `h()` in the list cells and the panel's selects; sorting goes through `pg_list_state()` / `pg_list_order_by()` codes only; an array id is dropped by `pg_request_single_values()`; Close Preview unsets the theme and every pick; `go()` and `pg_safe_redirect_path()` keep `send_to` on the site.

## What is left?
- On a phone with no theme activated for mobile, the preview opens on the desktop theme and Set writes a preview row for it instead of the page's mobile style; the panel says Set Preview Page Style there, so it is shown as it acts. A product question, not changed.
- Deleting a theme on Edit Theme File leaves its `preview_styles` rows (the File Manager and the Recycle Bin delete them); harmless rows, outside this area's files.
