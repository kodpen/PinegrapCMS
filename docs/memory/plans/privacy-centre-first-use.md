---
name: privacy-centre-first-use
description: Plan (owner 2026-12-02): what a first use meets on Contacts › Privacy centre; steps PC1-PC5: the Rules view, a request's Answer tab and words, the export's requests, the erasure and export tables
priority: 6
---

## What is asked?
- Owner (2026-12-02, agent channel): the screen tours go on, wide and on a phone. Contacts › Privacy centre was run in a browser: a rule switched on, saved and dry-run, a request typed in by staff and taken to its Answer tab; the export asked for that person.

## What was seen?
- The Retention rules card sits under the Personal data table of 71 lines: 6,400 px down the page wide and 8,800 px on a phone, where the table scrolls sideways. A save comes back to `#privacy-rules`, so its notice, drawn at the page's top, is never seen.
- Every rule of the catalogue has a row whatever the site uses (the loop of `pg_privacy_centre_rules_card()` has no condition): "Amazon orders" and the line about it under the rows show on a site with no Amazon account. TT5b adds another.
- "Each form's own period" is a `<summary class="pg-field-label">`: a bold label with no mark that it opens.
- In Turkish the segment "Inventory" reads "Stok": the shared text's commerce meaning.
- A privacy request has three Turkish names on one screen: "İstekler" and "İstek" (segment, tab), "Başvuru ekle", "Talep" (the steps). KVKK's word is "başvuru".
- The Answer tab after "I checked who asks": Gather is open and "Write the answer", the current step, is folded, while "Send the answer" in the foot is enabled: the e-mail can go without its text ever being on screen. A step's summary has no mark that it opens.
- Step 1 says one thing twice (its line and the staff note under the box); the note's Turkish is wrong ("verileri ait olan kişiden").
- The request's facts name the proof of the address "Address" ("Address: Typed in by staff").
- The Requests list leads with the kind, which carries the link; the person is second.
- Personal data export answers "The site keeps nothing for this person" for someone whose only record is their request, and the prepared answer says so too, while `privacy_requests` holds their name, address and text: the erase list has the table, the export's sections do not.

## Which rules hold?
- `core/privacy-centre-decisions.md` binds every step: rules opt-in and off, a dry run and a yes, who changes them. Nothing here changes what a rule removes or what an answer does.
- The Answer tab keeps its four steps and the stepper (`core/privacy-request-answer.md`); which step is open changes.
- "Add request" keeps the e-mail address required (`workflow/decisions-made-product-143.md`).

## Which steps?
- PC1 (M) Retention rules is a view of its own; a rule bound to a provider or a module shows only where it can matter; the fold; the segment's word. Opened on a sandbox.
- PC2 (M) A request: "Write the answer" open after the check, the steps' marks, the list led by the person, one word for a request, the texts. Opened on a sandbox.
- PC3 (S) The export has a section for the person's own privacy requests. Opened on a sandbox.
- PC4 (S) Personal data erasure and export: what their tables say, the export's button; after PC3: `privacy-centre-first-use-pc4.md`.
- PC5 (S) Erasure: an open request holds it (poll 28); after PC4: `privacy-centre-first-use-pc5.md`.

## Which order?
- PC1 and PC3 can run together. PC2 starts after PC1 has landed (both change `includes/fn/privacy_requests.php`). PC1 and TT5b of `sales-channels-global` both change the rules card: the second starts after the first has landed.
- Details: `privacy-centre-first-use-steps.md`.

## Close-out
- PC1 corrects `core/privacy-rules-card.md` and `privacy-centre-screen.md`, PC2 `privacy-requests.md` and `privacy-request-answer.md`, PC3 `personal-data-export.md`. The worker of the step that lands last deletes the plan's four files.

Related: docs/memory/core/privacy-centre.md, docs/memory/core/privacy-rules-card.md, docs/memory/core/privacy-request-answer.md, docs/memory/plans/sales-channels-global-tt5b.md
