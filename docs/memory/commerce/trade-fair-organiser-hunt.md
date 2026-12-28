---
name: trade-fair-organiser-hunt
description: "Bug hunt of a trade fair's organiser who lets the stands (2026-12-29, #23127): applications, waiting list, quotes, stand list, tickets, what is owed; fixed, clean, left"
module: application_decisions
---

## What does the walk cover?
- Both sides, organiser and exhibitor, in Turkish and English, on a sandbox: applications and their waiting list, the stand's sales quote and invoices, the list of places, the exhibitor's own page, visitors' tickets on three days, the weeks afterwards.
- An exhibitor's side of a fair: `ui/trade-fair-stand-hunt.md`, `core/trade-fair-contacts-hunt.md`.

## What was fixed?
- Two exhibitors' places marked "Declined the place" by two people at the same moment called one waitlisted firm, not two: one stand stayed empty and nothing said so (2 of 5 tries; 12 of 12 right after). `application-review-decisions.md`.
- The Decisions tab showed a place its owner had given up as "Reddedildi" (refused). It reads "Place declined" ("Yer geri çevrildi"), as on the applicant's page.

## What read clean?
- Application: form, files with Turkish names, acknowledgement, decision e-mails, the applicant's own page, a paper added to a sent application, one deleted, a closed period.
- Money: quote, changed version, signature on the link in both languages, deposit and rest by transfer, withdrawal with a part kept and the refund, a EUR invoice with its exchange difference, a parent's receipt refused on its subsidiary's invoice.
- Papers and mails of an account in English (needs English among the site's languages): quote, invoice, statement, overdue reminder.
- Overdue reminder: the paid and the withdrawn firm are not written to; money on account holds a firm's own reminder back; the digest names it.
- Stand list as a Data table: two editors of one row, a repeated key, two firms swapped, sort, filter, totals.
- Tickets: free by an exhibitor's code (also typed in capitals or with spaces), wrong code, paid, one ticket on three days, sold after the first day has begun (on the later days' pages), Visitors, Order Reports by code as the figures per exhibitor.
- Next year: Duplicate Calendar Event copies the series, ticket kinds and closing time (read, not run).

## What was left?
- An accepted applicant who deletes the application instead of having the place declined takes the entry along: the waiting list is not called and nobody is told. A product choice, not decided.
- The phone's label on My Account reads "Main" ("Ana İçerik"): PR #23099.

## What was not walked?
- The public page of the stand list, a survey's answers, a page copied for the next fair, a changed contact person: walked in earlier hunts (`craft-market-hunt.md`, `designer/copied-pages-links.md`, `erp/erp-account-contact-address.md`).
- Card payment of a stand, a real mail server, more than 14 stands.

Related: docs/memory/commerce/two-day-conference-hunt.md, docs/memory/core/street-market-stalls-hunt.md
