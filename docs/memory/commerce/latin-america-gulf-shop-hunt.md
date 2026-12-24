---
name: latin-america-gulf-shop-hunt
description: Bug hunt of a small shop in Brazil, Mexico, the Emirates and Saudi Arabia (2026-12-24, #20072): what was fixed, what read clean, what is left
module: contacts, pdf_merge
---

## What was walked?
- Four sandbox sites installed in the browser, a fifth from the command line: tax and shipping, twenty products by CSV, orders as a guest and a member, on a phone, from abroad, an invoice PDF, a return up to its approval, the counter sale, search, the exports, the receipt mails. Pages in Portuguese and Arabic as the source language, Arabic beside English, Spanish.

## What was fixed? (tests/latin_america_gulf_shop_test.php)
- The one-page checkout made `12.345.678/0001-95` into `12345678/000195`, and the invoice printed it. `pg_checkout_tax_number()` keeps a number as typed; only a Turkish one is reduced to its digits.
- ERP accounts and the counter sale found `12345678909` but not `123.456.789-09`; the till did not look at a contact's tax number at all: `erp_tax_number_search_key()`.
- `get_address_type()` took "P. de los Héroes", "Route de Lyon", "Rr. …" and "Po Shan Road" for post office boxes, so a method without PO boxes refused the buyer; "Caixa Postal", "Apartado Postal" and "ص.ب" are boxes now.
- A price file with a decimal comma: [[product-import-prices]]. The zip code's star: [[checkout-state-list]]. The riyal sign on papers: [[dompdf-embedding]].
- View Order wrote "Aramex ()" for a shipping method without a code.

## What read clean?
- Tax of 5, 15 and 16 % on orders, invoices, the till and the VAT report; ERP CSV with `;` in Brazil; phone search with +971 and +966; search without accents (acai, pinata); addresses of 80 characters; Tijuana, Sao Paulo and Riyadh time.

## What is left?
- Decisions asked of the coordinator: an order has no tax number of its own (a member's second order keeps the first one's number); figures and country names of a source language without a language file are English; Arabic spelling variants (ة/ه, ى/ي) in searches; the 8 % rate of Mexico's northern border, which goes by postcode.
- The orders export has no tax number column.
- Not walked: a refund paid out, a member's return, SMS, a carrier label, mails through a mail server, a holiday in the delivery date.

Related: docs/memory/commerce/right-to-left-shop-hunt.md, docs/memory/commerce/currencies-countries-hunt.md
