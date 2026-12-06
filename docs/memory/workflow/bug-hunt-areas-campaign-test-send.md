---
name: bug-hunt-areas-campaign-test-send
description: The bug hunt of Edit Campaign's "Send a test to me" (2026-12-06): what it found and fixed, what read clean
---

## What did the hunt read?
- `includes/fn/campaign_test_send.php`, the test part of `pg_campaign_content_card()` and the `send_test` branch of `edit_email_campaign.php`, with `tests/campaign_test_send_test.php`.
