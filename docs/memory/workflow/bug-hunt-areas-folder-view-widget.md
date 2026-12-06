---
name: bug-hunt-areas-folder-view-widget
description: Bug hunt of the Folder View system widget (includes/fn/widgets_folder_view.php, PR #14154): what was read, the three faults fixed, what read clean
---

## What was read?
- `includes/fn/widgets_folder_view.php` with `tests/folder_view_widget_test.php`, set against the classic `get_folder_view_screen_content.php`, and what they lean on: `check_view_access()`, `pg_preview_as_view_access()`, `get_access_control_type()` (the bin resolves private), `get_page.php`'s archived and bin refusal, `get_file.php`'s refusals, `pg_page_draft_folder_id()`, `pg_workspace_folder_id()`.

## What was fixed?
- The Recycle Bin and its folders were listed with their pages to staff and to a user with view rights on a private folder sent to the bin; the links answered 410. Now left out like an archived folder, in the widget and the classic page.
- The Drafts folder (unpublished and scheduled pages) was listed to staff in a folder view of the top folder. Left out the same way.
- The Workspace's folder listed conversation and note file names to staff, who pass every private folder though `get_file.php` refuses them those files. Left out the same way.
- With files on, `dkim.key` (registered in a public folder by older installations) was listed with a link that answers 404. `pg_fv_files_sql()` leaves it out.

## What read clean?
- Sort order (folders by `folder_order`, name; pages by name; files by name), as the classic page.
- Access per folder (public, guest, registration, membership, private) with the classic "always grant registration and guest" rule; a folder the visitor may not view keeps its sub-folders for the levels.
- Escaping: row and static values pass `pg_sw_escape_token_values()` once; addresses go through `encode_url_path()`.
- The shown page left out at every level; the start page link; the flags; the Preview's Empty and Long cases.

## What was left?
- Nothing open. The hidden page types list is the classic one; adding newer step-only types would be a behaviour choice, not a fault.

Related: docs/memory/designer/folder-view-widget.md, docs/memory/workflow/bug-hunt.md
