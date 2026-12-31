---
name: file-copy-chat-attachments
description: A file is copied, packed, sent and found only by who may open it: pg_file_open() is the one answer, get_file.php its first caller; which doors ask it, what a refused person reads, the search index
module: file_open, file_copy_gate
---

## What is the rule?
- A file is copied, packed, sent and found only by who may open it. No copy is made and then hidden (#20306).
- Architect (2026-12-24): one question, "may this person open this file", in one function; nothing else decides beside it. A new door that hands on a file's bytes or words asks it before it reads or writes one.

## Which function answers?
- `pg_file_open($file, $person)` in `includes/fn/file_open.php`: open, or the reason it is refused. `$person` null is the request's visitor, read only when a file asks for one; else an array with `id`. `get_file.php` turns the reason into its answer and decides nothing itself.
- The doors use `pg_files_refused_ids($ids, $person)` and `pg_file_refused($id, $person)`. Ask a whole selection or folder at once: the database is asked once a kind for 500 files, uploads too, never file by file. A file whose joint query failed is refused.
- It needs nothing of `functions.php`, as `get_file.php` never loads it. A page's view of a form's own upload is judged for the request's own person alone, of a message's file for anybody ([[message-file-readers]]).
- `pg_file_open_to_everyone()` (`includes/fn/seo.php`) still answers for og:image and feeds, an anonymous visitor's case only.
- A picture's copy in a language of the site (`file_translation`) opens as its source does (`language-copy-asks-its-source.md`).

## Which doors ask?
- File Manager: paste and Duplicate, folder copy, Compress and Extract, Prepare WebP, the file window's text, the Office preview and its .xlsx copy.
- The Artifact Canvas (open, save, copy, animation, From the site), the Workspace's "From the file manager" (channel, mail, task, board: `ws_library_file()`), the assistant's attachments, its canvas pictures and videos, a WhatsApp template's header.
- The API and MCP hand on public files alone (`pg_files_public_sql()`: a public folder, no upload, no chat file). Backups are for role 0 and 1.

## Why do moving and renaming ask something narrower?
- Only a channel's or note's file (and an old one named after its channel) is closed by where it lies or what it is called. `pg_files_held_ids()` names those a person may not open: move, bulk move, Rename, the file window's name and folder, and the Recycle Bin leave them where they are.
- Any other file keeps its rule wherever it lies, so moving or deleting it asks for the folder's edit right as before.

## What does the person read?
- One file chosen: "You may not open {name}, so it was left out." Several, or a folder's: one sentence with their count (`pg_files_left_out_message()`). A moved or renamed one: "… so it stays where it is." The channel picker lists such a file marked "You may not open this file."

## What does the site search hold?
- No comment's or form's upload, and no file that belongs to a conversation, a note or the ERP (`pg_files_beyond_folder()`): the search knows only which folders a reader may view.
- Uploads are left out of every result by the query (`pg_search_items_live_sql()`); each index run, hourly ones too, starts by deleting such rows (`pg_search_index_drop_beyond()`). A site need not act.

## Which copies keep the attachment mark?
- A pasted copy, the .xlsx copy of an .xls, and an archive holding any upload have `files.attachment = 1`, so `get_file.php` keeps them to whoever may edit their folder (#1989, `workflow/decisions-made-files.md`).

## Tests?
- `tests/file_open_test.php`: the answer for six people, the paste and the folder archive run, every door asks first. `tests/file_copy_gate_test.php`: the marks, the picker, files in the object store.

Related: platform/binned-file-keeps-its-rule.md, platform/chat-attachment-access.md, workspace/workspace-file-address-gate.md, designer/site-search-document-text.md, commerce/product-form-uploads.md
