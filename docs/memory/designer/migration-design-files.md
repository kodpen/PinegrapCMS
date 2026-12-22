---
name: migration-design-files
description: Migration screen Designs switch: which managed design files travel, where the target writes them, refused and taken names, inline assets renamed before the install
module: site_migration
---

## Which design files travel with a carried design?
- Managed entries (`_file`, `designer_file/create`) of the CSS/JS lists travel with their content (`pg_migration_design_files()`): design files only (`files.design = 1`, not a theme file), not withheld, up to 2 MB. The target writes the ones whose name is free (file, page or folder) into the top folder as design files; a taken name keeps this site's file and is listed in the notice (`kept`).
- A file whose write failed (full disk, folder without write permission) is `unwritten`, with its own sentence: "These design files could not be written: …". Before, it was named as a taken name (#18225). It leaves no file and no row, so a second run writes it; that run also adds the design again as a new style with new pages, and the first copy loads the file too (same address).
- The install writes every `css`/`js`/`json` entry of the template's asset lists under its own name into the files directory (`pg_designer_sync_asset_files()`; it skips a name with a folder itself), so `pg_migration_design_entry()` drops from the received lists an entry whose `.css`/`.js`/`.json` name has a folder, a leading dot or a refused extension (`pg_migration_design_asset_list()`): a source answering `../../…/backend.min.js` wrote outside the files directory (#7155).
- A managed JSON file keeps its content in the asset list (the page prints it inline), so the install writes it itself (`pg_designer_sync_asset_files()`). The Migration renames a taken one like an inline asset and leaves it out of the files it writes.
- For such a managed JSON file the install's own rename finds the name free, and the sync adds the row in the top folder as a design file (`design-template-asset-free-names.md`; `pg_migration_mark_design_files()` afterwards is now a no-op). Before, it overwrote the target's file of that name, and on a fresh target was listed as "not copied" (hunt, `migration-designs-hunt.md`).
- A managed CSS/JS name with a file on disk but no `files` row is taken too: never overwritten.
- A received managed file whose name the upload rule refuses (`shell.php.js`) is dropped by the entry check; the files are written only after the design installed, so a failed design leaves none.
- An inline CSS/JS asset whose name this site already uses (a file, a page, a folder, a file on disk, or one of the design's managed files) is renamed `<base>-<n>.<ext>` before the install (`pg_migration_design_asset_free_names()`): the install writes every inline asset under its name and overwrote the target's file. The page prints inline assets from the list, so only the file name changes.
- Pictures and other uploads a tree links to (`/files/…` addresses) are not carried; the links point at names the target may not have.

Related: docs/memory/designer/migration-carries-designs.md
