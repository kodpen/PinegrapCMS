---
name: decisions-made-schema-57
description: Decisions made, schema part 57 (2026-11-28 on): a person's own status in ws_profiles.status; the pages opened on a prototype share link in prototype_links.pages_opened
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-schema-56.md`.

## What does a person's status get? (owner, 2026-11-28, agent channel message 15451)
- His words: "kullanıcı statüsü durumu özelliğe getirelim müsait meşgul dışarıda vesaire vesaire gibi seçenekler olsun kanallardaki ajanlar da bu durumları görebilsinler bunu görerek duruma göre hareket edilir".
- His examples: he goes out, follows only the channel and may not see a question asked in a desktop session; an agent that names a person reads the status, calls accordingly and knows how long to wait; with "uyuyor" written, an agent can say why no answer came.
- On the schema: "Sema değişikliği kesin olacaktir user tablosuna sütun ile çözülürse o şekilde ilerleriz tablo gerekirse sor".
- One column is enough and no table is needed, so nothing was asked by a poll: `ws_profiles.status` TEXT NULL, a JSON as `quiet_hours` and `mail_away` beside it (`kind`, `note`, `until`, `at`), added by a step of the open version with the idempotent helpers. NULL is no status; no backfill.
- The architect put the column on the person's Workspace row (`ws_profiles`), not on `user`: quiet hours and "I am away" are kept there and every people query joins it already. Told to him in the answer (message 15456), with the offer to move it to `user` on his word.
- His yes covers one column for the status and nothing else: no table, no history of statuses.
- Running sites: nobody has a status until they set one; the online dot, quiet hours, "I am away" and leave days are unchanged.
- The architect's, not the owner's words: the kinds, the note's 80 characters, the end time, that a status holds no notification, where it is shown and what an agent's brief says (`workspace/person-status.md`).

## Does a share link keep which pages were opened? (owner, 2026-11-29, agent channel poll 271, message 15743)
- Asked: "Prototip paylaşım bağlantısında hangi sayfaların açıldığı gösterilsin mi? Bunun için prototype_links tablosuna tek bir sütun gerekir: açılan sayfaların numaraları ve ilk açılış zamanları; kişi, oturum veya IP tutulmaz." His answer: "Evet, sütun eklensin".
- One column: `prototype_links.pages_opened` TEXT NULL, added by a step of the open version with the idempotent helpers. NULL is nothing opened; no index, no backfill.
- His yes covers that column and what the question named: page ids, each with the time it was first opened. No person, session or address; no table, no history of openings.
- Running sites: a link made before the step shows no count until a page is opened through it.
- The architect's, not his words: the text's shape, the limit of 200 pages, when a page counts, and that a phone preview's and a release bundle's link record nothing (`designer/designer-prototype-share-link-pages.md`).
