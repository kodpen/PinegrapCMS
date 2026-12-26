---
name: company-of-the-papers-day
description: A paper of a past day printed again after the company changed its name or address: order sheets name the company of the order's day, a sent packing slip of the day it left
module: company_renamed
---

## Which company does a paper name when it is printed again after the company changed?

- The one of the paper's own day. `pg_company_at($time)` (`includes/fn/company_renamed.php`) gives the name, address, country, phone, tax number, tax office and logo in force at a moment, from `company_history` in `config_text`; its address keys are those of `pg_organization_address()`, so `pg_organization_address_html()` draws either.
- The order's invoice sheet (`order_invoice_print.php`) and the order printed from the panel (`print_order.php`): the moment of the order (`orders.order_date`).
- The packing slip (`print_packing_slip.php`): today's company while something of the address is still to send, for the parcel leaves under today's name. Once all of it was sent, the company at the end of the day it left, by the ERP's own rule for that day (`erp_order_shipment_read()`, `erp/erp-shipment-date-from-facts.md`). Where no day is known, today's.
- An ERP invoice, a delivery note and a volunteer's certificate did so already (`company-renamed-hunt.md`).

## In which order is the old address written?

- In that of the country it stood in: `pg_organization_address_lines()` goes by the address's own `country` when it has one, else by today's. A company that moved from Australia to Germany keeps "Sydney NSW 2000" on its old papers (`commerce/address-in-country-order.md`).

## What of a field the company did not have then?

- It stays empty: an old address without a second line is not completed with today's. The e-mail and web address are contact details and are always today's.

## Which papers name today's company on purpose?

- What is written now of what is known now: quotes, purchase orders, statements, cash book sheets, the sheet for Paraşüt, a mail's From name and footer, a label bought now, the address goods are returned to.
- A reconciliation letter: it is dated the day it is made, whatever day its balance is of. A letter that was e-mailed is kept as a PDF and opened from there, never drawn again.
- The accountant's package names today's company, under which the accountant files it. When the name or the tax number was another one at the end of the period, its summary says that one on a line more.
- A legal text of an order is the HTML kept with the order.

## What does it cost a site whose company never changed?

- One read of `company_history` a page (`pg_config_text()` keeps it for the request) and no other query: the day a parcel left is asked for only when something is kept.
