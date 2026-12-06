---
name: bug-hunt-areas-messages-area
description: The bug hunt of the Communication area's tabs and gates (2026-12-05): the Incoming e-mail tab left out while its screen would refuse, what was read clean
module: messages_area
---

## What was read?
- `includes/fn/messages_area.php`: tabs, `pg_messages_gate_allows()`, `pg_messages_tabs_for_user()`, `pg_messages_mail_visible()`, the strip, the menu entries.
- Against each tab screen's own gate: `messages_mail.php`, `view_email_campaigns.php`, `messages_automatic.php`, `messages_templates.php`, `messages_sends.php`, `messages_surveys.php`, `messages_survey_results.php`, `messages_channels.php`, `messages_notifications.php`, `view_email_campaign_profiles.php`; menu row 9 in `includes/fn/output.php`.
- Test: `tests/messages_area_hunt_test.php` beside `tests/messages_area_test.php`.

## What did the hunt fix?
- The Incoming e-mail tab, the Communication row (whose first tab it is) and the pinned Incoming e-mail row were drawn while the unread marks' table `ws_mail_reads` was missing, and `messages_mail.php` then refused with "The workspace is not installed yet". `pg_messages_mail_visible()` now asks `ws_mail_reads_ready()`, as the screen and the dashboard's mail card already did.

## What read clean?
- Every other tab's gate matches its screen: Campaigns, Templates, Sends `validate_email_access()`; Automatic sends the e-mail rule or `pg_flows_user_may()`; Surveys role <= 2 or `pg_feedback_results_may()`'s contacts right (a role 3 user sent to Results); Channels and Visitor notifications role <= 2.
- The strip (left out under two tabs, `aria-current` on the open one, icons only under 576 px), the menu row's first address, New campaign only with Campaigns, every area screen marking row 9, `workspace_mail.php` keeping its words.

## What was left?
- `ws_mail_list_visible()` reads the first 50 mailboxes only: somebody who reads only a later box gets no tab. Outside the area (`includes/workspace/frame.php`), and a site with that many boxes is not known.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/ui/messages-area-mail-tab.md
