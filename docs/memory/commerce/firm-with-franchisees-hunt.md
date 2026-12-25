---
name: firm-with-franchisees-hunt
description: Bug hunt of a firm and its franchisees (2026-12-24, #20212): application in two sittings, private pages, a page a shop, an order by invoice, a campaign, a shop sold on; fixed, clean, left
module: record_old_address
---

## Which story was walked?
- On a sandbox (panel in Turkish, site in US Central, two franchisees in Germany and Austria), with the classic form, list and record pages: the application saved for later and completed, the shops' pages with "Allow submitter to edit", the list "Our shops" with Browse, an order paid later under a group's minimum, a campaign to the group, and a shop that goes to a new person.

## What was fixed (#20212)?
- The 301 from a renamed record's old address ended in a bare question mark (`platform/record-rename-address.md`).
- The edit form of a Form Item View page wrote a PHP warning for a form editor, who may edit and not delete.

## What was met and is fixed elsewhere?
- "Save for Later" sent nothing while a required field was empty, and the button of a draft's edit form read "Completed": both in #20181.

## What holds (tried)?
- A draft keeps its answers and its uploaded file; completing it asks the required fields and then sends both e-mails.
- A closed shop leaves the list at the next request and stays on its owner's own list; a renamed one keeps its old address.
- A record edited by its sender or its Form Editor alone; another member is refused.
- The minimum order in the cart and at submit; the order's e-mail, its days in the buyer's time zone.
- A shop sold on, one account kept: e-mail changed on Edit User and "Reset Password & Send Link" end the old sessions. The contact keeps the old name and address until somebody changes it or the first checkout does; the waiting campaign mail follows the contact then.
- A shop sold on, a new account: name it as the record's Form Editor and disable the old account. A list for the owner needs its viewer filter's "editor" on.

## What does the software not do?
- Change who sent a record, or move orders from one account to another.
- Show who has not read or agreed to a changed page of the site (a Workspace message can ask for it).
- Ask an applicant for one missing paper, unless the programme marked the entry not eligible.
- A draft completed on its record page makes no contact and joins no group (`designer/custom-form-quiz-gives.md`).

## What was not walked?
- The site in a second language, the application programme's scoring, a designed list with its map (`platform/three-branches-hunt.md`), agreed prices (`dealer-buys-hunt.md`), sending the campaign.

Tests: `tests/firm_with_franchisees_test.php`, `tests/record_old_address_test.php`.

Related: docs/memory/core/form-item-view-edit-access.md, docs/memory/core/job-opening-hunt.md, docs/memory/core/email-address-moved.md
