---
name: design-template-homeservices-shop
description: Home Services shop: the Home Care Plan renewed yearly, what a plan card shows, why the shop is switched on and why there is no parcel link.
---

## Which care plan renews by itself?
- `HOMESVC-PLAN-HOME-YEARLY`, "Home Care Plan, Renewed Yearly": the `renews` word of its `$care_plans` entry becomes `recurring` in the catalog, charged each year until the customer cancels it under My Account. The plans page says so in a box under How It Works.
- Only the payment renews: the customer still books each visit. The other plans and the gift card are bought once.
- A site that already has the Care Plans group gets no new product: `_pg_tpl_catalog()` fills a new group only.

## What does a plan card show?
- The product's own name, description, price and reference price ([[design-template-shop-reference-track]]), with Add to cart.

## Why is `commerce` in `features`?
- Publish switches the shop on, so the plans are on sale from the first day (2.2.0). The shared parts still link no shop page.
- No link to the guest parcel lookup: nothing the template sells is shipped.
