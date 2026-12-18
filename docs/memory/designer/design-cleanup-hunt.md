---
name: design-cleanup-hunt
description: Bug hunt of the designer's Clean up window (2026-12-18): six ways something in use was listed as unused, fixed; what read clean, what was left
module: design_cleanup_list
---

## What was the area?
- The finder (`includes/fn/design_cleanup.php`), the lists (`design_cleanup_list.php`), Remove (`design_cleanup_remove.php`), the part `cleanup` and its two sub-actions in `includes/panel/designer.php`, the window (`style_designer_cleanup.js`, `pg_design_cleanup.js`).

## What did it fix?
- Files: a classic theme (`files.theme = 1`, a design CSS file) was listed, as the site loads the one switched on and a classic style names one by `theme_id`, never by a name; Remove sent the site's theme to the Recycle Bin. `pg_cleanup_file_list()` skips a row with `theme`.
- Rules: a style's Additional body classes were never read, so `.dark-site .x` rules were listed. `pg_cleanup_add_style_row()` reads them for every style.
- Rules: a class with a `^^field^^` token (classic form layouts, compiled widget templates) was taken as a literal name; now it covers the names starting with the text before it, and a class that is all a token blocks the sheet (`dynamic_class`), as `{…}` did.
- Rules: a dynamic region's PHP builds names with `.` and inside strings (`'tone-' . $t`, `"size-$s"`, `"lvl-{$l}"`, `$k . '-note'`); these now give starts and ends like the JS `+` forms.
- Rules: a word of a script stopped at a letter beyond ASCII, so `kutu-başlık` set by a script was listed.
- Rules and files: classic form list/item layouts (`form_list_view_pages`, `form_item_view_pages`), e-mail campaign profile bodies and custom form e-mail bodies are read as markup; a page's own `page_custom_css` / `page_custom_js` (drawn while its style has none) by their references, the scripts also as scripts.

## What read clean?
- Rights: both sub-actions pass `validate_token()` and `pg_designer_is_full()`; `cleanup_remove` is a dirty sub-action; a file is binned only with edit access to its folder and, for a design file, role Designer.
- Remove: re-read and pick by id (rules by sheet place, start and text hash), cut from the last range back, components through `pg_shared_component_delete_ids()`, variables dropped by key; snapshot before anything; close refused while removing.
- Variables: keys are `[a-z0-9-]` slugs, so the token match is exact; values hold no reference to another variable.
- Shared components: usage includes style trees, the bin and region tags; unknown usage is never listed.
- Escaped selectors (`.md\:flex`, `\31 23`), `:not()`/`:is()`, nested blocks, `@scope` (skipped) and "keep" comments.
- The window's text goes through `_sdT`; a non-picture file's Show opens a new tab.

## What was left?
- Page revisions (`page_revisions.page_tree_json`) are not read: a class or file only an old revision uses is listed; a restore then lacks the rule (the snapshot brings rules back, files come from the Recycle Bin).
- A system widget's `system_region_config` is not read; no setting there was found to hold a class or a file name.
