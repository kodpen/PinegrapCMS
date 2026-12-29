---
name: law-office-seams-hunt
description: Second bug hunt of a law office (2026-12-29, #23168), form to invoices, signatures, guest, calls, erasure: one fault fixed, what read clean and what was not tried
---

## What was fixed?
- With a second tax the client's "List of hours" said another VAT than the invoice (`erp/erp-hours-list-figures.md`). The first walk is `law-office-hunt.md`.

## What read clean over the API and MCP?
- A visitor's form with two papers: submission, contact, private files. A booking moved onto a hearing is 409 `slot_taken`; the old hour is free again.
- `.ics` of two lawyers in UTC; a moved deadline or hearing takes its reminder along. The digest lists what is due today; the next day's deadline comes by its reminder.
- Hours at two rates, fixed fee, court fee without tax, 9/10 withholding, advance over three invoices, part payments, an hour returned: balance, aging, VAT and profit reports agree.
- The assistant outside the private channel reads nothing of the matter; a visit shows without the client's name.
- Export and erasure: the dry run is the real run, invoices keep number and sum.

## What read clean in a browser (1440 and 390 px)?
- A fee quote signed by the client on a phone, then changed: the panel says it changed after signing, prints it without the signature, the proof stays. An approval with three signers: one signs, one rejects with a note, one has not answered.
- Guest: a shared channel to write or only read, archived, reopened with "keep the links", share stopped, time run out (the open page says so and a call ends for the guest, the staff goes on waiting), an ended room. The board's link: archived, reopened, stopped.
- The client's own documents: an issued invoice, its hours and the statement open; a draft, a cancelled or foreign number is a 404, the panel is closed.
- A template's tasks, one done: its date stays when the others are moved, the next task's owner is told it can start.
- Hours to invoice: rates per person, second tax, advance used in part, cancelling refused while money is allocated and done after, the tie undone, the hour corrected and invoiced again, the rest of the advance on the third.
- A voice and a video call of guest and staff in two browsers; the hearing's note, its decision and tasks brought to the channel once.

## What was seen and left?
- An hour on an issued invoice says "Undo the tie" although it cannot be undone: #23087 fixes it.
- A plan item without a video link sends no notice when it is moved, by design (`meeting-start-to-end-hunt.md`). A template's days count from the day it is applied; there is no anchor to a hearing: a missing feature.
- A guest reads every line of a shared channel, also "3 time entries → invoice draft": the share dialog says so (`workspace-guest-earlier-lines.md`).

## What was not tried?
- The assistant's own answers; a call between two devices or networks; the My Invoices widget drawn on a page (its documents were opened by address); a sent mail (queue only), card, SMS, e-document.

Related: docs/memory/workspace/law-office-hunt.md, docs/memory/workspace/law-office-hours-hunt.md, docs/memory/workspace/customer-guest-project-hunt.md
