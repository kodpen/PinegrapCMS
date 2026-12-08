---
name: mail-sender-tags
description: A tag a customer types in an incoming e-mail (<<@user:5>>) names nobody in the channel message or AI triage: ws_mail_untag() unwraps it until none is left
---

## What is done to a tag a sender types?
- A workspace tag written by hand in a mail's text, `<@user:5>` or `<#task:9>`, loses its brackets and stays as plain text `@user:5`, `#task:9`: it draws no mention chip or record tag and tells nobody. The whole mail stays as written in `ws_mail_items`.
- `ws_mail_untag()` (`includes/workspace/mail.php`) does it. `ws_mail_message_body()` (the channel message every incoming e-mail becomes) and `ws_mail_triage_plain()` (the words of Pinegrap AI's suggestion, `mail-triage.md`) call it.

## Why is the replace repeated?
- One pass of `preg_replace('/<([@#][a-z_]+:[0-9]+)>/i', '$1', …)` turns `<<@user:5>>` into the live token `<@user:5>`. Until PR #14474 (#14456) a mail with `<<@user:5>>` showed a live mention of that person in the channel. Now the replace runs until the text no longer changes; tests with `<<@user:1>>` and `<<<#channel:7>>>` in `tests/workspace_mail_ingest_test.php` and `tests/workspace_mail_triage_test.php`.
- `ws_mail_customer_line_text()` in `mail_route.php` (a new conversation's customer line) has its own loop since PR #14459; it can call `ws_mail_untag()` instead.

## Where is a tag removed rather than unwrapped?
- Places that drop the whole tag (`briefing.php`, `voice.php`, `calc.php`, `app_commands.php`) need no loop: removing `<@user:5>` from `<<@user:5>>` leaves `<>`, never a live token.
