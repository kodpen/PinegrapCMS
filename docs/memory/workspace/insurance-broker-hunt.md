---
name: insurance-broker-hunt
description: Bug hunt of an insurance broker with 1,200 policies (2026-12-29) - table from Excel, quote form by phone, renewals, commission, claim, export; what was fixed, read clean, left
module: comment_mail_subject
---

## What was walked?
- On a sandbox: 1,200 made-up policies in a Data table with a second table of insurers, the clinic template's request form changed into a quote form, two flows, the ERP, a customer with an account at 390 px.

## What was fixed?
- The e-mail about a message on a request wrote its day as 10/1/2027 in the subject while its text and the page said 10.01.2027 (nine templates name the request by a date): `comment-email-subject-names-record.md`.

## What was found and left to an issue?
- A Data table import reads `(200,00)`, `200,00-` and `−200,00` as text, so an insurer's statement with refunds has no total; the bank import reads them (`erp_bank_amount()`): #23293.

## What read clean?
- Policies: dates day first and month first, decimal comma, two currencies, a doubled policy number refused with its row, the next month's file laid over by the key; 1,200 rows take about 3 seconds.
- Request: the questions change with car and house, a required one asks only when it is shown, a hidden answer is stored empty, a photo opens for its sender and staff alone; broker and customer are both told of a message.
- Renewals: a daily flow of 18 rows a run, seven days: 126 tasks for 126 policies, nobody told twice, the renewed and the cancelled left out; a policy ending on 29 February or a month's last day comes on its day.
- Commission: a formula and rollups by insurer, a cancelled policy counts negative. An .xlsx cell shown in brackets by its format is read right.
- ERP: a premium collected for the insurer stays out of the revenue; commission invoice, credit note, four receipts for one invoice, profit, tax and aging.
- Claim: a photo sent with a message by phone opens for its two sides alone; the thread is the time line.
- A renamed contact shows its new name in the table's record link at once. The data export holds the request, the messages, both files and the policy rows that link the person.

## What only looks like a fault?
- A flow gives a cell in machine form: `2027-02-10`, `6002500`, the key of a status. For a text to a customer a Value box writes it out.
- A flow's task has fixed people: a colleague's own renewals need a condition a colleague.
- A flow stops at 60 starts an hour and tells its owner (decided).
- The export gives the cells that name the person, not the row's other cells.
- A JSON cell written by hand with spaces is not found by `pg_privacy_wtable_rows_where()`; the product writes none.

## What is missing, as a feature?
- Three offers side by side with a button to accept one: today the message thread, or one ERP quote an insurer.
- A customer's own policies on the site from an imported table: the Data widget's "own rows" are those a person added.
- An instalment plan on an invoice; a claim's papers as one PDF; more than one file in one message.
- A hand-over of customers: the hand-over screen moves open tasks and visits; a contact has no responsible person, so the table's person column is given anew by a file with the key.

## What did the second walk find? (2026-12-29, no fault)
- Expert as a guest: a one-time link by phone reads and writes, adds no file (by design), opens in no second browser and in no panel page; closed after its end.
- Opt-out: opening the link changes nothing; after switching off, a commercial campaign leaves the person out.
- Quote accepted by phone: signed by touch, "Accepted" with the signer's name in the panel, the bell rings.

---
Related: [[comment-email-subject-names-record]], [[law-office-hunt]], [[personal-data-hunt]], [[workflow-table-import-values]]
