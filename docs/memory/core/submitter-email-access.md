---
name: submitter-email-access
description: How a member gets a submitted form's rights by e-mail address (submitter or watcher) and why a blank address never matches
module: forms
---

## When does an e-mail address give a member a submission's rights?
- When the member's stored address equals the submission's connect-to-contact e-mail field (`form_fields.contact_field = 'email_address'`), letter case aside, or a `watchers` row for that item carries the member's address.
- Checked in `add_or_remove_watcher.php`, the form item view and its edit post (`pg_submitted_form_item_view_sees_record()`, `includes/forms/submitted_form_form.php`), the three comment-attachment paths of `get_file.php`, and `add_comment.php` (posting a comment to a record whose page has submitter security).
- A form list's viewer filter (submitter and watcher audiences) matches by address too: the classic list view (`get_form_list_view.php`), its RSS feed (`get_page.php`) and the designed list widget (`_render_system_widget_form_list()`), all through `pg_viewer_email_match_sql()` ([[form-list-viewer-filter]]).

## Why must a blank address never match?
- A submission without an e-mail field has no `form_data` row (null), and a watcher added by user id has `email_address = ''`. The old `mb_strtolower(USER_EMAIL_ADDRESS) == mb_strtolower($submitter)` turned null into '' and let a member with no stored address view any such submission and its attachments; `email_address = ''` matched every user-id watcher row likewise (and `mb_strtolower(null)` is deprecated on PHP 8.1).
- Fix (#5015 for the watcher handler, #5100 for the form item view and file access, #6992 for posting a comment, where the old comparison let such a member comment on any such submission): the submitter check is `pg_email_address_matches()`; a watcher lookup by address adds `AND (email_address != '')`.
- The list readers compared the contact e-mail field and `watchers.email_address` with the viewer's address in SQL, so a member with no stored address saw every record with an empty contact e-mail and every record anybody follows by user id (#13977). `pg_viewer_email_match_sql($column, $address)` gives `(TRUE = FALSE)` for a blank address, else the comparison plus `$column != ''`.

## Where does the helper live?
- `pg_email_address_matches()` sits in `includes/authentication.php` (moved from `includes/fn/auth.php` in #5100) because `get_file.php` never loads `includes/fn/` ([[get-file-shared-code]]). Pure PHP, within that file's contract.
- `pg_viewer_email_match_sql()` sits in `includes/fn/forms.php`; it is SQL for readers that load `includes/fn/`.
- Tests: `tests/watcher_email_match_test.php`, `tests/submitter_email_match_test.php`, `tests/form_list_viewer_email_test.php` (the clause and that each list reader uses it).
