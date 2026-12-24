---
name: company-tax-number-changed-hunt
description: What a company's new tax number, name or bank account leaves behind, which texts the save looks through for the old ones, and which tax number an incoming e-invoice is held against.
module: company_renamed
---

## Which old details does the save look for after a company changes them?

- The name, the first address line, the e-mail address, the tax number and the tax office, each when it changed. `pg_company_renamed_values()` picks them, `pg_company_renamed_left()` looks for one.
- Before this the tax number was never looked for: a footer or a sales contract kept the old one and the screen said nothing.
