---
name: trade-fair-stand-hunt
description: A firm's stand at a trade fair (#20140), walked from the landing page's form on a shared tablet to the scanner's file and the lists: what was fixed, what read clean, what was left
module: kiosk, contact_import, pasted_address
---

## What does the walk cover?
- On a sandbox: a landing page with a short form behind a `?t=` code, filled in turn on one tablet with and without kiosk mode, in Turkish and English, with the connection cut; two scanner files imported; the day's list, the duplicates, the group, the campaign's recipients, Lead sources; Add Contact at 390 px.
- The contacts of a fair were walked before: `core/trade-fair-contacts-hunt.md`.

## What was fixed (#20140)?
- Import Contacts and Import Users knew English and Turkish headings only: a German scanner's file made contacts with no name (`core/contact-import-cells.md`).
- A colleague is signed in on the tablet and a visitor leaves the e-mail empty: the visitor's name, firm and phone were written over the colleague's own contact. An address box left empty now lets the first name tell the two apart, as a typed address did (`pg_cf_first_name_is_someone_else()`).
- Kiosk mode's warning and Exit button stayed in the first language after the visitor chose another (`platform/kiosk-mode.md`).
- A kiosk's time-out without a connection ended on the browser's error page for good (`platform/kiosk-warning-and-tabs.md`).
- A site form pressed without a connection was lost with what was typed (`platform/visitor-slow-connection-hunt.md`).
- "+49 (0)171 …" was dialled with the zero (`ui/contact-call-number.md`).
- One tablet is one visitor address: from the eleventh form in an hour everybody is refused ("Per visitor address", Site Settings, Accounts and sign-in, Forms and spam). The help now says to raise it for such days. Kiosk mode lifts no limit, as anybody can switch it on with a link.

## What read clean?
- Between two visitors of a kiosk no answer, tick or language stays; the code of the start address is on every entry.
- The fourth form of one e-mail address in a day is stored without a contact, as `waf/form-limit-mail-held.md` says: at a stand this meets colleagues who all give info@.
- The list by form, code and month; the group's count and the campaign's opted-in count; Add Contact on a phone.

## What was left?
- A colleague whose account has no contact yet: the first visitor without an e-mail address becomes it, as for any member's first form.
- A scanner's single "Full name" column is not split into two names; it is named as not recognised.
- An ERP quote keeps no campaign code: what a fair brought is read from the forms, the orders and Lead sources.
- Read in memory only, not walked: the booking at the stand, the coupon's last day, the thank-you campaign's sending, erasing a person.
- No real tablet: Chromium with a tablet's name. Safari was not tried.

Related: docs/memory/core/trade-fair-contacts-hunt.md, docs/memory/ui/tablet-hunt.md
