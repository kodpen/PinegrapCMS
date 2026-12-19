---
name: campaign-profile-flow-hunt
description: Bug hunt of the converter of e-mail campaign profiles into flows and its dry run (campaign_profile_flow.php, 2026-12-19): what was fixed, what read clean, what was left
module: campaign_profile_flow
---

## What did the hunt read?
- `includes/fn/campaign_profile_flow.php`, `tests/campaign_profile_flow_test.php`, the profile's own scheduling in `create_auto_email_campaigns()` (`includes/fn/mail.php`), the Wait box (`ws_flow_delay_*()`), the e-mail box's settings and checks, the publish check the switch writer meets.
