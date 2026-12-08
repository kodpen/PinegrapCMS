---
name: design-template-asset-free-names
description: Opening a design template gives an inline CSS/JS asset whose name the site already uses a free name (<base>-<n>); the designer save never renames (#14277)
module: designer
---

## Why can a template install rename an asset?
- `pg_design_template_install()` ("Use this template" on Design templates, the Migration screen's design install) writes every inline `css`/`js`/`json` asset of the template into the files directory under its name, through `pg_designer_sync_asset_files()`.
- Before #14277 a name the site already used (another design's file `custom.css`, an upload, the file of an earlier install of the same template) was overwritten, and every design linking that file changed look.
- Now the install first runs `pg_designer_asset_free_names()` on the template's CSS and JS lists: a taken name becomes `<base>-<n>.<ext>` (`custom-2.css`), two assets of the list never share a name (case ignored). The page prints inline assets from the list, so only the file's name changes.

## What counts as taken?
- `pg_designer_asset_name_taken()`: a file, page or folder of that name (`get_unique_name()` type `file`), or a file in the files directory the `files` table does not list.
- Managed file entries (`_file`) and assets whose name has a folder or a leading dot are left as they are.

## Does the designer's save rename too?
- No. `pg_designer_sync_asset_files()` itself never renames: a design saved in the designer writes its own files under their names, as before. Only the template install path gets new names.

## And the Migration screen?
- The Migration screen's install goes through the same `pg_design_template_install()`, so its carried designs get free names there too. Its own pre-install copy `pg_migration_design_asset_free_names()` (from the Migration bug hunt, #14279) also reserves the names of the design's managed files written after the install; once both have landed that copy can call `pg_designer_asset_free_names()` instead of holding its own loop.

## Tests?
- `tests/design_template_asset_names_test.php`: free list unchanged, taken names move on, no shared names, bad input, and a source scan that the install renames before `save_system_style()` while the sync does not.
