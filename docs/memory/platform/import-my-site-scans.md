---
name: import-my-site-scans
description: Import My Site scans kept by id with their folder name; long names cut before the uniqueness check; empty URL parts; meta values read like Import ZIP File; backup of an existing file
module: files
---

## How is one scan tied to its Import?
- Each Scan gets a random `scan_id` (hidden field) and is kept in `$_SESSION['software']['design']['import_design']['scans'][scan_id]` with its items, address, tag and folder name; `pg_site_import_scans_add()` keeps the last five. Import takes only its own scan and reads the address, tag and folder name from it; an unknown id is refused with "This scan has expired or was replaced. Please scan again." Before, one slot was shared: with two tabs, tab A's Import wrote tab B's pages into a folder named after A.
- The folder name (`pg_site_import_folder_name()`: address, scan time, tag) is built once at the scan, so the tree shows the folder the import creates; the tree root shows `lang('Import My Site')`, the stored folder name stays English (it is the lookup key).

## How are long names kept unique?
- The tag is at most `pg_site_import_tag_max_length()` (40) characters (box `maxlength` and server check). Page, style and file names are cut with `pg_import_name_fit()` (a file keeps its extension) before `get_unique_name()`: the 100-character columns cut a longer name silently, the check never matched the cut row, and two imports got the same page name, the second unreachable.
- Missing `parse_url()` parts, file-only keys (`extension`, `design`), unmatched meta tags and a `<link>` without `rel` read as empty; their PHP warnings were printed into the streamed scan tree.

## How are a page's meta description and keywords read?
- With `pg_imported_page_take_meta()`, the helper Import ZIP File uses (#13962): the value runs to its own closing quote and every tag of the name is taken out. Before, the inline read stopped at the first quote of either kind, so a description such as `Türkiye'nin en iyi` in double quotes was saved on the page as `Türkiye`. Test: `tests/import_design_meta_test.php`.

## How is an existing file backed up on an import with a tag?
- As the ZIP import does: the backup name is `pg_file_name_add_suffix($name, 'backup')` (within the 100-character column), the disk file is renamed first, and only then the row; a failed rename leaves the old file and row alone and the new file takes a unique name of its own (#7750). Before, the row was renamed first and a failed rename was ignored, so the import wrote over the old file's bytes and its "backup" row named nothing.

## How is a fetched page turned into style code?
- `import_design_page_markup($content, $content_type)`: liveSite dynamic blocks out, `pg_imported_page_to_utf8()` with the charset of the answer's Content-Type header first (`import_design_header_charset()`; a browser puts it before the meta tag), then the meta's, windows-1252 when none; `pg_imported_page_drop_xml_declaration()`; `pg_defuse_php_tags()`. Tests: `tests/import_design_hunt_test.php`.
- Before (#16327) none of the first two ran here (Import ZIP File had them since #13962): a windows-1254 page kept its bytes under the utf-8 tag (broken letters, style code cut by MySQL), and an XHTML page's `<?xml …?>`, defused to `&lt;?xml`, showed as text at the top of the page.

## Can one import back up its own file under a tag?
- No: `$imported_file_ids` holds the files this import wrote, and a name match on one of them is no old file; the new file takes a unique name. Before (#16327), two addresses ending in one name (`/images/logo.png`, `/blog/images/logo.png`) made the second rename the first to `-backup`, so the first's references showed the second's bytes (the ZIP import's #13962 fault).

Related: docs/memory/platform/import-design-fetch.md
