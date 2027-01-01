---
name: mail-phone-overview
description: Where to start with WhatsApp and SMS conversations in the Workspace (mail_phone.php): which memory file holds what of the ingest, the answer, the list, the API, media and the settings card
---

## Which file holds what?
- A message in, its box and Channel field: `mail-phone-conversations.md`; whose open conversation it joins: `mail-phone-number-holder.md`; a number on several contact cards: `mail-phone-shared-number.md`.
- The answer by WhatsApp: `mail-phone-reply.md`; by SMS: `mail-sms-reply.md`.
- Every other part has a file `mail-phone-<topic>.md`: `php tools/memory_search.php --folder=workspace mail phone <topic>`.
- How a provider's SMS arrives: `platform/sms-incoming.md`; Meta's webhook: `platform/whatsapp-webhook-events.md`.

Related: docs/memory/workspace/mail-tables.md
