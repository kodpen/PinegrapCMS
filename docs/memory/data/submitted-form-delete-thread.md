---
name: submitted-form-delete-thread
description: What deleting a submitted form removes besides forms/form_data (comments, attachments, notifications, watchers, counters), the shared helper and the three delete paths.
---

# Deleting a submitted form

## What does a form record delete remove?

`forms` and `form_data` rows, the record's uploaded files, its signatures
(`pg_signature_delete()`), its view rows (`pg_sfv_delete_views()`) and, through
`pg_comment_delete_record_thread()` (`includes/fn/comments.php`), everything
that names the record as `item_type = 'submitted_form'`, `item_id = <id>`:
`comments` (on every page), their `notifications` (by `comment_id`), their
attachment `files` unless a comment outside the thread shares the `file_id`
(duplicated pages copy it), `watchers`, `allow_new_comments_for_items`, and
`submitted_form_info` by `submitted_form_id`.

The rows its Record rows fields list are deleted with it, each the same
way (`designer/collection-rows-delete-history.md`).

Its e-mails (sender, administrator, double opt-in) and WhatsApp message that
still wait leave their queues: `pg_submitted_form_mails_drop()`
(`includes/fn/form_mails.php`), found by `source` / `reference`
`form:<id>`. One being sent, sent or given up stays (#19139), except after an
erasure (`core/erasure-sent-copies.md`).
The erasure and the retention rule call it too, also for a submission they
keep for other people's answers: a waiting e-mail quotes the erased texts.

Its unpaid fee order goes with it, a paid one stays
(`designer/custom-form-fee-record-deleted.md`).

Its contact stays, unless Delete Selected was told otherwise
(`ui/submitted-form-delete-contacts.md`).

## Which paths delete a form record?

`edit_submitted_form.php` (Delete button), `delete_submitted_forms.php` (bulk),
`view_submitted_forms.php` (list delete) and the external API
(`DELETE /forms/{id}/submissions/{submission_id}`) all call
`pg_submitted_form_delete()` (`includes/fn/submitted_form_writes.php`), which
also announces `form.submission.deleted`. The import undo
(`pg_import_unwrite_record()`) keeps its own delete, without the files.
`tests/submitted_form_delete_comments_test.php` checks the screens.

The erasure of a person and the retention rule for form submissions delete
the row through the privacy engine; `_pg_privacy_erase_apply_forms()`
(`includes/fn/privacy.php`) takes the thread, bell and view rows first. A
submission other people answered on a public page is kept there with its
thread (`core/erased-member-topic-stays.md`).

## Why?

No foreign key ties these tables to `forms`. Before #4803 the comments of a
deleted booking or reservation (private messages) stayed in the database and
in Panel › Comments with no page or record link. Comments orphaned before the
fix are not cleaned by a migration.
