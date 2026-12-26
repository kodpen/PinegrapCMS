---
name: assistant-chains-screen
description: How the chain card of the assistant chains plan is put together, in words: its head, the step lines, the press, what shows while it runs, the result, in a channel, on a phone
priority: 7
---

Plan: `plans/assistant-chains.md`. Every part is copied from the Design examples screen and the change card that is there today; nothing waits for a drawing (`workflow/screen-described-in-plan.md`).

## What does the card show before the press?
- Head: the record as its tag, so it opens, with what tells it apart: "Order 1042 · the buyer's name · the total · the date". Under it "3 steps, applied in order".
- A numbered line a step: what it does in the screen's own words ("Issue the invoice", "Issue the Delivery Note", "Cancel the order"), under it the values it will write (issue date, the address, the amount).
- Small marks on a line, by what the step does: "Cannot be undone" (danger), "E-mails the customer", "Calls the carrier", "Sent to the provider". A step waiting on an earlier one: "after step 1".
- A tick on each line. A step that later ticked steps wait on cannot be unticked.
- A step with values a person may change (the date, the address, a refund's amount) has "Edit", as the shipped card has.
- Foot: "Apply 3 steps", counting the ticked ones, and "Dismiss". A chain that moves money opens the look's danger confirm first, naming the amount and where it goes.

## And while it runs?
- Each line turns from waiting to running to done or failed, in place. The buttons are off.
- A failed line shows the reason in the screen's words; the lines after it read "Not done". Foot: "Try again from here" and "Leave the rest".
- A step found already done reads "Already there" with its record.

## And after?
- The card folds to "Applied · 3 steps · time", or "2 of 3 applied".
- Under the answer the result: a line a step with its record as a link ("Invoice A-000123", "Delivery note 000045", "Order 1042") and, for a document, "PDF". A reader without the document's right sees the name without the link.
- In a channel the card's foot has the tick "Put the PDFs in this channel" with "Everyone in this channel will be able to open them", off. Another member sees the card without buttons.

## On a phone?
- The lines stack, the marks wrap under the text, the buttons take the full width.

## What is opened on the sandbox for the Screen check?
- A chain of three that all pass; one that fails at step 2 and is continued; one whose first step is already done; a chain with "Cannot be undone"; a chain with a refund once CHN6 has landed.
- In the panel's column, the canvas window, the dashboard card, the Studio's Assistant tab and a channel, the last as the asker and as another member, with and without the ERP's right.
- At 390 pixels wide and in the dark look.
