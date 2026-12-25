---
name: service-contract-year-hunt
description: Bug hunt of a yearly service contract from its sales quote to its renewal (2026-12-23): signature, twelve repeating invoices, a price rise, an added service, an unpaid month, the end and the renewal
---

## Which story does the hunt walk?
- A cleaning firm offers an office a one-year contract: a sales quote with two alternatives and a monthly price, a second version, the guest link opened on a phone, a signature with the name typed, the file kept.
- Twelve monthly invoices are written from it by the scheduled task; the price rises in month four, a service is added in month six, the invoice of month eight is not paid and is reminded.
- The contact person at the customer changes, the employee who signed leaves, somebody has to notice the end in month eleven, and the contract is renewed at a new price with one last invoice of the old one.
- Each step is read from both sides: the customer's page, PDF and mail; the panel's quote, repeating invoice, account statement, reminder, Workspace task and profit report.

## What did the hunt fix? (#19308)
- Every repeat lost the days to pay typed on its source invoice and was overdue the day after (`erp-repeat-and-signature-notices.md`); the cash forecast follows the same date.
- Nobody was told that a repeat ended, failed, left a date out or stopped, nor that a customer signed a quote through the link.
- The last invoice of a running repeat offered Repeat this invoice; started, each period was billed twice. The card, the start and the API refuse it.
- On a phone the guest page cut its line table before the discount, the tax and the line total.

## What was read clean?
- The account's balance after twelve invoices, the overdue list, the forecast's dates, the profit report's year; a second run on the same day; the missed months of a passive account written once it is active again.
- A changed account address: the next invoice's automatic e-mail goes to the new one. A repeat whose maker's user is gone goes on writing.
- The guest page's totals, and its thanks, expired and used states.

## What was left?
- No notice some days before a repeat ends: it needs a setting. The one at the last invoice stands for it.
- An automatic invoice e-mail that fails is a row on that invoice only, no bell notice.
- "Two alternatives" are two quotes: one quote has no choice between lines.

Related: docs/memory/erp/erp-quotes.md, docs/memory/erp/erp-recurring-documents.md, docs/memory/erp/erp-customer-documents-hunt.md
