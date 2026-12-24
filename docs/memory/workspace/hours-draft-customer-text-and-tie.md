---
name: hours-draft-customer-text-and-tie
description: "Undo the tie" on a channel's "Time spent" card for the person who made the invoice, and the neutral texts a customer reads on a draft made from hours (task_time.php)
---

## Who may press "Undo the tie" on the "Time spent" card?
- Staff, on every invoice the channel's time went on. Beside them a person who may make an invoice draft of the channel's time (`ws_task_time_can_invoice()`), on the invoices that person made (`erp_invoices.created_by`) alone.
- Why the maker and not who logged the hours: the draft form takes every unbilled billable hour of the channel, whoever logged it, and writes its own user on the draft.

## What does a customer read on a draft made from hours?
- Neither the channel's name nor a task's: the note and the lines say that it is work by the hour and between which days it was worked, in the language and the date form the invoice document is drawn in.
- Before, the note named the channel and each line the task's title, and both reached the PDF, the e-mail and the API's answer. Drafts made before keep their text.
