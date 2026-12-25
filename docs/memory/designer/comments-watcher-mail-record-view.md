---
name: comments-watcher-mail-record-view
description: How a form record's record view limits the watcher e-mail: no mail for a record the view answers 404, a logged_in view needs an active user, submitter_only keeps its folder's rule
---

## When does a record view stop the watcher e-mail?
- A form record's thread (`submitted_form`) on a page with a record view sends no watcher mail while that view would answer the record with 404: `pg_comment_watcher_record_live($item_type, $record_state)` (pure) over `pg_comment_record_view_state($page_id, $item_id)` (`pg_sw_record_filter_state()`, no e-mail bypass). A page without a record view (a legacy form item view page) sends as before.
- Why: the e-mail page draws the record by id past the record view's filters ([[record-view-filters]] e-mail bypass), so a watcher who may open the page got a mail showing a draft. Fixed in #15370; the submitter mail and the staff mails keep the bypass.
- Architect (2026-12-13): a watcher gets no e-mail for a record whose page would answer 404 to the watcher; the sender's own mail and the staff mails keep the record view's e-mail bypass.

## Who gets it under a `logged_in` record view?
- A form record's thread on a page whose record view is `logged_in` counts as a page that needs a login, even in a public folder: `pg_comment_watcher_page_public($folder_type, $record_access)` (pure) over `pg_comment_record_view_access($page_id)`. Only a watcher tied to an active user gets the mail; a bare address and a disabled account get none.
- In `send_comment_email_to_watchers()` (`includes/fn/mail.php`) it replaces the plain folder check passed to `pg_comment_watchers_with_access()`; a disabled account is refused by `pg_comment_watcher_can_view()`.
- Architect (2026-12-13): under a `logged_in` record view watcher mail goes only to a watcher tied to a user who can log in; `submitter_only` stays as it is, its own rule already admits the record's watcher.

## Why does `submitter_only` not change?
- A `submitter_only` record view keeps its folder's rule: the view lets the record's watcher in by its own rule (the last condition of `pg_sw_submitted_form_visible()`), and a bare address there is the guest who sent the form in that session. Cutting it off would stop the mail of their own thread, so a hunt must not count it as a finding.

## How is it checked?
- `tests/comment_watcher_mail_test.php`: the record check, `pg_comment_watcher_page_public()`, and the access filter under each view (logged_in: only the active user; submitter_only and no view: every watcher of a public folder but a disabled account).
