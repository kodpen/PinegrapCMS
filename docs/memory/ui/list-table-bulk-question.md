---
name: list-table-bulk-question
description: The question before a list's bulk action (Delete Selected, Cancel Selected) ends with "Rows selected: 3": where the number is written, why on the press, Submitted forms, wording for both languages
module: list_table
---

## Where does the number come from?
- From the list's script, for every list: `Driver.prototype.countQuestion()` (`assets/js/pg_list_table.js`) adds it to the button's `data-confirm-content`. A screen prints its question without a number; a new bulk button inside `.pg-list-table-actions` gets it by itself.
- It is the bar's count: the rows picked, or for Select all the rows counted less those left out (`list-table-select-all.md`).

## Why on the press and not as the selection changes?
- Submitted forms asks the server for its question again after each change (the rows of Record rows fields that go with a form) and writes the attribute late. On the press, in the capture phase, the number is added to whatever the question is then; the number of an earlier press is taken off first.

## Why "Rows selected: 3" and not "3 contacts will be deleted"?
- Turkish keeps the noun singular after a number, English does not; this sentence holds for one and for many (`pg_list_table_texts()['question']`). It stands last, so a question's first sentence can stay the dialog's title.

## What has no number?
- A bulk button that asks nothing, and the filter panel's own Delete, which acts on the filters, not on a selection. Workspace Data tables name the count in their own dialog.

## What was the symptom?
- "WARNING: Selected contacts will be permanently deleted." read the same for three rows and for all of them (issue #18524, PR #18597).

Related: docs/memory/ui/many-rows-one-action-hunt.md, docs/memory/ui/list-table-driver.md
