---
name: mail-bounce-screens-hunt
description: The bug hunt of the bounced and suppressed address screens (campaign delivery report, Suppressed view, export column, contact card badge and Allow again): what was fixed, what read clean
module: mail_bounce_report
---

## What was fixed?
- Contacts › view "Suppressed Addresses" listed only contacts last changed inside the date period on screen; an old contact whose address bounced today was missing. It now reads no period, as the hot and duplicates views (`pg_contact_list_reads_period()`, `includes/fn/contact_list.php`, `view_contacts.php`).
- The contact card's "Allow again" returned before the save: a name or field typed on the card before the click was lost without a word. It now lifts the block and saves the card as Save does, then opens the card again (`edit_contact.php`).
- The activity line "E-mail to … is allowed again." named the user UNKNOWN for staff; it now names the signed-in user (`pg_mail_bounce_clear()`).

## What read clean on a sandbox (Turkish panel, 1440 and 390 px, light and dark)?
- Campaigns tab, Finished: delivered, suppressed, bounced back and complained badges agree with the rows (hard, repeated soft, complaint, manual, a recipient skipped by the gate, one given up after attempts, an address bounced by two campaigns counted once under the later). Turkish labels; the counts sit behind "Details" on a phone, as every list cell.
- Contact card: Turkish badge and kind, relative time, no badge for a contact with no address or a cleared row, an address with quotes and `<` escaped.
- CSV export `mail_status`: the kind for a suppressed address, empty for a cleared, soft-below-limit or empty address; mixed-case stored addresses match.
- A role 3 user reaches the view only with contact-group access, as every view.

## What was left?
- A cleared address still counts as bounced under its campaign (the record keeps the kind as history), as `mail-bounce-screens.md` says.
