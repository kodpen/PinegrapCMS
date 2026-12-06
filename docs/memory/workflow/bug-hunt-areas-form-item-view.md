---
name: bug-hunt-areas-form-item-view
description: Bug hunt of the classic form item view, its Edit Form Item View screen and the form view directory (2026-12-06): what was fixed, read clean and left
---

## Which area was hunted?
- `get_form_item_view.php`, `edit_form_item_view.php`, `get_form_view_directory_screen_content.php`, and where they lean on them `edit_submitted_form.php` (the item view's edit post), `get_form_list_view.php` and `get_page.php` (the pretty record address).

## What was fixed?
- Edit Submitted Form posted from an item view page with submitter security, set editable by any registered user, let a member edit or delete records the page refuses to show them (record ids count up).
- The page and the edit screen now ask one rule: `pg_submitted_form_item_view_sees_record()` over the pure `pg_submitted_form_item_view_record_visible()` (`includes/forms/submitted_form_form.php`); `pg_submitted_form_item_view_edit_refusal()` refuses `submitter_security = 1` without `can_see_record` (`core/form-item-view-edit-access.md`).
- The directory listed and counted incomplete records (Save for Later, a form waiting for its payment) that its lists leave out: it starts from `pg_form_list_view_complete_sql()` as the list does.
- On a list with Viewer Filter, a member without a stored e-mail address matched every record whose contact e-mail was empty and every watcher row added by user id; both clauses now need an address (`core/submitter-email-access.md`).
- A list whose page was deleted or sits in the Recycle Bin is left out of the directory: the bin reads as private, so every signed-out visitor was sent to sign in.

## What read clean?
- The item view's record lookup (its own form only, `?r=` a string), the edit link and in-place edit form against Edit Submitted Form's gate, office-use-only fields kept out of a non-manager's edit form, value escaping (rich text filtered), the Back link (`pg_safe_redirect_path()`), the new account block and the application result (this session or the submitter only), view counting after the access check.
- The directory's search (escaped LIKE), its summary links and headings, its per-list access check, the newest comment (published only).
- Edit Form Item View: the page must be a form item view, edit access to its folder and the custom form's.

## What was left?
- `get_form_list_view.php` and the classic list feed in `get_page.php` keep the same blank-address viewer filter clauses: #13977.
- `get_file.php` serves a secured item view's attachment without the session or custom-form-editor ways the page grants: stricter, not a leak.
- A visitor typing `^^field^^` into a value can move where the layout's next token is filled; only values the layout prints anyway.

## What was not run?
- No database or sandbox here: the rule is a pure function with unit tests, the rest source checks and `php -l`; no screen changes.
