---
name: hours-draft-customer-text-and-tie
description: "Undo the tie" on a channel's "Time spent" card for the person who made the invoice, its audit lines, and the neutral texts a customer reads on a draft made from hours (task_time.php)
---

## Who may press "Undo the tie" on the "Time spent" card?
- Staff, on every invoice the channel's time went on. Beside them a person who may make an invoice draft of the channel's time (`ws_task_time_viewer_can_invoice()`), on the invoices that person made (`erp_invoices.created_by`) alone. The card and `ws_task_time_unlink()` ask the same `ws_task_time_may_unlink()` (PR #19543).
- Why the maker and not who logged the hours: the draft form takes every unbilled billable hour of the channel, whoever logged it, and writes its own user on the draft.
- What the invoice's state allows is a second question and the same for all: hours whose line is on an issued invoice stay tied (`hourly-consultant-hunt.md`).

## Who is the maker of a draft that was deleted?
- Its row is gone, so the maker is read from the audit trail: making the draft writes a line with `hours_draft_by` in `detail` (`ws_task_time_audit()`, event `log`, object `invoice`). A draft made before that line existed and then deleted is freed by staff alone.

## What does the audit trail say of the hours?
- One line when the draft is made and one when its tie is undone, each with the number of entries and the time. Undoing wrote no line before.

## What does a customer read on a draft made from hours?
- Lines: "Time spent, <first day> - <last day>" of that task; note: "Period: <first day> - <last day>" of all of them; one day is written once (`ws_task_time_bill_texts()`). Never the channel's or a task's name, unless a person types it. Drafts made before keep their text.
- They are in the account's language, not the panel's (`ws_task_time_account_texts()`, #20492). The dates take the form of the invoice document (`erp_document_date()`). "Time spent" and "Period" were in every language pack already: a new key would print in English on a customer's invoice until each pack has it.
- Symptom it fixed: the note named the channel and each line the task's title, and the PDF and the API's answer carried both. The e-mail names only the organisation, the document's kind and its number.

## How does the person tell two alike lines apart?
- The draft's editor writes "Task T-12 (not printed)" under the description, read from the line's `source_line` (`erp_invoice_form_line_row()`). Two people's lines of one task carry the same words; their rates tell them apart. The person is not named there: the editor is open to ERP users outside the channel.

## Why has a time entry on a task no pencil?
- It is on an invoice. The task's time list says "On an invoice draft" or "On an invoice" on the row, and under the list, to whoever could change it otherwise, what can be done: undo the draft's tie, or write extra time as a new entry and take time off with a return invoice (`ws_task_time_hold_note()`, #23087).
- Symptom it fixed: the pencil was gone without a word, and the API and the assistant said "Undo the tie first" of an issued invoice, where the tie cannot be undone.

## Where does an invoice's name on the "Time spent" card lead?
- For who holds the ERP right: a draft to its editor, an issued or cancelled one to its page (`ws_task_time_invoice_page()`, #23087); a deleted draft is a plain text. Before, only a draft was a link, so a project's issued invoices could not be opened from the card.
