---
name: town-hall-week-hunt
description: Bug hunt of a small town hall's week (2026-12-23, #19309): a notice that ends by itself, a replaced tender document, a request between departments, minutes in the search; fixed, clean, left
module: record_site_link, auto_dialogs
---

## How was it walked?
- The City Hall template on a sandbox, at 390 and 1,440 px, as a resident, a visitor, the press office (Manager) and two clerks (User with edit rights on the design's folder).

## What was fixed?
- "Change Status" on a request's page opened the page's design, where the request does not appear, so neither its status nor its department could be set. It opens Edit Submitted Form (`designer/record-write-site-link.md`). Every template with a request page has this button.
- A pop-up went on showing the sign-in page once the page in it had come off the site (`auto-dialog-page-gone.md`).
- A tender document replaced by a corrected one of the same name lost its address (`file-replaced-same-name-hunt.md`).
- A site installed with a template saved every upload field without its folder: documents and pictures stood in no folder of the File Manager and in no site search (`design-template-install-at-setup.md`). A site installed before gets the folders with the next Publish that changes the form's page in the designer (read in the code); files sent until then keep folder 0.
- City Hall 2.2.5: the e-mail a resident gets names the reference code, as the staff's e-mail did.

## What read clean (tried)?
- The request with a photo from a phone, both e-mails, the account it opens, the messages of both sides and their e-mails, the way over three departments to Closed, My Requests.
- A resident's photo: opened by the sender and the staff only; deleted by the staff, its address answers 404.
- Site search: a decision two years old by title and by reference number, a tender by number, the text of its PDF.
- Notices, calendar, request, booking and council pages: names, headings, order and focus ring by keyboard, no sideways scroll at 320 px.
- Visitors names the notice with its views.

## What was only read?
- The closing time of a form (`core/application-review-programme.md`), the erasure of a person (`core/personal-data-erasure.md`).

## What was left?
- Issue #19317: staff cannot find a request by its reference code in the site's own list.
- At 200 % text on a phone the site's name in the header is wider than the screen.
- Missing features, not faults: a form's own closing time without an application programme; a status change tells neither the resident nor the new department; one document a notice; no skip link; an auto dialog has no end date.

Related: docs/memory/designer/town-hall-winter-hunt.md, docs/memory/designer/design-template-cityhall.md, docs/memory/workflow/bug-hunt.md
