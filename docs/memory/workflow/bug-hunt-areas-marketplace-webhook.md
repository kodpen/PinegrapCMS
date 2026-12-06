---
name: bug-hunt-areas-marketplace-webhook
description: Bug hunt of the marketplace webhook receiver (marketplace_webhook.php, includes/api/outbound/webhook_receiver.php), 2026-12-06
---

## What is looked at?
- `marketplace_webhook.php` and `includes/api/outbound/webhook_receiver.php`, with the functions they call only for the receiver, and their tests.
