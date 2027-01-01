---
name: mail-api-mailboxes
description: The mailboxes a caller may send from over the Workspace API and MCP (GET /workspace/mail/mailboxes), and the three refusals of a mailbox that cannot be sent from
---

## How does an application find the mailbox of a new mail?
- `GET /workspace/mail/mailboxes` (`workspace.mail_mailboxes.list`, tool `workspace_mail_mailboxes_list`, scope `workspace:read`, `includes/workspace/api_mail_drafts.php`): each mailbox's `id`, `name` and `address`, nothing else (`WorkspaceMailbox`). An empty list is an answer, no error; 503 before 11.0.185.
- Its `id` is the `box_id` of `workspace.mail_drafts.create` and `workspace.mail_messages.send`.
- Why (#24245): an application had to send `box_id` and no tool gave it, so it guessed numbers. `GET /auth/me` did not change (architect, 2027-01-01): a reading tool of its own, under the permission that already reads mail.

## Which mailboxes are listed?
- Those of `ws_mail_send_boxes()`, the New e-mail form's question, held to the caller's reach by `ws_mail_send_boxes_within($viewer, $reached)`. A new mail's draft (`ws_mail_draft_create_check()`) asks the same function: what is listed can be drafted from, and nothing else.
- Left out, without a word that they exist: a mailbox switched off, one that cannot send, one whose channels the person may not write in, one of whose channels the caller reaches none.
- An application key gets its person's, since it keeps drafts from any of them; from which it sends by itself is `mail_send` of `GET /auth/me` (`app-mail-send.md`). Claude's own key gets those of the channels Claude may be asked in (`ws_api_mail_draft_reach()`).

## What does a refused mailbox say?
- `ws_mail_box_refused($site, $own)` (pure, `mail_send.php`) tells three cases apart; `ws_mail_box_refused_text()` has the words:
  - `site_none`: "This site has no mailbox yet; add one in Site Settings › E-mail › Mailboxes." for who holds the Workspace settings right, else "…; an administrator can add one." A WhatsApp or SMS line is not a mailbox here; one switched off is.
  - `own_none`: "There is no mailbox you may send from."
  - `not_own`: "You cannot send from this mailbox.", the same for a number that does not exist. Over the API it also names the list (`ws_api_mail_box_refused_text()`).
- A draft answers 422 `validation_failed` on `box_id`, a send 403 `forbidden` on `box_id`. The panel's New e-mail says the same sentences without the API's address (`ws_mail_send_check()` puts them in `detail`).

## Tests?
- `tests/workspace_mail_mailboxes_test.php`. Run over `mcp.php` on a sandbox as a sign-in connection: no mailbox, none for the person, two (2027-01-01).

Related: docs/memory/workspace/mail-drafts.md, docs/memory/workspace/mail-send-scope.md, docs/memory/api/mcp-skills.md
