---
name: contact-form-refused-save
description: Create Contact / Edit Contact: an empty contact is refused, every refusal comes back on the form with what was typed, Create opens with "Not asked yet", Edit's title without a hanging colon
---

## What does a contact need?
- At least one of: first name, last name, nickname, company, e-mail address, business, home or mobile phone (`pg_contact_identity_fields()`, `includes/fn/contact_identity.php`); spaces only count as empty. Else "Enter a name, a company, an e-mail address or a phone number.", marked on First Name (`pg_contact_form_refusal_at()`, pure).
- Symptom fixed (CT1): Create Contact saved an empty form and announced it to connected apps as a new contact (`pg_announce_contact_created()`).
- An old empty contact opens as before; its save is refused until one of them is typed. A contact made in the Workspace is held to it too; what the other doors ask: `core/contact-identity-doors.md`.
- The list's quick edit refuses a cell change that empties the last of these fields, with the same text (`pg_contact_quick_leaves_empty()`, `list-table-quick-edit-contacts.md`).

## Where does a refusal go?
- `pg_contact_form_problem($user, $groups, $post, $contact_id)` answers the first of: an e-mail address that is not one, `pg_contact_form_refusal_at()` (empty, expiration date, commission rate), an affiliate code another contact uses (`pg_contact_form_affiliate_code_refusal()`, marked on Affiliate Code), a role 3 user leaving no group (`ui/contact-user-role-groups.md`).
- `pg_contact_form_refuse()` marks it on the screen's liveform (`add_contact`, `edit_contact`), stores the post (`add_fields_to_session()`) and redirects to the screen with its `send_to` (and `id`).
- The refused box is marked `is-invalid` (`pg_contact_form_mark_invalid()`, pure): the panel puts the message under it and sets `aria-invalid`.
- The screen prints `output_errors()` above the form, draws from `pg_contact_form_redraw_values()` (pure: posted text over the stored contact, unticked switches off, the picture as posted) and `pg_contact_form_sent_group_states()` (static groups as posted, rule groups as stored), then `remove_form()`. Edit refills only when the stored `id` is the contact opened.
- Before, each of them drew the error page with "Go back" and the form came back as the browser kept it.
- Still on the error page: a missing contact, access denied, a refused delete. A taken affiliate code drew the error page (typed form lost) until the Contacts list and Edit Contact bug hunt PR; `pg_contact_form_affiliate_code()` keeps that page only as a backstop.

## How does "Opt-In Status" start on Create Contact?
- On "Not asked yet", the first of three choices (`core/create-contact-opt-in.md`), so nobody is a campaign recipient unasked (owner decision `workflow/decisions-made-product-136.md`). A refused save comes back with the choice posted (`pg_contact_form_new_opt_in($sent)`, pure).
- Not changed: Edit Contact shows the stored value; the list's opt-in actions, the per-group switches, import, the API, the checkout and the forms keep theirs.

## What is Edit Contact's browser title?
- `pg_contact_form_edit_title()`: "Edit Contact : name" (`pg_contact_heading_name()`), "Edit Contact" alone when the contact has no name, company or address; it names the stored contact, not what a refused save typed.

## Tests?
- `tests/contact_form_test.php` (refusal by field, spaces, order, opt-in start, redraw, group states, title); `tests/contact_list_test.php` for the list's empty text and range start.

Related: docs/memory/ui/contact-list-filters.md, docs/memory/workflow/decisions-made-product-136.md, docs/memory/ui/user-screens-refused-save.md
