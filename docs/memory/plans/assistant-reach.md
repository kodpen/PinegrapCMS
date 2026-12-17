---
name: assistant-reach
description: Plan (owner 2026-12-16): what an assistant may change from a talk beyond a record's fields: a page's content and design, site settings, more of a product, a page and an order; steps AR1-AR7
priority: 6
---

## What is it for?
- Owner (2026-12-16): "öneriler sadece basit ayarlarmı? gelişmiş düzenlemeleri de yapabilecek api tarafı eklemelerini yapalım sayfa ürün tasarım, canvas site ayarları".
- Rules of every step: `workspace/assistant-talk-rules.md`. Nothing is written without a person; a person applies with their own rights, through the screen's own save.

## What can a proposal change today, and what not?
- In the panel's and the Workspace's talk: the fields of the kinds in `ws_change_types()` (`workspace/workspace-change-proposals.md`). A product has some forty (texts, price, tax, shipping, stock, groups), a page only its details (title, description, search, sitemap, noindex, comments), a file its description, folder, content and canvas (never its name, which is its address).
- A page's content and a design: only asked in the Studio's Assistant tab, or by an application over the API (`designer/designer-assistant-overview.md`). In another place its proposal is a card with "Open in the Studio" alone.
- The Artifact Canvas: its Assistant tab changes the open canvas (`ui/image-editor-assistant.md`). Pictures on a proposed record: `workspace/assistant-picture-card.md`.
- Site settings: nothing. `api/api-settings-no-endpoint.md` keeps them off the external API; a proposal a person applies is not a write route, so that rule stays.

## Where is each step written?
- AR1: `assistant-reach-design.md`. AR3: `assistant-reach-settings.md`. AR5 to AR7: `assistant-reach-records.md`.

## Steps (claim as `[plan:assistant-reach] AR<n> — <topic>`)
The plan's holder marks lines `free`; a line without the word waits.

- AR1 (M) `free` A page's content and design asked from any talk: the assistant starts the Studio's request for the page; its card in the talk gains "Apply" and "Take back".

- AR2 (S) `free` The census, no product code: for a product, a page, an order, a contact and a file, what its edit screen changes that no field of its kind in `ws_change_types()` does (a product's pictures, options and prices by variant; a page's address, folder, layout and access), each with the function the screen saves it through. Written as `workspace/assistant-reach-census.md`; the architect writes the steps from it.

- AR3 (M) `free` Site settings as a proposal kind: a named list of fields, a person with the right applies. First act: the list of fields goes to the architect before anything is built.

- AR5 (M) `free` after AR2: a product's pictures, options, compare-at and market prices, address.

- AR6 (M) `free` after AR2: a page's address, folder, search engine fields and style.

- AR7 (S) `free` after AR2: an order marked as shipped, as an action of its kind.

- AR4 (S) Close-out, by the architect, after AR7: the lasting rules to `workspace/` and `designer/`, the `[NEW]` line, this plan's files deleted.

Related: docs/memory/workspace/assistant-talk-overview.md, docs/memory/ui/assistant-panel-cards-all.md
