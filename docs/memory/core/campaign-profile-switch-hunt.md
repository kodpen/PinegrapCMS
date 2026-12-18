---
name: campaign-profile-switch-hunt
description: Bug hunt of switching e-mail campaign profiles to flows (includes/fn/campaign_profile_switch.php and its callers, 2026-12-18): what was fixed, what read clean, what was left
module: campaign_profile_switch
---

## What did the hunt read?
- `includes/fn/campaign_profile_switch.php`, its callers in `job.php`, `ws_events_start()`, the bell in `includes/notifications.php`, and `tests/campaign_profile_switch_test.php`.
