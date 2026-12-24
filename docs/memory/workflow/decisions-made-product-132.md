---
name: decisions-made-product-132
description: Decisions made, product part 132 (2026-12-01): staff who may edit a form record see it on its designed page while it is not live, marked "not live"; visitors as before
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-130.md`.

## May staff see a record that is not live on its designed page? (owner, 2026-12-01, agent channel poll 10, message 224)
- Before: a record the record view's filters keep out (a draft, a future date) was shown on its page to nobody, staff included; `designer/record-view-filters.md` said "No editor bypass on a public page" (#1194, written to stop drafts leaking into the page, head, feed and sitemap).
- How it came up: the API's `preview_url` (plan `mcp-form-posting`, FP4) had no page to point at for a draft; the architect gave it the panel's record screen (issue #12724) and asked the owner this question apart.
- The question: "Oturum açmış yetkili personel bu kaydı sayfasında "yayında değil" işaretiyle görebilsin mi?" with the note that nothing changes for a visitor, a search engine, the feed or the sitemap, and that no preview link opens without a sign-in.
- Owner: "Evet, personel görsün".
- Decided: a signed-in person who may edit the record sees it on its designed record page with a mark that it is not live. Why: a draft post, one an assistant prepared too, is checked as it will look before it is published.
- The architect's part: the answer is noindex and never cached; the head stays as for a hidden record; everyone else gets the not-found path as today; a page closed for another reason stays closed; the API's `preview_url` is not changed.
- Running sites: nothing changes for a visitor; a site's staff gain a view they did not have.
- Architect's reading (2026-12-23): on a public record view a record that is not complete stands as filtered out, with no filter set too: not found and noindex for a visitor, and the head, the address, the feed, the sitemap and the site search follow. The staff view above is unchanged.
- Plan: `record-page-staff-preview`, step RP1.

Related: docs/memory/workflow/decisions-made-product-130.md
