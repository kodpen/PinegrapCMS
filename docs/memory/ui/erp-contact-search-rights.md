---
name: erp-contact-search-rights
description: What the ERP account form's contact search answers: names and companies without the contacts right, details with it, nothing to the read-only accountant; the linked contact stays shown in full
---

## What does the ERP contact search answer, and to whom?
- Owner (2026-12-22): "Bağlı kişi görünsün, arama yalnız ad göstersin". The contact linked to an account is that account's own person: the card and the drawer show it with name, e-mail and phone to whoever may open the account.
- `erp_contact_search_scope($user = null)` (`includes/erp/accounts.php`) decides; every ERP place that searches or lists contacts asks it: `all` with the contacts right (role below 3, else `validate_contacts_access()`), `names` for an ERP clerk without it, `none` for the read-only accountant, who cannot link.
- `names`: names and companies are matched and answered, nothing else, so an e-mail address finds nobody. `all`: e-mail is matched too, e-mail and city are answered. `erp_contact_search()` takes the scope; its default is `names`.
- `none`: `get_erp_contacts.php` answers 403 and the "Linked Contact" card draws who is linked, without "Find a contact" and Unlink. The box's placeholder and its empty answer say what can be typed ("Name or company").
- Places (2026-12-22): only the account form searches. The drawer shows the linked contact alone; the API's `/erp/accounts` takes and answers a `contact_id`, never a contact. Create Order's customer box asks the commerce right and is not part of this.

## How is it tested?
- `tests/erp_contact_search_rights_test.php`: the scope of each viewer, what `names`, `all` and `none` match and answer, the endpoint and the card asking it.

Related: docs/memory/ui/erp-link-rights.md, docs/memory/ui/link-rights.md, docs/memory/erp/erp-account-contact-link.md
