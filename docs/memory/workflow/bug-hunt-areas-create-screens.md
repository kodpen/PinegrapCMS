---
name: bug-hunt-areas-create-screens
description: Bug hunt of the create screens after plans create-screens-first-use and contact-opt-in-default (2026-12-02): three faults fixed, what was opened on a sandbox and read clean, what was left
---

## What was the area?
- What CE1, FD1, CT1 + OD1, CC1 and NM1 changed (#12799 to #12808): Create and Edit Contact, the contacts list, the panel calendar and the event form, the Forms screen's Create and Add a submission, Create Campaign's Recipients card, a note's missing picture.
- Opened on a `setup_sandbox.sh` instance, panel in Turkish, at 1,440 and 390 px, light and dark, as `admin` and as the role 3 user `ayse.yilmaz` (contacts, e-mails, forms and calendars rights, no contact group).

## What did it fix?
- The contacts list's cell edit emptied a contact's only name (or e-mail, phone, company) and left an empty contact that Edit Contact then refused: now refused with the screen's text (`ui/list-table-quick-edit-contacts.md`).
- Add a submission with no form to add to showed an empty pick list and a Continue that drew the same screen: now "No form yet." with "New form" by right (`ui/forms-screen-create-menu.md`).
- The empty contacts list's "Create Contact" and "Import" were two bare links read as one phrase: now buttons, as on the Forms list and Create Campaign (`ui/contact-list-filters.md`).

## What was read or opened clean?
- Create Contact: an empty save comes back with the message on First Name and at the top, Opt-In off with its line; the refused form keeps what was typed; no PHP notice, no console error.
- Contacts list with no contact: no 1970 range, the door line. Recipients card: the listed groups, "no_address" with no contact, "no_access" for a User; "Sender" heading.
- Calendar: day numbers link with the viewed calendar, the star and the "* Not published" line in month and week views; Create Event on a picked day opens 09:00 to 10:00; a save with no calendar marks the list. Forms: the menu, "New form" up to the designer with the Custom Form block placed in a new design.
- NM1: the fallback card replaces only the writing box's preview (`.ws-rich-block-view`), which the editor's snapshot leaves out, so the stored note keeps the picture.

## What was left?
- The week view draws only days that hold an event, so a day without one is no link; the toolbar's Create Calendar Event stays the door.
- The Forms list's "Submitted" cell for a submission with no user reads "… [Unknown]" and is cut at 1,440 px (not of these steps).
- Not opened: "New form" into an existing design's new page tab (the sandbox has no visual design), Add a submission with no form for an administrator (the unit test covers its button).

Related: docs/memory/workflow/bug-hunt.md, docs/memory/ui/contact-form-refused-save.md, docs/memory/ui/forms-screen-create-menu.md
