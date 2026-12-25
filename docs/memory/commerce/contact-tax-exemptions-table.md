---
name: contact-tax-exemptions-table
description: Table contact_tax_exemptions (a contact's tax exemption certificates by country, state and last day) and pg_contact_tax_exempt(), the one function that reads it
module: tax_exemption
---

## What is kept, and who reads it?
- The table `contact_tax_exemptions` holds a contact's certificates: the country and state they hold for and their last day. `pg_contact_tax_exempt()` (`includes/fn/tax_exemption.php`) alone reads it and answers whether the contact is exempt in a place on a day.

Related: docs/memory/workflow/decisions-made-schema-102.md, docs/memory/commerce/counter-sale-tax-exempt.md
