---
name: product-picture-copy-into-files
description: How does a shop copy the pictures its products still show from another site into Files? The products list's view "Picture on another site", its "Copy into Files", what a product shows meanwhile
module: product_picture_fetch
---

## How are pictures that still stand on another site brought into Files?
- Architect (2026-12-24): the products list gets the view "Picture on another site" and, in its selection bar, "Copy into Files". The chosen products' outside addresses go on the waiting list of `product-picture-fetched.md`; the general job fetches them.
- Why: since addresses are fetched when they come in, only products of an old import still link another site, whose pictures can be changed or taken away there.

Related: docs/memory/commerce/product-picture-fetched.md, docs/memory/commerce/product-picture-other-site.md
