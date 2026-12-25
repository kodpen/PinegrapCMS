---
name: repair-counter-to-warranty-hunt
description: Second bug hunt of a repair workshop with a shop (2026-12-24, #20256), walked in a browser from the counter to the warranty claim: five faults fixed, what read clean, what was left
---

## Which way was walked?
- The Bike Shop template on a new German site (EUR, 19%), panel in English, a customer with a Turkish document language, 390 and 1440 px: the service request form on a phone, a request typed in by staff, the workshop's question, a quote with labour and two parts (one out of stock) e-mailed, signed on the phone, invoiced, 100.00 in advance, the rest by card; a declined quote and a fault check sold at the counter; an advance without a document; a warranty invoice of 0; the month's figures.
- The first hunt of this story read most of it in the code: `repair-workshop-hunt.md`.

## What was fixed?
- Record a Receipt kept "Cash" when the card terminal or the bank was picked, while the counter sale stores "Card" for the same terminal. The method follows the till (`erp_till_usual_method()`) until the operator picks one; a method the form came with stays.
- The printed order of a counter sale named the till's IP address and the operator as "User", and nothing of the payment (`commerce/print-order-header-facts.md`).
- Staff's answer on a request they typed in reached the customer as "Anonymous" (`designer/staff-answer-site-name.md`).
- A quote's invoice in the customer's language ended with "Quote <number>" in the staff's (`erp-document-language.md`).
- A design template's e-mails ended with a +90 number on a German site whose pages said +49: `pg_design_template_country_words()` changes the number that ends an "address · number" line too. A number inside a sentence follows too since #20268 (`commerce/shipped-sample-phone-numbers.md`).

## What read clean?
- Accounts, invoices, quotes and contacts are found by the serial number in the notes, the phone number in three spellings and the name with and without accents.
- Stock leaves once, on the invoice; labour moves no count; an invoice of 0 is "Paid" and takes its part out of stock.
- 19% at the counter for a buyer from another country, that account's own zone on an ERP invoice; the advance named on the open invoice.
- The dashboard and Profit and loss give the same net sales; "By product" tells labour from parts.
- A reload after signing shows the thanks; Save double-clicked on a receipt writes one.

## What was left?
- Fixed by #20195: the quote page's date form, "The earlier guest link no longer works" after a first e-mail, "−0.00" beside Discount.
- Submitted Forms finds a phone number only as typed (`ui/phone-search-places.md`, on purpose).
- Asked of the coordinator: no way to decline or ask on the quote's page (built in #20556); no paper for an advance; a request staff typed in belongs to them and makes no contact (now the box "For the customer", `ui/submission-for-the-customer.md`); "no cost known" on labour (since answered: `erp-profit-service-without-cost.md`).

Related: docs/memory/erp/repair-workshop-hunt.md, docs/memory/erp/erp-quotes-hunt.md, docs/memory/commerce/counter-sale-overview.md
