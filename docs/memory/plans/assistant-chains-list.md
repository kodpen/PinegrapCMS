---
name: assistant-chains-list
description: The chains the assistant chains plan wants, by area (orders, returns, quotes and invoices, bookings, forms, products, customers), and what the census step checks for each
priority: 7
---

Plan: `plans/assistant-chains.md`. The architect's list (2026-12-26) to the owner's "benzer fonksiyon … başka site özelliklerinde de kurgulansın". Orders are steps CHN4 to CHN6 and CHN9; every other line is read by the census step CHN8 before a step is cut from it.

## Orders?
- Bill and send: invoice, e-document, delivery note, label, shipped with the tracking mail.
- Paid by transfer: Mark as paid, invoice, e-document.
- Cancel cleanly: cancel with the stock back, refund, cancel the invoice or a return invoice, cancel the label.
- Many at once: "today's paid orders" invoiced and labelled, a card of rows.
- A marketplace's order: accept, the marketplace's label, invoice, the invoice given to the marketplace.

## Returns?
- Accept: approve, the return label, the mail to the customer.
- Received: mark received, refund, return invoice, stock back.

## Quotes and invoices?
- A quote accepted: invoice, issue, e-document, e-mail to the customer.
- An invoice without an order: a draft from words, issue, send, e-mail. A payment received written against it.
- Late payers: a reminder to each account with an overdue invoice, a card of rows; an account's statement as a PDF.

## Bookings?
- Confirm: confirm, the calendar, the mail. Move: the new time, the mail.
- Cancel: cancel, refund of what was paid, the mail.

## Forms and customers?
- A submission taken in: the contact, its group, the reply, a task for a colleague.
- A paid form: Mark as paid, its receipt.
- A wholesale customer welcomed: the ERP account, the customer's group, the mail.
- A mail that asks for a return: the return opened, its label, the reply.

## Products and content?
- Put on sale: publish, stock, its group, the translation.
- End of season: the price, the offer, a campaign's draft.
- A post: the picture, the translations, the publish time, the short link.
- A gift card: issue, the mail that carries it.

## A person's own words for a chain?
- No saved commands and no table for them: a person tells the assistant "when I say close the order, invoice it and print the label", and the assistant's memory keeps it as it keeps any other line. CHN3's trial has one such case.
- With an order open, the assistant offers the next steps `erp_order_flow_state()` names as its suggestions.

## What does the census write for each line?
- The function the screen calls and whether it runs without the screen; what it refuses and how it says so; what it mails; whether it can be taken back; the right it asks for.
- Whether the kind and the action are there today (`ws_change_types()`), and what is missing.
- A line that needs a kind with no screen function to call, or a decision that is the owner's (money leaving, a deletion, a record no kind reaches today), is named to the architect, not built.
