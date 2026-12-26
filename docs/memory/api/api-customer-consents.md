---
name: api-customer-consents
description: GET /customers/{id}/consents (the consent_log rows of a customer and its accounts) and the customer.consent_changed webhook announced by pg_consent_log_record(); what is left out and why
---

## What does GET /customers/{id}/consents answer?
- Route `customers.consents`, scope `customers:read`, handler `api_customers_consents()` (`includes/api/resources/customers.php`), object `Consent` (`api_consent_schema()`): id, channel, purpose, status, source, submission_id, created_at, created_at_unix.
- Rows of `consent_log` whose `contact_id` is the customer or whose `user_id` is an account with `user.user_contact` = the customer, newest first by the answer's time, then id, cursor paged by both (a row may be written later with an earlier time: an İYS pull, the upgrade's copy). The latest row of a channel and purpose is the answer that stands; the route does not fold them.
- Left out: cookie notice answers (a visitor's browser, not the customer) and the row's ip and user_agent (kept on the site as evidence, not handed to applications).
- Row rule: `api_customer_reachable_or_fail()` like every customers route (`tests/api_customers_test.php` counts them). No `consent_log` table → empty list.
- The plan called it `/contacts/{id}/consents`; the API names contacts "customers", so it sits beside `/customers/{id}/wishlist`.

## When is customer.consent_changed sent?
- `pg_consent_log_record()` (`includes/fn/privacy.php`) calls `pg_announce_consent_changed()` (`includes/fn/events.php`) after every row it writes, so every writer (sign-up, account, unsubscribe, checkout, forms, double opt-in, the İYS pull, staff and applications) announces without its own line.
- Payload: `id` (the customer) and `consent` (id, channel, purpose, status, source, created_at). A row kept under the account alone names the account's `user_contact`.
- Who said it is `consent.source`: `panel` is staff's answer on the contact, `api` an application's own write, `iys` İYS's, any other the customer's own (`signup`, `checkout`, `account`, `unsubscribe`, `form`, `message`, `complaint`). An application that writes `opt_in` hears its own change back with `api`. A flow's start box reads it as `consent_source`.
- `form:<number>` is a box ticked in that submission and recorded later by staff (`core/lone-box-people-list.md`), with the tick's day; the route gives its number as `submission_id`, null for any other source, the webhook only the source.
- One event an address: the contact edited, not the others of its address that follow. Opt-In/Opt-Out Selected announces each address whose answer changed (2,000 contacts: 4.9 s, one queue row a contact and subscription).
- Quiet (`pg_consent_changed_event()` returns null, tested in `tests/customer_consents_test.php`): cookie answers, `pending` rows (a double opt-in waiting for its confirmation), source `import` (bulk path, `api-webhook-events.md`), source `erasure`, a file's no for a contact on file (`'announce' => false`), and a row with no customer record.

Related: docs/memory/core/staff-answer-consent-rows.md, docs/memory/core/consent-log-writers.md, docs/memory/api/api-webhook-events.md, docs/memory/platform/iys-client.md
