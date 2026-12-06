---
name: decisions-made-product-161
description: Decisions made, product part 161 (2026-12-04), designed forms: wider conditions and "Try the form" on the canvas, six new form fields, a summary of answers
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. An earlier part: `decisions-made-product-160.md`.
- The owner's words to the architect (2026-12-04): forms get "şu seçilince şu gelir" choices, "sayfa tasarımcısında da benzer davranışlar ile davranmalı", and new fields as in Microsoft Forms, "yıldız alanları vb", to make forms stronger. One drawing carried the three questions.

## Are a form's conditions widened? (owner, 2026-12-04, agent channel poll 23, message 354)
- Before: "Shown when" and "Required when" took one other field and answers typed one per line; the canvas drew the field always, with a chip (`designer/custom-form-shown-when.md`).
- His answer: "A: Çizimdeki gibi, hepsi". Not chosen: "B: Yalnız tasarımcı davranışı", "C: Lansmandan sonra".
- Decided: answers are picked from the other field's options; up to three conditions joined by all or any; the tests is, is not, is filled, greater than, less than; the same rule on a field group and on a step; a switch "Try the form" on the canvas makes the form behave as on the site.
- Rules stored today keep working unchanged. No schema. In the open version.

## Which fields are added to the Form palette? (owner, 2026-12-04, agent channel poll 24, message 355)
- His answer: "A: Altısı da, şimdi". Not chosen: "B: Yıldız ve ölçek şimdi", "C: Liste değişsin".
- Decided: star rating, scale (0 to 10), table question (Likert), ranking, picture choice and the "Other" option, each its own step, in the open version. Each works on a phone and can be used in a condition.
- No schema was asked: a kind is kept in `form_fields.rules`. A step that needs a column stops and asks.

## Is a form's answers summary shown? (owner, 2026-12-04, agent channel poll 25, message 356)
- Before: Submitted Forms listed and exported submissions; nothing summed a question's answers.
- His answer: "A: Evet, şimdi". Not chosen: "B: Evet, lansmandan sonra", "C: Gerekmez".
- Decided: Submitted Forms narrowed to a form gets a "Summary" tab: the average for a rating or a scale, the spread for a choice, the latest answers for a text. The list and the export stay. No schema.

## Where is it built?
- Built in 2026.11 (`designer/custom-form-surveys.md`); the drawings in words: `designer/form-conditions-drawing.md`, `designer/form-new-fields-drawing.md`, `ui/form-summary-drawing.md`.

Related: docs/memory/designer/custom-form-surveys.md, docs/memory/designer/custom-form-overview.md, docs/memory/workflow/decisions-made-product-160.md
