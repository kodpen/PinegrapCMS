---
name: decisions-made-product-246
description: Decisions made, product part 246 (2026-12-17): a Data table is shown on a site page by a system widget and written from a site page under four site permissions; the safe level is kept
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-245.md`.

## How is a Data table shown on a site? (owner, 2026-12-17, agent channel messages 3095, 3096 and 3101)
- Before: a Data table was read only by the team, in the Workspace, the API and the Design Canvas's data layer; no site page showed one.
- Owner: "frontend de dinamik bir veri paylaşılabilecek bir düzenek (düzenlenmeyen ama çıktı verebilen (çıktıya dahil olacak sütunlar tasarım stüdyosunda seçilir, seçilenler stünlar hariç veri olarak girmez) bu sayede frontende chart ve tablo çizen bir sistem widgeti".
- So: one system widget draws a chart or a table from a Data table; its columns are chosen in the designer and no other column reaches the page.
- Not asked for and not built: a short code, counter or card formats, a page per record, joins of tables, a JSON column. An earlier draft listed them; the owner: "planlayan ajan uydurmuş istediklerim bunlar değildi".
- Inside a blog post's text it waits: "ileride kendimizinkini yazacağız o zaman kadar form içinde kullanmayı ileri dönük yapılacak plan olarak bırakabiliriz. veri ihtiyacı çok önemli olursa blog makalesi sayfa olarak çıktı verdirilir tasarım stüdyosundan tasarlanır".

## May a site page write a Data table? (owner, 2026-12-17, agent channel messages 3105 and 3110)
- Owner: "veriyi frontend de güncelleyecek, ekleyecek ve silecek bir uç", on two conditions: "1 veri paylaşıma açık olmuş olmalı, 2 veriyi güncelleme isteği bizim sistemimiz tarafından geldiği doğrulanmış olmalı".
- Four permissions, each chosen by itself: "aslında 4 seçenek ayrı ayrı seçilebilir. görüntüleme: şu kişiler[isim isim] veya girişyapmışherkes[] veya herkes[]", the same for update, delete and add; "ayrıca bedelleri açıklayıcı şekilde yazar".
- Writing by signed-in members is the reasonable start: "sadece registered yapmış kullanıcılar güncelleyebilir/silebilir/ekleyebilir şimdilik makul (esnetmek tercihim.)".
- A table is closed to the site until whoever manages it opens a permission.
- Worked out with the owner in the channel and built so: a signed-in member updates and deletes only the rows they added, found by the row's `created_by`; named people every row; a visitor who is not signed in may only view and add, as their row has no owner.
- The request is proven by a signed token bound to the table and the visitor's session, with a same-origin check. It proves where a request came from, never that a value is true; values are checked on the server.

## Is a game's score table the aim? (owner, 2026-12-17, agent channel message 3117)
- No: "skor işi aslında örnek kullanım olarak ele al veri planındaki asıl genişleme farklı sektör ve ihtiyaçlara çare olabilecek bir geliştirme planı. oyun skoru tutacağım diye güvenli seviyeden ayrılmaya da niyetim yok."
- So no rule is loosened for one use; proving a score by replaying a game is the game's own work and is not built.

## Where is it built?
- `plans/data-on-site.md`. Out of the Workspace: `decisions-made-workspace-76.md`. The schema: `decisions-made-schema-75.md`.
- Owner (2026-12-17, agent channel message 3158), asked whether the plan's remaining steps are given to workers: "Evet, hepsi açılsın". Until then only DT1 and DT10 had been given out.

Related: docs/memory/workflow/decisions-made.md, docs/memory/plans/data-on-site.md
