---
name: decisions-made-product-160
description: Decisions made, product part 160 (2026-12-04), forms: a form widget standing on several pages is held as one form by its form name; a form gets a "Waits for a reply" setting that starts by its fields
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. An earlier part: `decisions-made-product-159.md`.
- Both questions were asked on a wrong reading of the owner's request (it was about the blog) and called void in a channel note; he answered them afterwards, and what each describes is true in code, so the answers stand.

## Is a form widget on several pages one form? (owner, 2026-12-04, agent channel poll 18, message 334)
- Before: the form widget is a shared component; on each page it stands on it makes that page's own form, named after the page (`designer/custom-form-sync.md`). The dashboard's Form submissions card and Submitted Forms showed one form per page, the total nowhere.
- Offered: "A: Blok tek form olsun" (one form, a new column for the page a submission came from), "B: Yalnız panoda toplansın", "C: Bugünkü gibi kalsın".
- His answer, typed: "Form adı ile tutulsun".
- Decided: forms are held by their form name. A shared form widget gives every page it stands on one form name, and the lists show the forms of one name as one form with its total.
- No schema: he did not choose A. Each page keeps its own `custom_form_pages` row and its submissions; the page a submission came from is the form's page, which is already stored.
- Nothing collected is moved or renamed by an update; a form takes the shared name when its widget is saved again.
- Built by FN1 to FN3 (#13241, #13724, #13728): `designer/custom-form-shared-name.md`.

## Does a form say whether it waits for a reply? (owner, 2026-12-04, agent channel poll 16, message 329)
- Before: every complete submission without a reply counted as unanswered, also a newsletter sign-up, a survey or a quiz (`visitors/record-pages-measured-today.md`).
- His answer: "A: Ekle, akıllı başlasın". Not chosen: "B: Ekle, hepsi açık başlasın", "C: Ekleme".
- Decided: a form has the setting "Waits for a reply". A form with a free text field (a text area) starts on, a form without one starts off; the site's owner changes it in the form's settings.
- A form that does not wait is in no unanswered count; its unread count and its list stay.
- Schema approved with the answer: one column on the form's settings (`custom_form_pages`).
- A content form (the blog form, a collection) waits for no reply by part 158 and is not offered the setting.
- Built by FN4 and FN5 (#13240, #13783): `designer/custom-form-awaits-reply.md`, `designer/form-awaits-reply-switch.md`.

Related: docs/memory/designer/custom-form-shared-name.md, docs/memory/workflow/decisions-made-product-158.md, docs/memory/designer/custom-form-sync.md
