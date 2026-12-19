---
name: migration-designs-hunt
description: Bug hunt of the Migration screen's Designs switch (2026-12-18): what was fixed, what read clean, what was left
module: site_migration
---

## What was fixed?
- A managed JSON file of a carried design (`_file`, type json) was written by the install from the asset list (`pg_designer_sync_asset_files()`), outside the Migration's own name check: a target file of that name was overwritten, and on a fresh target the notice named the file "not copied because this site already uses their names" while its row sat outside the top folder, not a design file. Now renamed when taken, left to the install, then marked (`migration-design-files.md`).
- `pg_migration_write_design_files()` overwrote a file on disk that has no `files` row; it now counts as taken.
- Tests: `tests/site_migration_test.php` (`…managed_json_free_names`, `…managed_json_left_to_the_install`).

## What read clean?
- A design whose name exists on the target: the install gives the style a free name; the notice says "migrated as".
- A second run: managed CSS/JS keep the target's file (listed), inline assets get `-2` names; the design comes again as a new style with new pages, as a template installed twice does.
- An older source: `get_designs` fails and the run stops before writing, with the reason.
- A failed design takes back its pages, style, rows and empty folders; its files are written only after a good install.
- The "No items" notice, the per-design failure notices and the Turkish keys of the design lines.

## What was left?
- A shared component or widget placed by two designs of the source comes once per design (each design is its own template): two rows on the target. Follows the one-serializer rule of `migration-carries-designs.md`.
- A link's `_bindParams.page_id` to a page outside the design kept the source's id (`_pg_dtc_tokenize_props()`), opening another page on the target. Architect (2026-12-19), agent channel message 3849: fixed on the target, see `migration-design-source-ids.md`.
