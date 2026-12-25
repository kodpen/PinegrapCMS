---
name: api-form-reply
description: The API reply to a form submission under forms:reply (a person's connection only, the Reply card's checks, dry_run), GET …/replies, answered, MCP forms_submission_reply
module: form_reply
---

## Why may the API send a reply?
- Architect (2026-11-29): the owner's rule for mail sent by a connection (`workspace/mail-send-scope.md`): a person's connection sends in that person's name under a scope of its own; an application key never sends.

## What is the scope?
- `forms:reply`, row "Reply to forms" ("E-mails a reply to whoever sent a form, in your name, at once"), group `forms_reply` of `api_scope_groups()`, a write with no read. Never part of `forms:write`.
- `api_owner_scopes()` gives it with `forms:write` (role below 3 or the forms right). An OAuth connection holds it only when the person ticks it. Not in `api_plugin_writes()`; a devices session is not given it by `api_device_scopes_adjust()`.

## What does the send check, in order?
- `api_form_submission_reply()` (`includes/api/resources/form_reply.php`): no device (an application key) is 403 forbidden "Only the person, signed in on a device or through a connection, can send a reply; …"; the submission and its form's folder (`api_form_submission_owned()`, 404); the Reply card's right (`api_form_reply_card_right()`: role below 3 or the forms right, else 403).
- Then `pg_form_reply_check()`, the card's own checks and words: `message` empty or over 10000 characters 422 on `message`; no address 409 `no_address`; a conversation on the site 409 `conversation_on_site`.
- `dry_run` answers `to` masked (`pg_comments_mask_email()`, j***@example.com) and `subject`, and sends nothing.
- `pg_form_reply_send()` with the connection's person, the card's e-mail with its quote (`data/form-reply-mail-quote.md`; `dry_run` shows no body, so no quote), written into the support request too (`data/form-answer-both-places.md`): the mailer's refusal 502 `mail_not_sent` with its words; a row not kept after a sent mail 500 `server_error` saying it was sent. 201 with FormSubmissionReply {id, submission_id, message, user_id, name, sent_at}.

## What reads the replies?
- `GET /forms/{id}/submissions/{submission_id}/replies` (`forms:read`): `pg_form_reply_rows()`, newest first, one page; `name` the account's name now, else the one kept on the row.
- FormSubmission's `answered` (bool): `pg_form_answered_sql()` in `api_form_submission_select()`, the Submitted Forms screen's "Answered".
- `GET /comments` still leaves replies out (`data/form-reply-rules.md`).

## What does MCP say?
- Tool `forms_submission_reply` (destructive by the annotation): `pg_mcp_tool_guidance_own()` says it e-mails a person outside at once in the user's name and cannot be taken back, to send only what the user asked for and with `dry_run` first.

## Tests?
- `tests/api_form_reply_test.php`, `tests/form_reply_test.php`, `tests/api_forms_test.php`. No route was called against a database or a mail server.

Related: docs/memory/data/form-reply-rules.md, docs/memory/ui/submitted-form-reply-card.md, docs/memory/workspace/mail-send-scope.md
