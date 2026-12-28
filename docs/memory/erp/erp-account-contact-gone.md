---
name: erp-account-contact-gone
description: ERP account whose linked contact was deleted: how the list, card and drawer read it, and what Create/Edit Account do when a picked contact is deleted before the save
---

## What if the linked contact was deleted?
- Deleting a contact leaves `erp_accounts.contact_id` behind. `erp_accounts.php` asks once per page (`SELECT id FROM contacts WHERE id IN (…)`) and treats a gone contact as none: the "—" mark, sorted as unlinked, no link to edit_contact.php's "Record not found.". The card and the drawer get null from `erp_connected_records()`.

## What if a picked contact is deleted before the account is saved?
- A picked contact deleted while the form was open is refused and the form goes back to the stored contact, or to none (`erp_account_form_let_gone_contact_go()`, both screens). Its number used to stay in the hidden field under "No contact is linked to this account." with no Unlink, and every later save was refused.

Related: docs/memory/erp/erp-account-contact-link.md
