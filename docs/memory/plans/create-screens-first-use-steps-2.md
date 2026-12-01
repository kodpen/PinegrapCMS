---
name: create-screens-first-use-steps-2
description: Steps CT1 (Contacts: empty contact, empty list), CC1 (Create Campaign's recipients card) and NM1 (a Workspace picture whose file is gone) of the plan create-screens-first-use
---

## CT1: what is refused?
- `pg_contact_form_refusal()` (`includes/forms/contact_form.php`, read by `add_contact.php` and `edit_contact.php`) refuses a contact that has none of: first name, last name, nickname, company, e-mail address, a phone number (business, home, mobile). The text: "Enter a name, a company, an e-mail address or a phone number."
- An old contact that is empty opens as today and is saved once one of them is typed. Import, the API and the checkout are not changed.
- The screens' refusals (this one, the e-mail address, the contact group) come back on the form with what was typed kept, as the other edit screens do, not on the error page with "Go back".

## CT1: what does the list do with no contact?
- `includes/fn/contact_list.php`: with no contact the range's start is the default month, never the timestamp 0 (the heading read "January 1, 1970").
- The empty table says "No contact yet." with "Create Contact" and "Import" by their rights when the site has no contact at all; a filter that matches nothing keeps "No record found."
- The edit screen's title for a contact with no name is "Edit Contact", without the hanging colon.

## CT1: tests and screen check
- The refusal by each field alone, spaces only, and all empty (red first); the range's start with and without a contact; which empty text is shown.
- Sandbox: an empty save, a save with only a phone, an old empty contact edited, the list with none and with one contact; 1,440 and 390 px, light and dark.
- Memory: `ui/contact-list-filters.md` and a file under `ui/` for the refusal.

## CC1: what does the recipients card say?
- `add_email_campaign.php`, when no group is listed (`total > 0` for none, `ui/email-campaign-recipients-by-purpose.md`): a plain note in place of the red box, one of three.
- Groups exist and the person may open Contacts: "No contact group has a contact with an e-mail address yet." with "Create Contact" and "Import".
- The person reaches no contact group: "You have no contact group to send to. Ask an administrator." No group on the site: "There is no contact group yet." with "Create Contact Group" by right.
- Under each: "You can still send the message to the address below." The also-send-to box stays.
- The card's heading "E-Mail Message To My Contact Groups" becomes "Recipients", "E-Mail Message From" becomes "Sender".
- One pure function picks the case from the counts and the rights; tested for the three cases and for a listed group.
- Sandbox: each case, then a group with one subscriber; 1,440 and 390 px, light and dark. Memory: the file above.

## NM1: what does a missing picture show?
- A picture block of a note or a message (`ws-media-image`, drawn by `includes/workspace/note_media.php`) whose file does not load shows the file's icon, its name and "This file is not available." in place of the empty frame; the block's edit button is hidden, the remove button stays.
- Decided in the browser on the picture's `error` event, so no request is added; the note's stored markup is not changed, and the picture is back once the file is restored.
- Test: the pure part that builds the fallback from a name. Sandbox: a note and a channel message with a picture, the file moved to the Recycle Bin and restored; light and dark. Memory: a file under `workspace/`.

Related: docs/memory/plans/create-screens-first-use.md, docs/memory/ui/contact-list-filters.md, docs/memory/ui/email-campaign-recipients-by-purpose.md
