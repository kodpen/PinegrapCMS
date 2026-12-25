---
name: contact-card-tax-exemptions
description: The "Tax exemption" part of Edit Contact (list, Add certificate, End today), tax_exemptions on the API's customer, and what a deleted contact's certificates do
module: tax_exemption
---

## Where are a contact's tax exemption certificates written?
- On the contact card's part "Tax exemption" (`edit_contact.php`) and as `tax_exemptions` on the API's customer. Both go through `includes/fn/tax_exemption.php`.
