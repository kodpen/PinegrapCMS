---
name: api-affiliate-approve
description: POST /affiliates/{id}/approve (customers:write) through pg_affiliate_approve(), its 409 answers, the Affiliate object
module: contacts
---

## How is an affiliate approved over the API?
- `pg_affiliate_approve($contact_id, $user_id)` (`includes/fn/contacts.php`): keeps or makes the code (`pg_affiliate_approval_code()`), marks the contact approved, audits, gives the key code for the affiliate group offer (`pg_contact_form_affiliate_key_code()`), opens the closed key codes of the code (`pg_affiliate_codes_switch()`), sends the welcome e-mail
  (the code goes through the session, as the sign-up form's welcome reads it) and announces `affiliate.approved` (`pg_affiliate_approved_event()`).
- `approve_affiliate.php` calls it; the contact form's tick announces the event too but sends no welcome, as before.
- Route `affiliates.approve`: `POST /affiliates/{id}/approve` (contact id), **scope `customers:write`**, not `commissions:write`: `approve_affiliate.php` asks for the contacts right, and the API never opens more than the owner's screens do. The customers row rule applies (`api_customer_reachable_or_fail()`).
- 409 `affiliate_already_approved`: `pg_affiliate_approve()` itself refuses an approved contact (returns `'already_approved'`, conditional UPDATE so two approvals at once send one welcome), the screen shows a notice for the same answer (PR #5741); 409 `affiliate_program_off`; 422 without an e-mail address.
- Answers `Affiliate` (id, email, affiliate_name, affiliate_code, approved, commission_rate as per cent: the contact's own, or the program's default while it has none, as an order earns it; it answered 0 for the default before). The rate, name and code stay the contact screen's (`POST /customers/{id}` leaves affiliate fields alone).

## Which event?
- `affiliate.approved`; a new application is `affiliate.applied`. Fields, moments and who receives them: `api-affiliate-events.md`.

## Tested?
- `tests/api_commissions_test.php`: the route and scope, the affiliate object, the event payloads.

Related: docs/memory/api/api-commission-writes.md, docs/memory/api/api-affiliate-events.md
