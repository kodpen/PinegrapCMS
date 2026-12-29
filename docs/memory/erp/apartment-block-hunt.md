---
name: apartment-block-hunt
description: Bug hunt of an apartment block's year as manager, owner and tenant (2026-12-28, #23098): dues, two flats of one owner, papers for residents, tickets, common room; fixed, clean, left
---

## Which story does the hunt walk?
- The manager of a block of 48 flats runs the site and the books on Pinegrap: owners and tenants, monthly dues, a defect report with photos, papers for residents only, the yearly meeting and the common room. One ERP account a flat, one user a resident.

## What was fixed?
- A bank line "DAIRE 49" was suggested for the account "Daire 4": `erp-bank-name-whole-words.md`.
- An accounts CSV with two flats of one owner on one e-mail address opened one account: `erp-account-csv-import-reading.md`.

## What read clean?
- 96 dues of three amounts in two months: Receivables aging, its CSV and print, the accounts list, each account's page, My Invoices' figures, the statement PDF and the reminder mails agree. A flat that paid three months at once is in neither the reminder nor the digest; one that paid half is asked for the rest.
- The late fee is lowered for money already held.
- A flat sold: the renamed account keeps the old name on its issued invoices, and the accounts list has the filter "E-mail address is not the contact's".
- Private folder with an end date for a tenant who left, one folder below it for owners: page, file address, the site search and the sitemap show each reader what the folder's rights say.
- A right on a folder opens the folders below it: papers for owners alone need a folder beside the residents' one, not inside it.
- A support ticket with a 3.7 MB photo at 390 wide, both mails, the reply and its mail; another resident cannot open it.
- The common room as a service without staff and one resource: three requests for one evening at the same moment, one is held, the evening is no longer offered.
- In English: the ticket form and list, Receivables aging, an account's page and the import screen show no Turkish text of the software.

## What is not in the product?
- One repair bill divided over a group of accounts (an invoice a flat, or a repeating invoice each), a poll for residents on the site, one contact on several accounts.

## What was not walked?
- Dues paid by card on the site, the yearly meeting's invitation and vote (`designer/general-assembly-hunt.md`), the booking's confirmation mails (`commerce/escape-room-hunt.md`).

Related: docs/memory/core/housing-estate-year-hunt.md, docs/memory/commerce/association-dues-hunt.md, docs/memory/designer/general-assembly-hunt.md
