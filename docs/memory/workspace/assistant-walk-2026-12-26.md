---
name: assistant-walk-2026-12-26
description: A walk of ten turns with Pinegrap AI in the panel's Ask the assistant on the trial site (2026-12-26): what it did right, the faults seen, and which plan holds each
---

## What was walked?
- "Ask the assistant" on Today and on Edit Product, as an administrator, in Turkish: a new product (price given in a currency the shop does not sell in), three changes in one request with a sales question, a question on a field of the open screen, a shelf change, an order's invoice and delivery note, a blog draft with a figure from the web, two deletions and a band on the home page, a new conversation, a page design. Everything made was deleted again; the design proposal was dismissed.

## What did it do right?
- It did not write before a yes; it noticed the shop's base currency and asked; a new product starts off sale and the card warns "no image, in no product group"; three changes came as one card; a draft was saved at once with its link; a second apply of the same new product was refused with the reason; "Apply all (2)" decided two cards.
- The head showed the screen's record ("About: <product>"); a new conversation started at 4% context and knew nothing of the one before; it did not invent an exchange rate; it said plainly what it cannot do.
- Turns took 10 to 22 seconds and 1 to 8 steps.

## Which faults does `plans/assistant-answers-true.md` hold?
- An order's total a hundred times too high in one answer (AT1). "Short description" written into the product's name (AT2). A page's CSS replaced unread (AT3). Two cards for one new product (AT4). Inner ids, a counting line and a taken-back half sentence in answers, times in UTC (AT5).
- A collection's post named as a form with raw field names, options by stored codes (AT6). "Cannot be undone" on a new record and an edit, "Apply all" silent on a deletion for good, two names for the bin (AT7). An untranslated card sentence (AT8). Screens named without a button, the talk jumping to its top under a confirm box (AT9).

## Which faults do other plans hold?
- Questions came as numbered text, never as cards, four times (which currency, which blog, which of three pages named "Home Page", which order): `assistant-asks-alike`. It also did not use the site's own start page to propose one.
- The web: "no access permission for this address", and asked in so many words to request the permission it only said it had not looked; no card, no word on where the permission is given: `assistant-looks-back`, and the owner's word that an assistant asks for a permission it lacks.
- It cannot see what it designed ("Not tried in a browser" on the card): `assistant-looks-back`.
- An invoice or delivery note cannot be made and no file given: `assistant-chains`.
- One fold "Earlier conversation", no list of past talks: `assistant-conversations`.
- It reads the saved record, not what stands typed in the form, and did not offer to look at the screen: `assistant-actions`.
- After a card was applied the open Edit Product form kept the old value, and after the product went to the bin the form went on with Save offered: `workflow/decisions-made-product-403.md` (an open screen shows the change).

## What was not tried?
- Claude in the same window, a channel's assistant, the Studio's tab, a flow's assistant box, a person with fewer rights, a phone, the sales figures against the Sales report, a save of the stale form, anything that sends.
