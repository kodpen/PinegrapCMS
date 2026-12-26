---
name: company-renamed-hunt
description: What follows a company's new name, address and e-mail address saved in Site Settings (PR #18655), what the save says still holds the old ones, and what keeps the old ones on purpose.
module: company_renamed
---

## What happens when the organization's name, address or e-mail address changes?

- The Organization card (Settings, General) and a Workspace change proposal write the same fields and both call `pg_company_renamed()` with the details read before the save. Nearly every screen, mail and document reads them when it is made, so it follows by itself.
- E-mail campaigns not yet `complete` were stored ready to send, with the sender's name and the footer's name and address written out: they take the new ones, where the stored text is exactly the old one. A completed campaign keeps its text: it is the record of what was mailed.
- The sender name of a campaign profile, offered filled in with the organization's name, and a stored Seller name of the product feeds follow when they still equal the old one. A Seller name left empty is the organization's name at each build, so it follows by itself (`commerce/product-feed-seller.md`).
- A campaign's sender e-mail address follows only for a gift card's e-mail, which the software fills in itself. Elsewhere the old address may be kept on purpose, so it is only listed.

## Which seller does an invoice print after the change?

- The one it was issued by. The details in force before each change are kept in `config_text`, name `company_history`, each with the time it ended; `erp_invoice_seller_kept()` picks the set by the issue movement on the account (or the end of the invoice's own day, if later: Move to today). It matters where the invoice is drawn again: a cancelled one, one with no kept PDF. They used to print the new seller.
- The e-mail and web address on it stay today's: they are contact details. The phone goes with the address: the one of its day.
- A change made before this version is not known, so an older invoice prints today's seller.

## Which other papers keep the old details, and which print today's?

- A paper of a past day names the company of that day, for it says who sold or sent the goods then: the order's invoice sheet and the order printed from the panel (the order's day), the packing slip of an address sent in full (the day it left), the delivery note, the volunteer's certificate. Which reads what: `company-of-the-papers-day.md`.
- A paper made now of what is known now prints today's: quotes and purchase orders (`designer/signature-document-readings.md`), statements, cash book sheets, reconciliation letters, a packing slip with something still to send. The accountant's package is filed under today's name and adds the one at the end of the period when it was another.

## What does the save say?

- For the old name, first address line, tax number and e-mail address, each when it changed: the settings that still say it (`pg_company_renamed_settings()`, `pg_company_renamed_texts()`), the places Find & Replace changes, and those opened one by one, with counts. A new place that holds such text goes into `pg_company_renamed_places()`; a new recipient or hidden copy into `includes/fn/mail_recipients.php`, which both this save and deleting an account read.
- A new name that holds the old one ("Acme" to "Acme Group") does not count places already changed; a text under three characters is not looked for.
- An applied Workspace proposal, of Claude or of the site assistant, says the same lines under its decision message; the Site API's apply call returns them (`platform/company-name-applied-told.md`).

## What read clean?

- A tall, a very wide and a transparent logo and a name of five lines on the invoice, on screen and in the PDF; a name with an apostrophe, an ampersand and Turkish letters in the footers, sender names and feeds.
- The organization's phone (`organization-phone.md`) is kept with the old details; the save does not look for the old number in other places.
