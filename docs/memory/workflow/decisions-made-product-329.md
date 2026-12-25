---
name: decisions-made-product-329
description: Decisions, product part 329 (2026-12-24): polls 430 (invoice number), 443 (trial box), 447 (24-hour queue), 461 (search order), 462 (password hint), 463 (list consent), 470 (answer by choice)
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-328.md`.

## Can an invoice series start at a number the firm writes? (owner, 2026-12-24, agent channel poll 430)
- Owner: "\"Sonraki fatura numarası\" yazılabilsin". A series has a "Next invoice number", changeable until its first invoice and locked after; a number never skips or goes back (#19127).

## Is a trial subscription's first box sent before it is paid? (owner, 2026-12-24, agent channel poll 443)
- Owner: "Deneme kutusu gönderilsin, işaretlensin". The first box is prepared when the trial starts, as before, and reads "Trial, not yet paid" on the pick list, the packing screen and the order until the first charge.
- Poll 432 asked the same with a title that clashed with its recommended option; he said so and it was asked again.

## What does the walk-in queue do in a place that never closes? (owner, 2026-12-24, agent channel poll 447)
- Owner: "Bekleyen kalır, numara kaldığı yerden sürer". Waiting people stay and are called first; the new day's first number is the highest waiting or called number plus one, 001 when nobody waits. The daily cap and the report go by the calendar day (#19443).

## In which order does the Search Results widget list what it found? (owner, 2026-12-24, agent channel poll 461)
- Owner: "Üç seçenekli sıra ayarı". The widget's "Order": products first (the default), pages first, by relevance (#19638).
- The architect's readings: featured results stay on top; one pure ranking function, also used by the shop's own search box (whole text in the name, every word in the name, whole text elsewhere, every word elsewhere, under the default sort only); the classic search page is unchanged.

## Does a new site offer a password hint? (owner, 2026-12-24, agent channel poll 462)
- Owner: "Yeni sitede kapalı başlasın". A new installation starts with "Password hint" off; installed sites are not touched (#19637).

## Is ticking a mailing list on a form consent to its mail? (owner, 2026-12-24, agent channel poll 463)
- Owner: "Liste işareti izin sayılsın". A visitor who ticks a list is subscribed to it; no second box is needed (#19688).
- The architect's readings: the save decides; a first box cleared writes the shown lists' rows as 0; a single opt-in form of a signed-in visitor writes `contacts.opt_in` 1; a double opt-in list counts at its confirmation.

## Where does a designed form say who gets the answer of a choice? (owner, 2026-12-24, agent channel poll 470)
- Owner (2026-12-24): "Tasarımcıda, Form Ayarları'nda". Custom Form Settings get "Send the answer by choice": an address for each choice, kept in the page's record like the notification address and not in the design, so an export or a template carries nobody's; a renamed choice keeps its address (`designer/custom-form-choice-mail.md`).
- The architect's readings: Edit Field stays read-only and shows the addresses; another page's form shows them to read; the notification address goes on as before.

Related: docs/memory/workflow/decisions-made-product-328.md
