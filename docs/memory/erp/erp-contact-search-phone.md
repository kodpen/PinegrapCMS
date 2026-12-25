---
name: erp-contact-search-phone
description: The ERP account form's Find a contact shows the phone number of a result and of the picked contact, and its box says a phone number can be typed, of a contact the viewer may open (#19215)
---

## What does a contact found by its phone number show?
- The result and the picked contact show the phone number beside the e-mail address and the city (`erp_account_form_contact_card()`, `includes/erp/account_form.php`). A contact with nothing but a number was listed as "#2" alone, so the clerk could not tell which one was found.
- The number is the one `erp_contact_search()` answers as `phone`. It answers it only of a contact the viewer may open (`ui/erp-contact-search-groups.md`). Without the contacts right nothing is drawn and the box says "Name or company".
- With the right the box says "Name, company, e-mail or phone".

Related: docs/memory/ui/erp-contact-search-rights.md, docs/memory/erp/erp-account-contact-link.md
