---
name: decisions-made-product-485
description: Decisions made, product part 485 (2026-12-30, owner poll 13553): a new list or record widget of a collection comes with "Include the contents in translation" on; running sites keep theirs
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-484.md`.

## How does "Include the contents in translation" come on a collection? (owner, 2026-12-30, poll 13553)
- Before: the switch (`translate_records`) was off on every list and record widget, in every starter design too, as records are as often what visitors wrote as what the site publishes. A site with several languages showed its articles untranslated until somebody found the switch.
- How it came up: the walk of a translated picture's recipe on the test site met a blog whose posts were missing from the Translations screen. Since that day the screen names the collections left out (`ui/translations-screen-records-left-out.md`).
- The ways offered: on for what is newly added, running sites untouched (recommended); the same, and running sites' collections count as on at the update; stays off.
- Owner: "Yeni eklenenlerde açık gelsin".
- Decided: a new Form List View or Form Item View widget of a form marked "Use as a collection" comes with the switch on: in the designer, from the collection pages maker and in the starter designs. A widget of any other form comes off, as before.
- Running sites: no widget is rewritten, a missing setting still reads as off, no migration step.

## How is that read? (architect, 2026-12-30)
- A widget that shows a person only their own records (`access_control` is `submitter_only`) comes off even on a collection: the poll said that forms visitors write stay off. Told to the owner in the agent channel the same evening; a correction of his replaces this line.
- The setting is written whether or not the site has a second language; it works once one is added.
- It is set when the widget's form is picked, and when the widget's own Collection row turns its form into a collection. Nothing else changes a switch set by hand.

Related: docs/memory/workflow/decisions-made-product-480.md, docs/memory/designer/designer-content-translation.md
