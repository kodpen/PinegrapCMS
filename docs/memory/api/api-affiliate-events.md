---
name: api-affiliate-events
description: affiliate.applied and affiliate.approved: which moments announce them, which of the two the affiliate sign-up form gives, their fields, who receives them, what is open
module: contacts
---

## Which events are announced, and when?
- `affiliate.applied`: an application sent on the affiliate sign-up form is stored and waits for approval, a new one or a changed one. `affiliate.approved`: the Approved switch went on (Approve Affiliate, Edit Contact, the API, an import that updates the contact, the sign-up form's automatic approval), or Create Contact saved the contact with it on, after its `customer.created`. A contact an import creates as approved announces neither.
- Both carry id (contact), affiliate_code, affiliate_name (null for none); scope `customers:read`; `pg_affiliate_applied_event()` and `pg_affiliate_approved_event()` (`includes/fn/contacts.php`).
- Before, a new applicant was found only by asking `GET /customers?affiliate=not_approved`, an automatic approval not at all.

## Which of the two does the sign-up form announce?
- `pg_affiliate_sign_up_event($was_approved, $is_approved, $unchanged)`: one application, one event at most. The switch went on: `affiliate.approved`, never `affiliate.applied` before it. Left waiting: `affiliate.applied`. An affiliate approved before the send, and a waiting application sent again unchanged: none.
- "Unchanged" is the form's own comparison, the one that keeps the mails back (`commerce/affiliate-application-waiting.md`). A switched-off affiliate whose code has earned is never compared: each send mails the staff and announces.
- The classic page and the designed widget both post to `affiliate_sign_up_form.php`, so both announce. Last, after the writes and the mails; a failure there, a failed query too (`pg_error_throws()`), is logged and the applicant goes on.
- Nothing else announces `affiliate.applied`. A new contact is `customer.created` as well.

## Who receives them?
- Every subscription whose application holds `customers:read` (`api-webhook-event-scopes.md`). The customers row rule belongs to the routes: an event is not narrowed to contact groups.
- Flows and scheduled actions, while the affiliate program is on: `workspace/workspace-flows-affiliate-start-events.md`.

## What is open?
- An application and an approval that was switched off look the same in `GET /customers?affiliate=not_approved`. A stored application date would tell them apart: a new column, not asked for now.

## Tested?
- `tests/affiliate_applied_event_test.php`: which event a stored application gives, and where the form announces it. `tests/workspace_affiliate_start_events_test.php`: Create Contact.

Related: docs/memory/api/api-affiliate-approve.md, docs/memory/api/api-webhook-events.md, docs/memory/commerce/affiliate-sign-up-sent-again.md
