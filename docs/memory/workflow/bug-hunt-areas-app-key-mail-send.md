---
name: bug-hunt-areas-app-key-mail-send
description: Third bug hunt of an application key sending e-mail under its own permission (2026-12-04): the gate, the sender and limits, Application Access's Advanced row, what people and agents see
---

## What was the area?
- The `[plan:app-key-mail-send]` PRs #12725, #12790, #12845, #12885: `includes/fn/app_mail_send.php`, the gate in `includes/workspace/api_mail.php` and `api_mail_drafts.php`, `includes/api/app_mail_send_view.php`, `GET /auth/me`'s `mail_send`. Start files `workspace/app-mail-send.md`, `api/app-mail-send-screen.md`.
- Read before by #12896 (`bug-hunt-areas-app-mail-send.md`) and #12906 (`bug-hunt-areas-app-key-mail.md`).

Related: docs/memory/workflow/bug-hunt.md, docs/memory/workflow/bug-hunt-areas-app-mail-send.md, docs/memory/workflow/bug-hunt-areas-app-key-mail.md
