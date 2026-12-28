---
name: assistant-chains-list
description: The chains an assistant was meant to offer, by area (orders, returns, quotes and invoices, bookings, forms, customers, products, content): which file tells each built one, and which got no step
---

## Where does this list come from?
- The architect's list (2026-12-26) to the owner's "benzer fonksiyon … başka site özelliklerinde de kurgulansın" (`assistant-chains-rules.md`). A line named "no step" was not built as a chain; what its area can be asked today and what is missing stands in the area's census file (`assistant-chains-census.md`).

## Orders?
- Bill and send (invoice, e-document, delivery note, label, shipped): `assistant-chain-order-documents.md`, `assistant-chain-order-label-restock.md`. What can be done to an order now: `assistant-chain-order-can-now.md`.
- Paid by transfer and store credit: `assistant-chain-order-money.md`; the payment provider's refund: `assistant-chain-order-refund.md`.
- Many at once ("today's paid orders" invoiced and labelled), a card of rows: `assistant-chain-many-orders.md`.
- Over the Site API: an invoice sent to the e-document provider, a label cancelled: `api/api-edocument-and-label-cancel.md`.
- No step: a marketplace's order (accept, the marketplace's label, the invoice given to the marketplace).

## Returns?
- A return opened and its label: `assistant-chain-return-open-label.md`; its return invoice and its refund as store credit: `assistant-chain-return-money.md`; the chains of a return and of a quote: `assistant-chain-return-quote.md`.

## Quotes and invoices?
- A quote accepted, rejected, opened again, e-mailed: `assistant-chain-quote-moves.md`.
- An invoice without an order, from words to e-mail: `assistant-chain-invoice.md`; a payment received against it: `assistant-chain-payment.md`.
- Late payers: a reminder to one account, `assistant-chain-overdue-reminder.md`; to each account with an overdue invoice as a card of rows, `assistant-chain-overdue-reminders-many.md`; an account's statement as a PDF, `erp/erp-statement-pdf.md`.

## Bookings?
- Cancelled with its deposit given back, and its link sent again: `assistant-chain-booking.md`.
- No step: a booking confirmed or moved with its calendar and its mail as one chain.

## Forms and customers?
- A submission's reply and a contact tied to a stored one: `workspace-change-form-reply.md`.
- An ERP account made from a contact, with its discount and price list: `change-erp-account-contact.md`.
- No step: a task for a colleague as a step of a submission's chain; a mail that asks for a return answered in one chain with the return and its label.

## Products and content?
- A picture for a stored post or page: `assistant-stored-picture.md`.
- No step: a product put on sale (publish, stock, its group, the translation); the end of a season (the price, the offer, a campaign's draft); a post's translations, publish time and short link as one chain. A gift card stays out.

## What does an assistant offer by itself?
- Changes asked for in one sentence on one record go as one chain: `assistant-asked-together-one-chain.md`.
- With an order open it offers the next steps `erp_order_flow_state()` names as its suggestions.
