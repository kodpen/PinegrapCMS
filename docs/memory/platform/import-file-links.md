---
name: import-file-links
description: Content import, files after the run: links in imported texts turned to the files brought in, which files Undo keeps because something outside the import shows them, how long a large undo takes
module: importers
---

## Where does a link to a file of the old site lead?
- To the file brought in: when the reader is through, `pg_import_links_turn()` (`includes/import/file_links.php`) turns each `<a>` and `<area>` of the texts the import made (records' rich text, pages, product descriptions and details) whose file these imports fetched. The report counts them (`counted.links_turned`).
- At the end and not while writing, as the file may stand later in the export. An import that fetched files reads the texts of the earlier imports of its kind too, so a Posts export and then the Media export work, in either order.
- Not covered: products of an import older than 30 days (their rows are swept, `import-skipped-rows.md`); a file that never came keeps its old address; a relative address that does not start at the root.
- Only what `import_items` lists is read: a text written here keeps a link to the old site, by decision (architect, channel message 14527).
- Found by `pg_import_media_key()` of each way the address may have been fetched (`pg_import_link_addresses()`, pure): http or https, with or without `www.`, from the root (the host is the source key's), a query dropped, letters or percent-encoding, a size variant, `-scaled` and the full-size file as one. `#page=2` stays.
- Records and products get `{path}<name>`, as the editor stores it; a page's tree `OUTPUT_PATH` + name, saved by `pg_tree_search_save_page()` (a revision).
- The place is kept in the cursor file (`links`, the last `import_items` row read): the run stays Running until it is done.
- Redirects from the files' old addresses: `import-file-redirects.md`.

## Does Undo delete a file something else shows?
- No (#24215). It stays, leaves the import's rows, and the report names it as Kept with the place, and counts it. Before, it was deleted for good.
- `pg_import_undo()` takes files last, when the import's own records, pages, products and redirects are gone; `pg_import_undo_files()` asks for some files and acts on the answer at once.
- `pg_files_in_use()` (`includes/explorer/file_in_use.php`) asks. It walks the lists of the File Manager's "Where used" (`file-manager-where-used.md`), so a place added to them is asked too (one the handler reads by a query of its own is added by hand), and adds every column that holds a file's id, records' answers and the Workspace's texts. No viewer's rights narrow it.
- A query the database refuses means "not sure": the file stays with a line that says so.
- A photo gallery or folder view page that shows the file's folder counts as showing it: files put into such a folder all stay.
- A product in the Recycle Bin by an undo (this one or an earlier one) holds nothing: else no product picture would ever go, and import, undo, import, undo would keep the second time's. Restored from the bin, it comes back without its pictures, as before. One a person deleted holds its pictures.

## How long does a large undo take?
- 2,008 files on a sandbox with few texts: 4.7 s before, 11.6 s (2 requests) with the search. With 19 MB of other articles: 408 files in 43 s (5 requests). Each name is a LIKE over every text, about 190 MB/s on MariaDB 10.11.
- So the number asked at once follows the time the last one took (`pg_import_undo_files_ahead()`: 5, up to 100, down to 1), and a request stays near its 8 s.

Tests: `tests/import_undo_files_test.php`.

Related: docs/memory/platform/import-framework.md, docs/memory/platform/import-media.md, docs/memory/platform/import-undone-products.md
