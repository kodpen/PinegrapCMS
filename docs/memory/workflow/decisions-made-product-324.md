---
name: decisions-made-product-324
description: Decisions made, product part 324 (2026-12-23), Offer level of Order Reports, a sheet's hidden rows, a removed status choice, a checkout's no, pg_ret, No zone, new site in search engines
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-323.md`.

## How do Order Reports group by offer? (architect, 2026-12-23, #18977, #19038)
- A level "Offer", counted from the three marks `pg_offer_usage_counts()` reads: `orders.discount_offer_id`, `order_items.offer_id`, `ship_tos.offer_id`. An order stands under every offer that changed it, the rest under "No offer".
- A line under the report says that an order with two offers is counted under both, and that product discounts and gifts are inside the prices, not in the Discount column.
- "Special Offer Code" stays and says that it counts typed codes.

## What does a sheet's preview do with hidden rows and columns? (architect, 2026-12-23, #18930)
- They are left out. A line under the sheet says how many there are and carries "Show", which draws them: hiding is how the file is laid out, not an access rule.
- Sort, filter, find and "Download as CSV" go over the rows shown. A cell edit keeps the sheet's own row numbers and a save leaves the rows hidden. "Save as data" and a table import read the whole file.

## What becomes of the rows of a status choice that is removed? (architect, 2026-12-23, #18896)
- The column's form asks which choice they take, "Leave empty" included, and says how many rows move. Written as a type change is: one transaction, binned rows too, each changed row's revision moved on, no row event.
- "Leave empty" empties the cells. A condition that names the removed choice follows its rows where a type change converts one (`decisions-made-product-322.md`).
- API and MCP: removing a held choice with no target is refused with the count; an explicit empty target is "Leave empty".

## Whom does a "no" at the checkout's e-mail box reach? (architect, 2026-12-23, #19003)
- Every contact of that address, as E-mail Preferences writes it (`core/new-contact-keeps-opt-out.md`); a "yes" stays with the buyer's own contact.
- Only an answered box counts: billing information and express order say the box was shown only when the rendered layout holds a control named `opt_in` (`decisions-made-product-239.md`).

## When is the returning-visitor cookie sent? (architect, 2026-12-23, #19024)
- `pg_ret` only while something published holds the returning condition, and only after the visitor allowed analytics cookies; else the visitor reads as new (`platform/cookie-consent-new-cookies.md`).

## What tells a shop that a product ships nowhere? (architect, 2026-12-23)
- A "No zone" mark on the product list for a shippable product with no allowed zone; no stored product is repaired.
- A product made through the API or an assistant gets every zone when the call names none; an empty list keeps none.

## Who reads a record's name and values on a change card? (architect, 2026-12-23)
- A reader who may read that record. Every kind asks its gate; a kind with no gate reads as closed.

## Which fields does a visitor's save on a form item view page write? (architect, 2026-12-23)
- Those the page offers, where the page is drawn from its layout text; a page whose layout is its own PHP file saves as before.

## When is a new site opened to search engines? (owner, 2026-12-23, poll 409, #19437)
- At "Go live" ("Yayına al deyince açılsın"): every new installation starts closed in robots.txt, whoever may visit it; running sites, upgrades and restored backups keep theirs (`platform/new-site-closed-to-search.md`).

Related: docs/memory/workflow/decisions-made-product-323.md, docs/memory/workflow/decisions-made-product-322.md
