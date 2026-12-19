---
name: decisions-made-product-260
description: Decisions made, product part 260 (2026-12-19): a page address in another letter case or with an unknown part after it keeps answering as today; only the page cache keeps one copy
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries.

## What does a page address in another case or with an extra part do? (owner, 2026-12-19, agent channel poll 320, channel message 4319)
- Today `/About` and `/about/x` answer 200 with the page `/about`. With the page cache on, each such address was stored as its own copy, and a search engine sees one page at several addresses (#16675).
- Offered: the case variant redirects with 301 and the unknown part answers 404; only the case variant redirects; as it is, the cache keeping one copy. Owner: "Bugünkü gibi kalsın".
- So: no redirect and no 404; `get_page.php` and `router.php` answer as before, and links written that way on running sites keep working. The page cache keeps a single copy for these addresses. No schema.
- The architect's, not his (channel message 4342, the answer under the poll): the cache key is the page's own address; a page that really uses the part (an item opened by its name) keeps one copy per item, told by the page's own item lookup and no second rule (`platform/not-found-log-slash-variants.md`).

Related: docs/memory/platform/not-found-log-slash-variants.md
