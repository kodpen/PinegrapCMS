---
name: design-template-asset-free-names
description: A template install or the New design window gives an inline asset or managed JSON file with a taken name a free one (<base>-<n>); the designer save never renames (#14277, #16587)
module: designer
---

## Why can a template install rename an asset?
- Two paths write a template's asset lists into the files directory under their names, through `pg_designer_sync_asset_files()`: `pg_design_template_install()` (the installer's Design step, the Migration screen's design install) and the New design window's "Use this template", which opens the editor with the template's lists (`add_system_style.php`) and writes them on the first save.
- Before #14277 a name the site already used (another design's file `custom.css`, an upload, the file of an earlier install of the same template) was overwritten, and every design linking that file changed look.
- Now both paths first run `pg_designer_asset_free_names()` on the template's CSS and JS lists: the install before `save_system_style()`, the New design window when it opens the template (`$tpl_asset_list` in `add_system_style.php`). A taken name becomes `<base>-<n>.<ext>` (`custom-2.css`), two assets of the list never share a name (case ignored). The page prints inline assets from the list, so only the file's name changes.

## Which entries are renamed?
- Inline `css`/`js`/`json` assets with content and a plain file name.
- A managed JSON file (`_file`, type `json`, made with the Code panel's new JSON file; `pg_designer_asset_is_managed_json()`): it keeps its content in the list and the sync writes it like an inline asset. Before #16587 it was skipped, so a template with `info.json` replaced the content of the site's own `info.json` and both designs then shared one file.
- Other managed entries (`_file` CSS/JS names a site file or an address) and names with a folder or a leading dot are left as they are.

## What counts as taken?
- `pg_designer_asset_name_taken()`: a file, page or folder of that name (`get_unique_name()` type `file`), or a file in the files directory the `files` table does not list.

## Where does the new managed JSON file's row go?
- `pg_designer_sync_asset_files()` adds a new managed JSON file's row in the top folder as a design file (`files.design = 1`, `pg_migration_design_files_folder()`), on every path (install, first save, any later save that finds no row). An inline asset keeps its plain row (folder 0). Before, the row sat outside any folder, hidden from the file manager.

## Does the designer's save rename too?
- No. `pg_designer_sync_asset_files()` itself never renames: a design saved in the designer writes its own files under their names, as before. Only the template paths get new names.

## And the Migration screen?
- Its install goes through `pg_design_template_install()`. Its own pre-install copy `pg_migration_design_asset_free_names()` (#14279, #16548) applies the same rule as `pg_designer_asset_free_names()` now does (managed JSON included); it can call it instead of holding its own loop. Its `pg_migration_mark_design_files()` after the install now finds the row already marked; harmless.

## Tests?
- `tests/design_template_asset_names_test.php`: free list unchanged, taken names move on, no shared names, bad input, managed JSON renamed while managed CSS/JS keep their names, the sync marks a managed JSON row, the New design window frees names, and a source scan that the install renames before `save_system_style()` while the sync does not.
