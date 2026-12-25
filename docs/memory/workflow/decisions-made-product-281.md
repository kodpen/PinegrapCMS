---
name: decisions-made-product-281
description: Decisions made, product part 281 (2026-12-22, architect): contact import and consent, membership days on a cancel, a flow's e-mail to a marketplace buyer, the live theme's file, a member's own upload
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-280.md`.
- Each entry applies a decision the owner already made to a place it did not name; the fix's own memory file holds the detail.

## Does a contact imported without an Opt In column start opted in? (architect, 2026-12-22, #17746, #17747)
- No. The rule of Create Contact (`decisions-made-product-136.md`) and of a sign-up that did not ask (`core/opt-in-not-asked.md`): nobody asked starts opted in. Import Contacts shows a switch, off at first, when the file has no such column ("These contacts agreed to receive commercial messages"); on, the new contacts are opted in and the consent record names the import.
- With the column, the column decides. Architect (2026-12-24): an empty cell, or a word that is neither yes nor no, asked nobody and takes no consent away. A contact on file keeps its value when the file has no column.
- A row that says no is written to every contact of the address, as the contact form and the API do; a yes never turns an earlier refusal back.

## Does a cancelled or refunded order keep the membership days it sold? (architect, 2026-12-22, #17812)
- No, by the #7204 rule (`decisions-made-product-34.md`): the line's days times its units come off the end, less what refunded returns took already; days other orders paid for stay; a past end closes the membership; a restored order gives them again.
- A membership with no end is never shortened or removed by a cancel, whoever gave it.

## Does a flow's e-mail to the record's person reach a marketplace order's buyer? (architect, 2026-12-22, #17817)
- No, as the SMS and WhatsApp boxes and the shop's own mails (`commerce/marketplace-order-status-sync.md`): the marketplace tells its buyer and the address is its relay. The run says why. An address the flow's author typed is not touched.

## May the live theme's file go to the Recycle Bin? (architect, 2026-12-22, #17780)
- No: the File Manager refuses to bin or delete the file of the theme activated for desktop or mobile, alone, in a selection or inside a folder, and says to activate another theme first. A warning is passed with one press and leaves the site unstyled.

## May a member open the file they sent with their own record? (architect, 2026-12-22, #17755)
- Yes, the signed-in user who submitted the record, by user id, for a field not kept for office use, through a widget that prints it on a page that member may view. The private upload folder stays closed to everybody else (`designer/designer-form-uploads-for-readers.md`).

Related: docs/memory/workflow/decisions-made-product-136.md, docs/memory/workflow/decisions-made-product-34.md
