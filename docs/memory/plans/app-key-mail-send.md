---
name: app-key-mail-send
description: Plan app-key-mail-send: an application key sends Workspace e-mail without approval under a permission of its own, per application and mailbox, with a daily limit
---

## What is built, and why?
- Owner (2026-12-01, agent channel poll 8, `workflow/decisions-made-product-130.md`): an application key may send e-mail by itself, to any address, when its application was allowed to: per application, per mailbox, off by default, turned on through a confirmation that says what is allowed, with a daily limit and a Site Log line.
- Today a key never sends (`ws_api_mail_send_gate()`, `workspace/mail-send-scope.md`); it keeps drafts. That stays the rule for every application not allowed.
- No general "do everything without approval" switch is built: an ability closed to keys is opened one by one, as a named permission (the same decision file).

## What is stored? (architect, 2026-12-01; API expansion is the architect's)
- `api_apps.mail_send_boxes` TEXT NOT NULL (ids of `ws_mail_boxes`, comma separated; empty = not allowed) and `api_apps.mail_send_daily` INT UNSIGNED NOT NULL DEFAULT 0.
- `ws_mail_items.sent_app_id` INT UNSIGNED NOT NULL DEFAULT 0: the application an outgoing mail was sent by; the day's count reads it.
- One migration step in the open version, with `install_add_column()`.

## Which steps are there?
- MS1 the rule and the gate, MS2 the screen, MS3 what people and agents see, MS4 close-out: `app-key-mail-send-steps.md`.

## What stays closed?
- Routes marked `moves_money`, user and account management, `ws_api_person_only()` answers (read marks, joining, clearing a channel): no permission opens them here.
- Pinegrap AI and model assistants keep drafts: they hold no key.
- An agent's channel tier (`workspace/agent-risk-tiers.md`) does not open sending; only this permission does.

## Order
- MS1, MS2, MS3, MS4, one after the other; MS1 changes nothing a site can reach until MS2 writes the columns.
