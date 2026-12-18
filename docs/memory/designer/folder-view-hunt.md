---
name: folder-view-hunt
description: Bug hunt of the Folder View widget and the classic folder view page: chat attachments listed, settings lost on conversion; what read clean
module: widgets_folder_view
---

## What was fixed?
- Files on: a panel team chat attachment (`chat-<time>-<n>.<ext>`) was listed in the top folder with a link `get_file.php` refuses to everybody but the conversation's sides.
- Chat stores it with `attachment` = 0 in `pg_default_upload_folder('chat_upload_folder_id')`, the public top folder by default. `pg_fv_files_sql($id, pg_fv_chat_ready())` now leaves out every file of a `backend` conversation's `chat_messages.attachment_file_id`, in the widget and the classic page (`platform/chat-attachment-access.md`).
- "Convert to design elements" on a classic folder view page built the widget with Include Pages on and Include Files off whatever the page said: `_pg_widget_type_facts()` read no `folder_view_pages` row, and `_swTypeDefaults()` filled the defaults. A files-only page then listed pages and no file. The row is read and seeded now (`pg_layout_widget_seed('folder view')`).

## What read clean?
- Widget and classic page agree: offline folders (bin, drafts, Workspace), archived folders and what is below them, the view check per folder (levels kept), hidden step page types, `page_search`, title else name, the page shown left out at every level, files order and leave-outs, links on `OUTPUT_PATH` with `encode_url_path()`.
- Settings fallback widget → row → defaults; the designer Preview's viewer rule (`pg_preview_as_view_access()`); the start page link.
- Sorting is the database collation's in both, so Turkish letters sort as the site's tables do.

## What was left?
- A classic page with no `folder_view_pages` row shows "neither pages nor files" while the widget defaults to pages on; the page form always writes a row, so no ordinary step reaches it.
- The Folder View settings panel shows Include Pages on and Include Files off for a widget whose keys are missing (read from the row on the site); only a widget made before the seed above has no keys.
