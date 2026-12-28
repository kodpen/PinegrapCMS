---
name: erp-contact-search-rights
description: What the ERP account form's contact search answers: names and companies, details of a contact the person may open, nothing to the read-only accountant; the linked contact stays shown in full
---

## What does the ERP contact search answer, and to whom?
- Owner (2026-12-22): "Bağlı kişi görünsün, arama yalnız ad göstersin". The contact linked to an account is that account's own person: the card and the drawer show it with name, e-mail and phone to whoever may open the account.
- `erp_contact_search_scope($user = null, $contact_id = 0)` (`includes/erp/accounts.php`) decides; every ERP place that searches, lists or reads a contact asks it: `all` for roles below 3, `groups` for the user role with the contacts right (`ui/erp-contact-search-groups.md`), `names` for an ERP clerk without it, `none` for the read-only accountant, who cannot link.
- Asked about one contact it is never `groups`: a contact linked to any account is `all` for everybody with the ERP right. (confirmed 1, 2026-12-26)
- `names`: names and companies are matched and answered, nothing else, so an e-mail address finds nobody and a contact with nothing else is "#12". `all`: e-mail and phone are matched too, e-mail, phone and city are answered. `erp_contact_search()` takes the scope; its default is `names`.
- `none`: `get_erp_contacts.php` answers 403 and the "Connected records" card draws who is linked, without "Find a contact" and Unlink. The box's placeholder and its empty answer say what can be typed ("Name or company").
- Places: only the account form searches. The drawer shows the linked contact alone; the API: `erp/erp-account-contact-address.md`. Create Order's customer box asks the commerce right and is not part of this.

## What of a contact not linked yet?
- A picked contact, one a refused save carries and one `add_erp_account.php?contact_id=N` names is read by the same function: a clerk who may not open it sees name and company, no user, picture or order count. The form is then filled with the account's name alone (`erp_account_data_names_only()`), and from the order's own billing block when an order opened it and the viewer has the commerce right.
- A new account saved with a contact gets from it every field the form took before and the clerk left empty: e-mail, phone, address with country, tax number, tax office (`erp_account_data_filled_from_contact()`), for every viewer and after the checks, so a refused save shows only what was typed. Name and taxpayer type stand on the form already. Editing fills nothing; the API fills nothing.
- Address and tax number belong to a country: the contact's country comes with them while the form still holds the store's and neither was typed; a country the clerk chose stays and nothing of another one is taken. The address moves whole. The tax office is not put beside another number than the contact's.

## What if the contact's value would be refused?
- It stays out and the account is created: the clerk was not shown the value and could not correct it. An invalid e-mail address or postcode is left empty.
- A tax number that fails its country's check, or that another active account has, is left out with a warning on Accounts; the sentence names neither the number nor the other account. A number that was filled is asked at VIES like a typed one (`erp_account_vat_answer()`).
- Linking and unlinking leave a line with both numbers on the site log and the audit trail (`erp_account_contact_log()`), from `erp_account_link_contact()` and from an account created with a contact, whoever creates it.

## How is it tested?
- `tests/erp_contact_search_rights_test.php`: the scope of each viewer, what `names`, `all` and `none` match and answer, the endpoint and the card asking it. `tests/erp_connected_records_test.php`: one contact's scope, the card, the filled form, the save, the log lines.

Related: docs/memory/ui/erp-link-rights.md, docs/memory/ui/link-rights.md, docs/memory/erp/erp-account-contact-link.md
