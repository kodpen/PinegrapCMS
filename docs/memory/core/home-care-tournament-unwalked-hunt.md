---
name: home-care-tournament-unwalked-hunt
description: Browser walk of nine parts two earlier hunts left (home care firm, football tournament): quote, guest, photos, month's hours, moved visits, entries, a moved day, withdrawal, one row twice
---

## Which parts were walked, and what did each give?
On a sandbox in the browser at 1440 and 390 px, 2026-12-29 (#23249); the parts #23181 and #23189 name as not walked.

| Part | Result |
|---|---|
| 1. Enquiry, quote, acceptance by link, customer and contact | clean |
| 2. Family guest in a channel: what they see, a photo, sharing ended | clean |
| 3. Task photos: large, two at once, cut half way; a form sent twice | fixed: the chooser took one file |
| 4. Month's hours to an invoice, second run, credit note, two payers | clean |
| 5. "This and the following" to another hour and carer | clean |
| 6. Entry, bank transfer, test card, last place, waiting list | clean |
| 7. A day moved twice: e-mail, SMS, calendar file | clean |
| 8. Withdrawal before and after the last day: refund, place, invoice | left: #23284 |
| 9. Rows changed by API and MCP while the grid is typed into | clean |

## What was fixed?
- "Add a file" of a task page takes several files at once and names the one that failed (`workspace-task-files-adding.md`).

## What was left, and why?
- #23284: the refund window of an invoiced order says the event twice on each line; another PR held the file.

## What does the story show that is so by design?
- A guest of a channel sees messages, task cards and photos, no calendar, and gets no e-mail. When sharing ends the open tab, the link and the files refuse in words; words not yet sent in the guest's box are lost.
- An upload cut off is sent again by itself; only one that keeps failing is said.
- A last place bought by two at once is sold to both, with a bell to the team. The waiting list is mailed once for a freed place, and not at all after the closing day.
- A moved day: each move sends its own e-mail with the date before and now; the holder without any address (the contact's counts too) gets a text message when SMS is set up. A calendar file already taken changes only when taken again: same UID, higher SEQUENCE.
- An open Data table grid does not show a row another hand changed until something is saved in it. The late one of two writes on the same row is refused in words, on the screen, by the API (409 `changed_meanwhile`) and by the MCP; two different rows never meet.

## Which limits did the story meet?
- Expenses and the carers' cost are not set against a client in the profit by client; a bill between two payers is split by hand.
- The plan editor's end time does not follow a changed start.
- The starter's classic order page offers the customer no cancel; the designed order page does.

## What was not tried?
- A real card service (a stand-in driver was used) and a real SMS provider: the texts were read in the queue.

Related: docs/memory/core/home-care-firm-hunt.md, docs/memory/workspace/workspace-task-files-adding.md, docs/memory/commerce/event-changed-notice-sms.md
