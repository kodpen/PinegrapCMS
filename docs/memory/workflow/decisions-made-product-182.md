---
name: decisions-made-product-182
description: Decisions made, product part 182 (2026-12-06): a signed Signature field cannot be deleted; sending domain rates over 7 days; shop templates shown in the gallery of a shop-off site
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-181.md`.

## Can a Signature field with signed submissions be deleted from a classic custom form? (owner, 2026-12-06, agent channel poll 64, message 921)
- Fault (#14099): View Fields › Delete Selected and Edit Field's Delete removed the field's values and the drawn file while its `form_signatures` rows stayed; the past submission showed no signature and its document hash could not be checked.
- Asked: refuse, take the field off the form and keep the past signatures, or delete the signature records too.
- Owner: "Silinemesin".
- Decided: a Signature field, and an Information field that is part of a signed document, is refused while signed submissions exist; the screen says how many. Once those submissions are deleted the field can be deleted.
- For running sites: a form that already lost such a field stays as it is; nothing is restored.

## Over which days are the sending domain's bounce and complaint rates counted? (owner, 2026-12-06, agent channel poll 65, message 922)
- Fault (#13372): Site Settings › E-mail sending › Sending domain divided 30 days of bounces and complaints by sends of which the queue part covered 7 days; a site sending through the queue read up to four times its rate and could get a false `mail_reputation` alert.
- Asked: one 7-day window, a daily send counter (a new table) to keep 30 days, or the queue keeping sent rows 30 days.
- Owner: "Son 7 gün".
- Decided: sends, bounces and complaints are counted over the same 7 days; the card says "Last 7 days". No schema change, the queue's sweep stays a week.
- For running sites: the rate reacts faster and fewer sites reach the 100-send minimum under which no rate is shown.

## Does the Templates gallery show shop templates on a site whose shop is off? (owner, 2026-12-06, agent channel poll 66, message 923)
- Before: Store, Boutique and Bookshop were hidden there, as their `requires` was not met.
- Owner: "Evet, göstersin".
- Decided: a user who may run the set-up (role 0 to 2) sees and chooses them; Publish switches the shop on. Below that role they stay hidden. It goes with the answer to #13488 in `decisions-made-product-181.md`.

Related: docs/memory/workflow/decisions-made-product-181.md, docs/memory/workflow/decisions-made-product-154.md
