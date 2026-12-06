---
name: bug-hunt-areas-ai-token-counter
description: Bug hunt of Pinegrap AI's daily token counter (includes/fn/ai_quota.php, ws_ai_quota_refresh(), the licence card and the settings row): what it found and what read clean
module: ai_quota
---

## What was read?
- `includes/fn/ai_quota.php`, `ws_ai_quota_keep()` / `ws_ai_quota_refresh()` in `includes/workspace/ai.php`, the licence card (`license_check('bar')`) and the Pinegrap AI settings row's facts line, with `tests/ai_quota_test.php`.
