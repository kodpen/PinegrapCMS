---
name: submitter-email-access
description: How a member gets a submitted form's rights by e-mail address (submitter or watcher): only a proven address counts, a blank one never matches; every reader
module: forms, widgets, widgets_comments, application_decisions
---

## When does an e-mail address give a member a submission's rights?
- Only when the account's address is proven: `user.user_email_verified_at` above 0 ([[account-email-proven]]); 1 (the account existed at the upgrade) counts. Before the upgrade added the column every address counts. A watcher by user id and the person who sent the record signed in (`forms.user_id`) do not depend on it (#18390).
- Then: when the member's address equals the submission's connect-to-contact e-mail field (`form_fields.contact_field = 'email_address'`), letter case aside, or a `watchers` row for that item carries the member's address.
- Checked in `add_or_remove_watcher.php`, the form item view and its edit post (`pg_submitted_form_item_view_sees_record()`, `includes/forms/submitted_form_form.php`), the three comment-attachment paths of `get_file.php`, `add_comment.php` (posting a comment to a record whose page has submitter security), the designed record view (`pg_sw_submitted_form_visible()`).
- Also: an application's result block (`pg_application_result_html()`) and who is a watcher or manages the watchers in both comments blocks (`get_page_content.php`, `widgets_comments.php`).
- A form list's viewer filter (submitter and watcher audiences) matches by address too: the classic list view (`get_form_list_view.php`), its RSS feed (`get_page.php`), the form view directory (`get_form_view_directory_screen_content.php`) and the designed list widget (`_render_system_widget_form_list()`), all through `pg_viewer_email_match_sql()` ([[form-list-viewer-filter]]).

## Why must a blank address never match?
- A submission without an e-mail field has no `form_data` row (null), and a watcher added by user id has `email_address = ''`. The old `mb_strtolower(USER_EMAIL_ADDRESS) == mb_strtolower($submitter)` turned null into '' and let a member with no stored address view any such submission and its attachments; `email_address = ''` matched every user-id watcher row likewise.
- Fix (#5015 for the watcher handler, #5100 for the form item view and file access, #6992 for posting a comment, where the old comparison let such a member comment on any such submission): the submitter check is `pg_email_address_matches()`; a watcher lookup by address adds `AND (email_address != '')`.
- The list readers compared the contact e-mail field and `watchers.email_address` with the viewer's address in SQL, so a member with no stored address saw every record with an empty contact e-mail and every record anybody follows by user id (#13977). `pg_viewer_email_match_sql($column, $address)` gives `(TRUE = FALSE)` for a blank address, else the comparison plus `$column != ''`.

## Where do the helpers live?
- `pg_proven_email_address($user_id, $address)` gives the address when it is proven, else '' (which matches nothing), asked once per account and request; its pure rule is `pg_email_verified_at_counts()`. A new reader passes it to the two match helpers, never `USER_EMAIL_ADDRESS` itself. It sits beside `pg_email_address_matches()`.
- Not asked by what only tells the person something: the submitter's comment mail, and the watch box left out because that mail reaches the address.
- `pg_email_address_matches()` sits in `includes/authentication.php` (moved from `includes/fn/auth.php` in #5100) because `get_file.php` never loads `includes/fn/` ([[get-file-shared-code]]). Pure PHP, within that file's contract.
- `pg_viewer_email_match_sql()` sits in `includes/fn/forms.php`; it is SQL for readers that load `includes/fn/`.
- Tests: `tests/proven_email_address_test.php`, `tests/watcher_email_match_test.php`, `tests/submitter_email_match_test.php`, `tests/form_list_viewer_email_test.php` (the clause and that each list reader uses it).
