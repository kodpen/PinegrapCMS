---
name: uk-shop-hunt
description: "Bug hunt of a small shop in the United Kingdom (2026-12-29, PR #23193), from the installer to the VAT quarter: what was fixed, what read clean, what was left"
---

## What was walked?
- A shop in Leeds (pounds, VAT 20 %, 5 %, 0 %, prices with VAT) on a sandbox: orders to Leeds, London, Belfast, Cardiff, Jersey, Dublin, Munich and Austin, their invoices, a part return, the VAT report, a shop that charges no VAT.

## What was fixed?
- Every address form said "State / Province" and "Zip Code" to a British buyer, and the refusal "Zip Code is required.": now County and Postcode (`address-labels-by-country.md`, `address-warnings-by-country.md`).
- "sw1a1aa" was kept and printed on the parcel as typed: a British postcode is written "SW1A 1AA" (`address-text-lengths.md`).
- A new English site asked "Check this box if you are exempt from sales tax.": the label names tax alone, in every country. A site installed earlier keeps its text, which is still translated.

## What read clean?
- What the installer's first step promises is what the site has: pounds, London time, prices with VAT, day-first dates.
- VAT by rate on the cart, invoice, part return, VAT report and tax report, to the penny; postage shares its VAT by the goods' rates. The report's own dates take a quarter from February to April, and "Fiscal year starts on" takes 6 April.
- Dublin, Munich and Austin pay without VAT; a British shop is refused for the EU's distance sale rates and VIES (read in code). The packing slip names the country and carries no price.
- No county, a house name with no number, a flat, "O'Neill", "St John-Smith", 07700 900123 and +44; a refused address keeps what was typed.
- Bank transfer shows sort code, account number and reference, no empty IBAN. A return may be asked for 14 days.

## What is left?
- #23224: a shop that charges no VAT got "Tax (VAT) £0.00" on the receipt and a 0% VAT column on the invoice; both fixed (`docs/memory/erp/no-tax-charged-invoice.md`).
- #23225: Jersey, Guernsey and the Isle of Man are not in the country list, so an order to Jersey is charged VAT.
- A British paper calls the VAT registration number "Tax number", the word every country but Turkey gets (`erp_tax_id_label()`).
- No box of its own for a company registration number.
- Staff screens still say State and Zip Code: Add Contact, the contact list, the ERP settings, verified shipping addresses.
- The VAT report's "about … of tax" for orders without an invoice leaves the postage's VAT out.
- The Privacy centre speaks of KVKK and VERBİS in every country (`core/privacy-centre-decisions.md`).

## What was not checked?
- The UK GDPR's words for a privacy page: the regulator's site could not be read. The customs declaration was read in code, no parcel was sent. Summer time was not walked (`bookings-clock-change-hunt.md`).

Related: docs/memory/commerce/address-labels-by-country.md, docs/memory/commerce/four-tax-countries-hunt.md, docs/memory/commerce/first-parcels-abroad-hunt.md
