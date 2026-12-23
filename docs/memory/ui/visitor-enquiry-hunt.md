---
name: visitor-enquiry-hunt
description: Bug hunt of a visitor's enquiry from the site form to the answer (#18663): two repliers, search, old dates, contact, a flow's answers; what read clean and was left
module: form_reply, submitted_form_list
---

## What was fixed (#18663)?
- Two colleagues answering one submission both sent, unaware of each other: the second press is held back once (`submitted-form-reply-card.md`).
- The search box of All Submitted Forms found an enquiry only by its contact's first name, form name or reference code. It now reads every answer (address, surname, phone, message) as one joined text in `pg_submitted_form_list_search()`; `pg_submitted_form_list_kept_source()` raises `group_concat_max_len`, whose default 1024 bytes would hide the end of a long message.
- The list opens on the last month, so an enquiry of months ago gave only "No records found." When older submissions exist the empty list says so and offers "Show all dates" (`pg_submitted_form_list_older_empty()`); the search text is typed again after it.
- Edit Submitted Form did not name the contact: the Summary card's "Contact" line opens it for who may (`pg_submitted_form_contact_row()`).
- A flow's "Read a record" gave only typed answers of a submission: a chosen topic, check boxes and dates were missing in the task and in "Sort incoming forms" (`workspace/workspace-flows-record-get-box.md`).

## What read clean?
- A classic and a designed page's form (the Clinic template's contact page), as guest, member and known contact, at 390 px: the confirmation, both e-mails, Reply-To, Turkish letters, emoji, `&<>`, a long text, a file, the consent box.
- "Send reply" pressed twice sends once. In a site conversation each side is mailed the other's post and the link lands on it.
- The Workspace drawer's new task is prefilled with title and link; a flow opens its task from the form.
- CSV and Excel export of one form; Delete takes the answers, the reply and the file rows with it.

## What was left, and why?
- "Send reply" drops an unsaved change of the form's fields, and Save drops a typed reply; only the browser's own leave question warns.
- The toolbar's Export writes the filtered form and dates, not the search box's rows; the list's own "Export this view to Excel" does (`list-view-export-core.md`).
- A known address sent by a guest makes a second contact: settled, left to the duplicates screen and merge (`ws_lead_contact_find()`).
- The reply e-mail does not repeat the visitor's question, and "Answered" stays when the visitor writes again in a conversation: product choices, asked.

Related: docs/memory/ui/submitted-form-overview.md, docs/memory/designer/custom-form-mails.md
