---
name: bug-hunt-areas-flow-contact-mail-person
description: Bug hunt of the flow's contact group box and the e-mail box to the record's person (2026-12-08): two contact group faults fixed, the e-mail box read clean
---

## What was read?
- `includes/workspace/flow_contact_group.php` and `flow_mail_person.php` with their tests; read only: the run and Try hooks in `steps.php`, `ws_scheduled_mail()`, `ws_events_record_of()`, `ws_step_record_get_read()`, `pg_announce_contact_group_members()`, the API's member door.

## What was fixed?
- A contact group box whose contact is a value (such as `{{trigger.contact_id}}` or an earlier box's `contact_id`) filled in empty added or removed the person of the run's record, maybe another contact. Cause: `ws_step_contact_group_do()` read an empty filled text as "the run's record". Now the check's action carries `named`; such a box fails with "No contact the flow's owner reaches was found." (`ws_step_contact_group_from_run()`).
- On a site with more than 300 hand groups, a box whose group sorts past the 300th name failed each run with "Choose a contact group filled by hand that you may change.". Cause: `ws_step_contact_group_check()` looked the group up in the canvas's list, `LIMIT 300`. Now it reads its one group with the same rule (`ws_step_contact_group_reach_where()`).
- Tests: `tests/workspace_flow_contact_group_test.php`.

## What read clean?
- The e-mail box to the record's person: the record read with the owner's rights for each kind (order, form, booking, contact, received mail by its channel), the address validated, marketing refused without `contacts.opt_in`, on an İYS refusal or a blocked address, the group opt-out of a joined run, the footer and List-Unsubscribe through `ws_scheduled_mail()`, the same checks in Try.
- The contact group box's consent: only the membership row is written; joins are announced with the flow's id; a group switched to rules is refused as it runs.

## What was left, and why?
- A run about a cart quote, or a `ticket.checked_in` run, has no person for either box (`ws_flow_mail_person_source()` names none), though the quote has a contact. A new record kind is a product choice, not a fault; not opened as an issue.
