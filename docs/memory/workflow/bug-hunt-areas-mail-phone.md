---
name: bug-hunt-areas-mail-phone
description: Bug hunt of Workspace phone conversations (mail_phone.php, 2026-12-05): WhatsApp and SMS kept in the mail tables; what it fixed and what read clean
---

## Which area was read?
- `includes/workspace/mail_phone.php`: a number matched to its open conversation or a new one, status, holder, notices, the known customer line; with its tests.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/workspace/mail-phone-conversations.md
