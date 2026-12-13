---
name: contact-group-form-hunt
description: Bug hunt of the contact group form (Create/Edit Contact Group, 2026-12-08): the description cut at its line breaks and the references a deleted group left fixed, what read clean, what was left
module: contacts
---

## What did the hunt read?
- `includes/forms/contact_group_form.php`, `add_contact_group.php`, `edit_contact_group.php` (save, delete, sent-back form, rule card, minimum order card, the `request=pick` endpoint), `tests/contact_group_form_test.php`, against `liveform.class.php` (trim, radio and checkbox state), `validate_contacts_access()`, `validate_contact_group_access()`, `view_contact_groups.php` and the API delete (`includes/api/resources/contact_groups.php`).

## What was fixed?
- A description typed to the box's limit with line breaks lost its end on save: the browser's `maxlength` 255 counts a line break once but posts it as CRLF, which the VARCHAR(255) column counts twice. `pg_contact_group_form_validate_description()` keeps line breaks as LF, then refuses a longer text (posted past the browser) with "The description can be at most 255 characters long." instead of cutting it. Both screens call it after the name check.
- Deleting a group (Edit Contact Group's Delete and `DELETE /contact-groups/{id}`) left its id in the site settings (registration, membership, affiliate group), custom forms (the form's group, both alternative pages' "If Contact Group") and products.
- Sign-ups and purchases were then linked to a group that no longer exists, and a server that hands the freed id to the next group gave that new group the old sign-ups, buyers and settings.
- Now `pg_contact_group_release_references($id)` (`includes/fn/contacts.php`) sets them to 0, which those screens already showed as no group. `pg_contact_group_reference_columns()` is laid against every `*contact_group_id` column of the install schema by the test.

## What read clean?
- Names are trimmed by liveform, so a name of spaces only is refused as empty; the duplicate check matches the API's (column collation, any case).
- Role 3 is refused on create; edit and delete need a row in `users_contact_groups_xref`; the rule picker answers only Manager and above; the token is checked on both posts; a field posted as a list is refused.
- The sent-back form keeps the name, switch, type radio, description, rules and minimum order; the type panel opens on first paint (`pgSyncCollapseSwitchers()`); Delete keeps `formnovalidate` and the server refusal while the group holds hand members.

## What was left, and why?
- An offer's "The customer is in the contact group" condition is now set to 0 on delete, and the offer applies to nobody (owner decision, product part 226, 2026-12-13); the Delete confirmation names those offers (`commerce/offer-group-condition.md`).
- Flow boxes naming a deleted group keep its id in their JSON config.
- A double opt-in link sent before the group was deleted still names its id (`core/form-double-opt-in.md`); rare, outside the form.
- A crafted post of a subscription type other than open/closed stores an empty enum value (only past the browser's radio); not a fault a user meets.
