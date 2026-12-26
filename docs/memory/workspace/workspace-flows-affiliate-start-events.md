---
name: workspace-flows-affiliate-start-events
description: Can a flow or scheduled action start when an affiliate applies or is approved? affiliate.applied and affiliate.approved: labels, record, right, outputs, the merge of the contact, the recipe that fits
---

## Can a flow start when somebody applies to the affiliate program, or is approved?
- Yes: "An affiliate applies" (`affiliate.applied`) and "An affiliate is approved" (`affiliate.approved`), in the start box, the quick setup's Customers area, a scheduled action's event list and a flow's leave rules. Before, only applications (webhooks) heard them.
- Listed while the affiliate program is on (`AFFILIATE_PROGRAM`), as other optional parts are listed once they are set up. Which moment announces which of the two: `api/api-affiliate-events.md`.

## What is the run about, and who may choose them?
- The contact (payload `id`), so an e-mail, SMS or contact group box reaches the applicant; right `contacts`, no filter.
- Outputs: `affiliate_code` and `affiliate_name` (empty when none was given).

## Is a channel that watches the contact told?
- No line is written (`ws_events_watched()` unchanged), as for every contact event but "A contact is changed".

## Is there a ready-made quick flow?
- "Look at a partner application": a task and a notice. No e-mail: `affiliate_sign_up_form.php` writes to the applicant itself.

## What must a new event about a contact not forget?
- `pg_contact_event_names_contact()` (`includes/fn/contact_merge_move.php`): the event's own `id` is a contact's, so a waiting run follows a merge and an erasure finds it (`core/contact-holders-flow-runs.md`).

Tests: `tests/workspace_affiliate_start_events_test.php`.
Related: docs/memory/api/api-affiliate-events.md, docs/memory/workspace/workspace-flows-people-content-start-events.md
