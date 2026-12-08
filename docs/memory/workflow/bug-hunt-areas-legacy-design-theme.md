---
name: bug-hunt-areas-legacy-design-theme
description: Bug hunt of the theme file of a design moved from a classic style and the style source viewer (2026-12-08): one fix (a site file name decoded to a path), what read clean, what is left
module: legacy_design_theme
---

## Which area was it?
- `includes/fn/legacy_design_theme.php` (which theme a moved design loads, `pg_classic_style_site_file_name()`, `pg_legacy_design_rows_link()`, the dry run's CSS-after-theme check) and `view_system_style_source.php` (View Source of a classic style). Rules of the area: `designer/legacy-design-theme.md`.

## What was fixed?
- `pg_classic_style_site_file_name()` checked for a folder before it URL-decoded the name, so `{path}..%2Fconfig.php` came back as `../config.php`, `%5C` as a backslash, `%00` as a NUL and `{path}..` as `..`. It now checks the decoded name and returns '' for those.
- Today's callers that read or write a file (`pg_lbs_read_site_file()`, the trial's write) refused such a name again, and the files table holds no name with a slash, so no page showed it; the helper's own promise (a file of the files folder or '') was wrong. Test: `test_classic_style_site_file_name_decoded_path`.

## What was read and found clean?
- The theme choice: own Theme file first; a moved (`legacy`) design with none takes the activated theme, mobile then desktop; a theme deleted or deactivated after the move drops out, as the activated flag is read on each page; a Theme file chosen later wins on the site (`get_page_content.php` prints `style.theme_id` first).
- A row linking the theme: disabled rows, framework rows, rows kept to other pages and the stored JSON are read as the page renders them (`enabled === false`, `pg_design_asset_on_page()`).
- The theme link is escaped with `h()` on the page; the editor's `url` is set from script. New file names are ASCII (`pg_ascii_file_name()`), so spaces and quotes reach only older files.
- View Source: designer area access, a missing, zero or array id ends on "Record not found." (404), the name and user escaped, both textareas escaped by liveform, the form's token checked, `send_to` kept to one safe path.

## What is left?
- A row naming the theme in other letter case (`{path}Theme.css` for `theme.css`) counts as linking it, though a case-sensitive server answers 404 for the row; kept, as `legacy-design-theme.md` compares names without case like the files table.
- The dry run's warning names the desktop theme for every style, also one used as a mobile style; not changed.
