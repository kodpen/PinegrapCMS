---
name: erp-contact-search-groups
description: Find a contact on the ERP account form follows the contact groups: details of the contacts the person may open, name and company of the others; what a phone number or an e-mail address finds
---

## Whose details does Find a contact give?
- Architect (2026-12-25): the contact search of an ERP account gives a contact's details to whoever may open that contact. For the user role (3) with the ERP right and the contacts right these are the contacts of the groups given to them (`pg_contact_owner_sql()`); every other contact is answered as to a clerk without the contacts right: name and company.
- The contact linked to an account stays shown in full (Owner 2026-12-22, `ui/erp-contact-search-rights.md`), and linking works for every contact, so nobody makes a second contact for a person who is there.
- Roles 0 to 2 read every contact; the read-only accountant has no search. Neither changed.

## How is it asked?
- `erp_contact_search_scope($user, $contact_id)` (`includes/erp/accounts.php`): `groups` for the search of such a person; about one contact it is `all` or `names`, so the Connected records card and `add_erp_account.php?contact_id=N` need no rule of their own.
- `erp_contact_search($query, $limit, $scope, $user_id)`: `groups` needs the person's id. Without one no contact is theirs and all are answered by name and company.

## What finds a contact outside the person's groups?
- Its name or company, as typed.
- A phone number only as the whole number, compared as the Order Report's "is equal to" (`pg_order_report_same_phone_sql()`): +49 171 1234567, 0171 1234567 and 0049 171 1234567 are one number, a part of it is none. The answer is name and company, without the number.
- An e-mail address, whole or in part, finds nobody, as without the contacts right.
- An empty answer says so in the list.
- A clerk without the contacts right still searches names and companies alone.

Tests: `tests/erp_contact_search_rights_test.php`, `tests/erp_connected_records_test.php`.

Related: docs/memory/ui/erp-contact-search-rights.md, docs/memory/ui/phone-search-places.md, docs/memory/erp/erp-account-contact-link.md
