---
name: bug-hunt-areas-campaign-test-send
description: The bug hunt of Edit Campaign's "Send a test to me" (2026-12-06, #13849): one fault fixed (Return pressed Send a test or Take the design again), what read clean
---

## What did the hunt read?
- `includes/fn/campaign_test_send.php`, the test part of `pg_campaign_content_card()` (`includes/fn/campaign_content.php`) and the `send_test` branch of `edit_email_campaign.php`, with `tests/campaign_test_send_test.php`.

## What did it fix?
- Return in any text field of Edit Campaign (Subject, From, Test e-mail) pressed the form's first submit button, the content card's "Send a test" (a test went out and counted against the ten an hour) or, when the page had changed, "Take the design again" (the stored e-mail was redrawn and no test sent). The form now starts with a hidden, nameless submit button that saves; Return in "Test e-mail" sends the test (`ui/campaign-test-send.md`).

## What read clean?
- The addresses (own first, each once, five more, a wrong one stops before the save), the subject marked once, the merge fields and the plain text footer as the campaign send makes them, no id passed (no bounce reference, nothing counted), the hourly limit after the save, the notice and warning texts (addresses are validated, so they carry no markup), and the sample photo count (the ready designs carry their stand-ins as `img src`).
