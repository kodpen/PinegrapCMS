---
name: site-search-document-text
description: Which files the site search holds (linked or listed by a folder view page), a document's row after a move or rename, how Word, Excel and PowerPoint text is read, its ceilings
module: document_text, site_search
---

## Which files are in the index?
- A file a drawn page links to (`pg_search_linked_item_name()`: "guide.pdf#page=4" and "guide.pdf?v=2" are guide.pdf; before, such a link counted for nothing) and a file listed by a folder view page that is in the site search (`pg_fv_listed_file_names()`), #19541.
- Never a comment's or form's upload, nor a conversation's, note's or ERP file (`platform/file-copy-chat-attachments.md`).
- The second is asked by folder: pages are drawn as for a visitor who is not signed in, so a file of a member or private folder was never among the links and members could not find it. The row is filed under the file's folder, which decides who finds it.

## How does a document's row follow its file?
- A document's row in the site search follows the file's present name and folder (`pg_search_items_live_sql()`); a file in an archived or binned folder is not found.
- The hourly run reads again the documents moved or changed since their row was written, and writes the row whole (`pg_search_index_changed_files_sql()`): another file may have taken the name. One it cannot read loses a row written for another folder (`pg_search_index_keep_file()`).
- A folder below a channel's or note's folder: made private, or moved in without being public itself, its files leave the index at the next hourly run (`pg_search_index_drop_beyond()`); made public, or moved out, they come in at the next full pass (tried 2026-12-27).
- A renamed document is found under its new name after the next full pass, if a page links to or lists that name.

## How is a document's text read?
- `includes/fn/document_text.php`, called by the converters of `update_search_index.php`.
- .docx, .pptx, .xlsx: `pg_document_package_text()` joins the text elements as they stand; only a paragraph, cell or string end, a tab and a line break part words. Before, every tag became a space, so a word Word keeps in two runs ("yönet" + "meliği") was not found, and text a tracked change had deleted was. A workbook's strings are also read from its sheets (`inlineStr`). Speaker notes are left out.
- .doc, .ppt: `pg_document_doc_text()` (piece table) and `pg_document_ppt_text()` (text records) over `pg_document_ole_streams()`. Before, a text with a Turkish letter, kept two bytes a letter, gave nothing. An encrypted file gives ''; no compound file, or a Word older than 97, goes to the old guess.
- .pdf needs `pdftotext` on the server; a scan has no text.

## What keeps a broken or huge document from stopping the run?
- The ceilings at the top of `document_text.php`: the size is asked before a file is read or fetched from object storage, a larger file is found by its name and description only; a package is inflated a piece at a time, a compound file's streams are read up to a ceiling, the text kept of one document has one too.
- No XML parser, so no entity is looked up. Archives are opened read only: `ZipArchive` deletes an empty file it opened to write.
- An index run itself takes about 75 to 90 MB, so a reader has some 40 MB under a 128 MB limit.

Tests: `tests/document_text_test.php`, `tests/site_search_query_test.php`.

Related: docs/memory/designer/search-file-readers.md, docs/memory/designer/site-search-query-and-freshness.md, docs/memory/designer/search-index-run-failures.md, docs/memory/platform/document-archive-hunt.md
