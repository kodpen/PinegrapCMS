---
name: decisions-made-product-384
description: Decisions made, product part 384 (2026-12-25, owner, polls 541 and 542): a flow job's abilities, who changes the security rows of Accounts and sign-in, a product's low-stock line
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-383.md`.

## What may the assistant of a flow's job do? (owner, 2026-12-25, to the architect)
- Owner (2026-12-25): "akışta çalışan asistan da artifact canvas ve diğer tüm özelliklere erişebilmeli. sayfa tasarımları vs. dahil ayrıca 3d ve görsel seçme dahil". Why: a daily job that writes a blog post or adds and edits a product needs a picture, a design or a page change.
- Before: a job had six tools (answer, fail, search and read a record, propose a change, ask a question).
- Rule: a job is one more kind of assistant window and gets a window's abilities, each behind the box's permissions; nobody sits at a job, so what it makes is counted and kept in a folder the box names. Built, no schema: `workspace/workspace-flows-assist-abilities.md`.
- Architect, told to the owner: a box saved before gets what its preset now means.

## Who changes the rows of Site Settings › Accounts and sign-in? (owner, 2026-12-25, agent channel poll 541, message 8639)
- Asked with four choices after the settings census read the pane's save: one gate at the door, manager and above, and no rule by row.
- Owner: "Güvenlik satırları yalnız administrator". Not chosen: only the heaviest four, the whole pane, as before.
- An administrator alone changes: Passwords and sessions, Sign-in attempts, Two-step verification, Devices, Sign in with Google, Microsoft and Apple, Audit trail, Deleting many at once, Encryption key.
- A manager and above change, as before: Forms and spam, Registration and membership.
- Judged on the server at the save, row by row, for every door that writes these values (the pane, the API and MCP settings routes, an assistant's change). The other roles see the rows as they stand, with a line saying who changes them.
- Why the two rows stay: CAPTCHA keys, blocked addresses and membership are daily work of a manager on running sites.

## Which low-stock line does a product with a minimum of its own follow? (owner, 2026-12-25, agent channel poll 542, message 8647)
- Before: the store read one threshold (`ECOMMERCE_LOW_STOCK_THRESHOLD`, typed into `data/config.php`, no screen), the ERP a minimum a product; neither read the other, so a product was low on one screen and not on the next.
- Owner: "Panelde ürünün minimumu, vitrinde mağaza eşiği". Not chosen: the minimum everywhere; two concepts as before.
- In the panel and in the event a product with a minimum is low by the ERP's rule (`erp/erp-api-stock-levels.md`), one without by the shop's threshold: the Products list's "Running low", the dashboard's count and the `stock.low` event. The minimum counts while the ERP is on.
- What a shopper reads ("only N left") follows the shop's threshold alone: a minimum is a reorder point, never a scarcity line.
- Architect: the threshold gets a box in Ecommerce › Store, kept in `config_text`; `data/config.php` wins where it is set.

Related: docs/memory/workspace/workspace-flows-assist-abilities.md, docs/memory/ui/settings-accounts.md, docs/memory/ui/product-list-stock-views.md
