---
name: contact-groups-opt-in-hunt
description: Bug hunt of contact groups and e-mail opt-in (2026-12-13): Import Users keeps lists an address left, a group's delete releases campaign profiles and offer conditions; what read clean, what was left
module: contacts
---

## What was the area, and what was read?
- Contact groups and opt-in: `view_contact_groups.php`, `add_contact_group.php`, `edit_contact_group.php` (save, delete, the rule picker's role gate), `edit_contacts.php` (organize, opt-in, opt-out, delete), `import_users.php`, `includes/fn/audience_doors.php`, `includes/workspace/flow_contact_group.php`, the order doors (`billing_information.php`, `pg_order_complete_contact_groups()`), `validate_contact_group_access()`, `validate_contact_access()`, the user form's group grants.
- Skipped as read clean by earlier hunts: newsletter sign-up, double opt-in, preferences and one-click unsubscribe (`newsletter-hunt.md`), the API contact groups and customers (`api/api-contact-groups-hunt.md`, `api/api-customers-hunt.md`), Create/Edit Contact (`ui/contact-campaign-hunt.md`).

## What was fixed?
- Import Users put each new contact into the groups ticked for it with no opt_in row, read as subscribed: an address that had left a mailing list was mailed again. `pg_contact_import_keep_list_opt_outs()` (`includes/fn/contacts.php`) writes a row of 0 for each list the address left, as Import Contacts does (`pg_contact_import_list_opt_outs()`).
- Deleting a contact group (screen and API) left a "joined a contact group" campaign profile (`email_campaign_profiles.action_item_id`) and an offer's group condition (`offer_conditions.int_value`, type `contact group`) on its id. A reused id gave a new group the old one's welcome mail and discount. `pg_contact_group_kind_reference_rows()` lists both; `pg_contact_group_release_references()` sets them to 0 (no join heard, condition never met; the profile screen asks for a group again).
- Tests: `tests/contact_import_test.php`, `tests/contact_group_form_test.php`.

## What read clean?
- Organize Selected, Opt-In/Opt-Out Selected (whole address, audit lines), bulk delete; the User role's reach (only granted groups, a contact kept in one of them); the group save and delete, rule groups left to their rules; the flow box's reach and dynamic check; storefront doors through `pg_audience_door_join()`.

## What was left?
- Neither importer announces the joins it writes (`contact_group.members_changed`, `contact_group.joined`), so a "joined a group" profile or flow never starts for imported contacts; whether a bulk import should mail each one is a product question.
- A Workspace flow that names a deleted group in its contact group box keeps the id in its JSON config.

Related: docs/memory/core/newsletter-hunt.md, docs/memory/core/audiences-door-join.md, docs/memory/commerce/offer-group-condition.md
