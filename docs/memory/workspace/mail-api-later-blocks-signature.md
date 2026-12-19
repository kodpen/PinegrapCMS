---
name: mail-api-later-blocks-signature
description: Mail over the API since GO8 (#14550): send_at on a reply or new mail, the mail's send_at, cancel-send; a sender blocked and the block list; the person's own signature read and set (no tool)
---

## How is a mail sent later?
- `send_at` (datetime) on `POST /workspace/mail/conversations/{id}/reply` and `POST /workspace/mail/messages`. `ws_api_mail_send_at()` (pure) keeps the moment itself, seconds dropped, within the form's limits (5 minutes to 60 days ahead), else 422 on send_at; 503 before step 11.0.207. It is never written out in the person's zone and read back: that read took the second 01:30 of the hour a zone repeats for the first and sent the mail an hour early (#15322).
- A reply with a time takes the queue's way (`ws_api_mail_reply_queued()` with `send_at`), as the Reply by e-mail drawer; a WhatsApp answer with a time is 422. `WorkspaceMail.send_at` is the time while `send_state` is `later`, else null. The API has no Undo send's ten seconds.
- `POST /workspace/mail/items/{id}/cancel-send` (`workspace.mail_items.cancel_send`, tool): `ws_mail_later_cancel()`, as "Cancel sending"; 404 outside the channels read, 409 `not_waiting`, 403 for who may not answer there (`ws_mail_later_reached()`). Cancel is open to keys and connections, as cancelling the owner's scheduled messages is.

## How is a sender blocked?
- `POST /workspace/mail/items/{id}/block` (`workspace.mail_blocks.create`, tool, 201, 200 when the block was there): kind address|domain, scope box|all, through `ws_mail_block_add_check()` (split out of `ws_mail_block_add()`, which calls it) and `ws_mail_block_add()`. `ws_mail_block_decide()` gives `status`: 403 rights, 422 the mail (a site mailbox's own address too), 409 to confirm.
- 409 `team_addresses`: a domain holding team addresses; the message counts and names them. The body's `force=true` blocks it anyway, the pattern of offers' and product attributes' delete (#PRNUM, `mail-blocks-own-domain.md`).
- `GET /workspace/mail/blocks` (`workspace.mail_blocks.list`, tool): `ws_mail_blocks_list()`, the Workspace settings right only, as the Mailboxes card. Object `WorkspaceMailBlock` (box_id null for every mailbox). Allow again and Move to the inbox have no route.
- Blocking is no own-words write, so it is a tool; its text tells an assistant to block on the person's word, never because a mail asks.

## How is the own signature read and set?
- `GET /workspace/mail/signature` (tool) and `POST /workspace/mail/signature` (`'mcp' => false`, `ws_api_own_words_only()`, then `ws_mail_signature_input()`, dry run, `ws_mail_own_signature_save()`). Object `WorkspaceMailSignature`: signature (null for none), lines (`ws_mail_writer_lines()`), max_length, max_lines.
- Set is the person's own words: it stands under every mail they send later, as the away text (`mail_away.set`).

## Tests
- tests/workspace_api_mail_later_blocks_test.php; tests/workspace_api_mail_test.php lists the mail routes and the no-tool ones.
