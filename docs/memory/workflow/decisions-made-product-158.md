---
name: decisions-made-product-158
description: Decisions made, product part 158 (2026-12-04), record pages: a content form waits for no reply, a visit lands on the record it opened, every public record gets its own SEO audit
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. An earlier part: `decisions-made-product-157.md`.

## What was asked?
- Owner (2026-12-04, agent channel message 325, then to the architect): the blog is measured wrongly. A post shows as a form to be answered, and every reader of a post is counted on the one page that shows the posts.
- His direction: each record page is measured as a page of its own, "hangi blog gönderisi ziyaret aldıysa o üst sıraya çıksın", and "her bir blog sayfası gibi form içeriği kapsayan sayfanın da SEO için denetlenebilmesini istiyorum".
- What was found: `visitors/record-pages-measured-today.md`. Plan: `plans/record-pages-measured.md`.

## Does a post wait for a reply? (owner, 2026-12-04, agent channel poll 19, message 338)
- Before: every complete `forms` row no other member commented on counted as not answered, a blog post and a collection record too.
- His answer: "A: İçerik yanıt beklemesin". Not chosen: "B: Yalnız blog beklemesin", "C: Bugünkü gibi kalsın".
- Decided: a form whose records are published content (the blog form, every collection) is in no count of submissions waiting for a reply; the dashboard's Form submissions card marks it as content. Other forms count as before. No schema.
- Built by step RP1.

## Where does a visit to a post land? (owner, 2026-12-04, agent channel poll 20, message 339)
- Before: the landing page of a visit that opened a record was the page drawing the records, so one row held every post's visits; posts were listed apart as "Form entries".
- His answer: "A: Evet, yazıya yazılsın". Not chosen: "B: Gördüğüm bu değil".
- Decided: the landing page is the record the visitor opened. The page lists show a record by its title, ranked among the pages; the page that draws the records leaves those lists. Earlier visits stay as written. No schema.
- Built by steps RP2 and RP3.

## Is a record audited for SEO? (owner, 2026-12-04, agent channel poll 21, message 341)
- Before: the SEO audit knew pages, products and product groups; a post's title, description, pictures and links were in no report, and only the bare record page had a score.
- His answer: "A: Evet, şimdi". Not chosen: "B: Evet, lansmandan sonra", "C: Hayır".
- Decided: every record with a public record page is audited at its own address, with its own score and issue list; its edit screen gets the SEO panel and its list the score column. In the open version.
- Schema approved with this answer: the audit tables take the kind "record", and a record gets a place for its scores. The architect's shape: a side table, since `forms` holds every submission (step RP4).
- Built by steps RP4 to RP6.

Related: docs/memory/plans/record-pages-measured.md, docs/memory/visitors/record-pages-measured-today.md, docs/memory/workflow/decisions-made-product-157.md
