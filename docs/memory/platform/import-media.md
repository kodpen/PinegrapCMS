---
name: import-media
description: Content import pages and media (2026.11.0): page items as draft designer pages, attachments and body pictures fetched into Files, body addresses rewritten, notes in the report
module: importers
---

## Where is it?
- `includes/import/media.php` (fetch and rewrite), `write_file.php` and `write_page.php` (the framework's file and page writers, `platform/import-framework.md`). Tests: `tests/import_media_test.php`.

## How is a file fetched?
- `pg_import_media_fetch()`: the address made normal (`pg_import_media_normal()`: http and `//` asked over https, fragment dropped; data: and relative addresses are not fetched), then `pg_curl_run()` with `check_address` (no address inside the network, pinned), a `sink` in `data/temp/import_<id>_media.tmp`, `cap` = the import's own limit (`import-pictures-left.md`), 20 s. A redirect is followed three times at most, each address checked as the first (`pg_import_media_redirect()`).
- The file is stored by `pg_file_store_upload()` (blocked names, `prepare_file_name()`, unique name, picture size cap), in the mapping's `file_folder` (else the root folder; `import-folder-rows.md` for files left out); `files.user` is the importing person, also when the job runs it.
- A picture is known by its bytes (`pg_import_media_kind()`), not by its name or the answer's type, and a cut or damaged one is refused; an attachment may be any type.
- `pg_import_media_again()` says whether a failed address may answer later (no answer, 429, 5xx).
- A WordPress size variant (`-300x200`, `-scaled`) fetches the full-size file first and falls back to the variant, so the body and the attachment share one file.

## How do a body and an attachment share one file?
- Every fetched file gets an `import_items` row kind `file`, key `media:` + sha1 of the fetched address, besides the attachment's own `wp:post:<id>` row. Two rows may name one file: Undo takes both with it, or both out when the file stays (`import-file-links.md`).
- An attachment whose file an earlier import of the kind fetched (a Posts export's body, then the Media export) is skipped "Imported already" after its featured image is attached (`pg_import_file_answer()`): made, its row made this import's undo delete a file the earlier import's records show (#15156).

## How is a body rewritten?
- `pg_import_media_localize()`: the source of each `<img>` (data-src, data-lazy-src, src, then the widest srcset) is fetched (how many: `import-pictures-left.md`); `pg_import_media_rewrite()` sets `src` to `OUTPUT_PATH` + stored name and drops srcset, sizes and the lazy loaders' attributes; other tags stay byte for byte; links to files are turned at the end of the run (`import-file-links.md`).
- A picture that fails keeps its address and is counted and named in the writer's reason (`import-pictures-left.md`). The report lists a made item with a reason as "Made, with a note" (`pg_import_report_add()`).
- The record writer (`import-records.md`) calls the same `pg_import_media_localize()` for its body and `pg_import_media_fetch()` or the picture's source key for the featured image.

## How does a page item become a page?
- Only a designer or an administrator's import writes pages (the tree is design markup); otherwise failed with a reason.
- Body pictures localised first, then the body wrapped in a document with the title and passed through `pg_designer_import_single_html()`; saved by `pg_designer_save_page()` with `page_draft` 1, `revision_source` import, the name from the slug (else the title) made unique, the excerpt as meta description, `page_folder` = mapping `page_folder` (where it is published from the drafts).
- Design: the folder's inherited `folder_style`, else the home page's, else the newest `visual_designer` style; none fails the item.
- Undo: `pg_delete_page_record()` (the pages screen's delete path). A page it refuses (form submissions arrived after the import) answers `array('kept' => name)` (`pg_import_page_unwrite_answer()`): it stays and the report lists it as Kept. Before #13340 its row went and it was counted removed while the page stayed.
