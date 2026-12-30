---
name: decisions-made-product-480
description: Decisions made, product part 480 (2026-12-30, owner poll 13495): a field only staff see comes with its translation switch off on a form that is not a collection; collection forms keep it on
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-479.md`.

## Does a field only staff see ("Office use only") go to the translation? (owner, 2026-12-30, poll 13495)
- Before: while a record widget had "Include the contents in translation" on, every text box and text area of the form's records went to the translation, a field marked "Office use only" among them; a field's switch was on unless somebody turned it off (owner, 2026-10-23: a per-field switch, existing and new fields stay included).
- How it came up: a run of 2026-12-30 with made-up records found a staff-only note among the texts a record widget sends to the translation.
- The ways offered: off, and who wants turns it on, for existing and new staff-only fields (recommended); never translated, the switch taken away; as it is.
- Owner, in his own words under "Başka": "1. seçenek ancak koleksiyon olanlar açık blog gibi diğer formlar ekleme sırasında kapalı anahtarlı olsun".

## How is that read? (architect, 2026-12-30)
- A form used as a collection (`custom_form_pages.collection`, a blog for one): nothing changes; its staff-only fields stay in the translation.
- Any other form: a staff-only field comes with its switch off, an existing field as well as a new one (the first way said both); who wants turns it on, and a switch turned by hand stays as set.
- A field that is not staff-only keeps the decision of 2026-10-23.
- The price, told to the owner: on such forms the stored translations of existing staff-only fields go at the first scan; a site that shows one translated turns its switch on and translates again.
- The reading was sent to the owner the same evening; a correction of his replaces these lines.

## What follows for the PR?
- One small PR after the field list's writing half has landed (`decisions-made-product-482.md`); no schema change.
- The default holds on a designed form too: the form page's next design save does not turn the switch back on (a test).
- The default turns with "Use as a collection"; a switch set by hand stays (a test).
- Only the uses of those fields go at the first scan; a text another field or page uses stays (a test). The piled-up texts of poll 13474 are not touched (`decisions-made-product-478.md`).

Related: docs/memory/workflow/decisions-made-product-478.md, docs/memory/designer/custom-form-translate-switch.md
