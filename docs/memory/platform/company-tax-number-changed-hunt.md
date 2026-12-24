---
name: company-tax-number-changed-hunt
description: What a company's new tax number, name or bank account leaves behind, which texts the save looks through for the old ones, and which tax number an incoming e-invoice is held against (PR #19464).
module: company_renamed
---

## Which old details does the save look for after a company changes them?

- The name, the first address line, the e-mail address and the tax number, each when it changed. `pg_company_renamed_values()` picks them, `pg_company_renamed_left()` looks for one.
- The tax office is not looked for: it is often the name of a district and would be found in every address there.
- Before this the tax number was never looked for: a footer or a sales contract kept the old one and the screen said nothing.

## Which settings and places were missing from the list?

- Settings: the Distance Sales Contract and the Pre-Information Form (a customer accepted a contract with the old seller), the invoice e-mail message, the opt-in and tax-exempt labels, the shipping messages, two e-mail subjects. Those in `config_text` (explicit consent sentence, bookings, accessibility statement, Fediverse account) are in `pg_company_renamed_texts()`.
- Places: the receipt texts and the offline payment label of Express Order and Order Preview, form fields, Form List View, product and group titles and messages, shipping methods, login regions, calendar events, quote templates, active repeating invoices, saved replies, mailboxes, flows, SMS campaigns not yet sent, text and WhatsApp messages, surveys, volunteering, applications.
- Several of these are stored as JSON with codes (`\u00fc`), so a name with Turkish letters is looked for in that form too.
- `config_text` `company_history` holds the old details on purpose and is not listed.

## Which tax number is an incoming e-invoice held against?

- The one in force on the day the invoice was written: `erp_edoc_inbox_number_then()` reads `company_history`. A supplier's invoice of 30 December that arrives in January used to be warned of as addressed to somebody else.
- One written after the change to the old number is still warned of. A change made before `company_history` existed is not known.

## What does saving a cash or bank account say about its old IBAN?

- When an active account gets another IBAN, or is made passive, the notice after the save names the settings and places that still say the old one (`pg_company_iban_changed_lines()`), written in one piece or in groups of four. An invoice template or an offline payment label kept sending customers to the closed account.

## What is still not told?

- A change made by a Workspace proposal, the Site API or the site assistant stores the details, but nobody is shown what still holds the old ones (`pg_settings_fields_write()`).
- A course certificate carries today's name when it is printed again.
