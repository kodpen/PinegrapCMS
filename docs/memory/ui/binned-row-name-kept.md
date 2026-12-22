---
name: binned-row-name-kept
description: Edit Page, Edit Theme, the page toolbar, lists, pickers and reports show a page, theme or folder in the Recycle Bin under its own name, never pgbin_<id>_; no rename until it is restored
---

## Under which name is a binned page or theme shown and edited?
- Its own. `pg_row_shown_name($name, $id, $folder, $bin)` (`includes/fn/auth.php`) for a row sent to the bin itself: Edit Page and Edit Theme (Name field, breadcrumb, log lines, the theme's Export file name), Edit Layout, Generate Layout, the form designer (`view_fields.php`), the Pages list's archived view and the Themes list. The database keeps the parked name.
- `pg_row_own_name($name, $id)` for a folder (the lists' Folder cell, "<name> (in the Recycle Bin)" in the Folder field) and for a page another one links to (Next Page and Skip Page in Edit Page's Summary and in the page toolbar's Page Information). The link's address stays the stored one.
- The toolbar on a site page: `toolbar.php` (heading) and `pg_page_info_block()` (panel) with `pg_row_shown_name()`, escaped.
- A new screen that prints `page_name` or `folder_name` of a stored id does the same, as text only: what is stored, posted or linked keeps the parked name. The Site Log keeps it too.

## Which other places show the own name?
- Dashboard: the Forms card and the goals. Visitor statistics: the content and speed tables (`pg_visitor_label_content_rows()`) and Clicks.
- Lists: submitted forms (Page), menu items (Link), users (Start Page, folders), products (Start Page, private folder, E-mail Page), courses, waiting content changes.
- Choices: Fediverse forms and folders, lead score pages, a course's folder and pages, audience conditions (folder, form), the Workspace's form rule.
- Bell rows and texts of content changes and prototype comments, a Workspace flow's e-mail step, a page linked in a message, the signature receipt. The Workspace's other places: docs/memory/workspace/binned-names-in-workspace.md.
- `pg_page_record_name()` adds "[IN RECYCLE BIN]" and is for a record's stored page (e-mail campaign profiles).

## Can it be renamed there?
- No. The Name field is read only with, under it, "This page is in the Recycle Bin. To rename it, restore it in the File Manager first." (Edit Theme: "This theme is …").
- The save refuses it right after the folder: `pg_binned_row_renamed()`. The own name and the parked one both mean no change; the save then writes the stored name again, so the file on the disk is not renamed either. A form opened before the row went to the bin is refused for its old folder first and comes back with the own name.
- "Send visitors of the old address here" is not drawn for a binned page.
- Quick edit: no name field on such a row of the Pages or Themes list, and the server refuses it with the same sentence.
- A page or theme carried in with its folder has its own name and no bin record; it can still be renamed.
- Symptom before: the field and the breadcrumb showed `pgbin_12_about`, and another name typed there was saved: the row lost its parked name in the bin.

## Which editors open no binned file?
- Edit CSS, Edit JS, the text file editor and the Theme Designer answer "Record not found." (`pg_design_files_bin_where()`), so Edit Theme draws no "Edit Theme" / "Edit CSS" button for one. The Theme Designer opened them before: Save wrote over the binned file and its copy went into the bin with no record.
- Duplicate refuses a page in the bin (`duplicate_page_f.php`); the page picker names it by its own name.

Tests: `tests/binned_row_own_name_test.php`.
Related: docs/memory/ui/binned-folder-kept-on-edit.md, docs/memory/core/explorer-bin-own-names.md
