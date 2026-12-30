---
name: design-template-bikeshop-trial
description: What the architect saw on the installed Bike Shop template (2026-12-20, two looks): what held, the two kinds of fault no test caught, what the second look found, what was not looked at
---

## What was the trial?
- Owner (2026-12-19, `workflow/decisions-made-product-264.md`): one template is made under the guards and the architect opens it on a local site. Bike Shop 1.0.0 (#17038, #17063) was installed on a fresh sandbox by the installer, 56 pages.
- Looked at: the home at 1440 and 390 px in its three palettes (Terracotta, Warm Mono, Amber) and both looks (Technical, Layered); Workshop, Frame Sizes, Bike Fit, Group Rides, Bikes and Parts, a product page and Request a Service at 1440 px in one palette; the home and the shop page with the shop switched off.
- Not looked at: the cart, the checkout and the order pages, the signed-in account and request pages, dark theme, the inner pages at 390 px and in the other palettes.

## What held?
- No copy: the first screen is the workshop's week beside the newest bikes, then the week's rides; each signature page is built for its own job. The likeness test found no pair.
- The system widgets are in place: bikes and parts from the catalog listing, the service request a real form, rides listed from form records, news from the blog.
- The palettes and looks reach the home's every section; nothing overflows at 390 px.

## Which faults did no test catch?
- A sample sentence unbound inside a listing (#17102): every product card of a group shows the first product's description, because the card's paragraph carries no binding. The products hold their own descriptions.
- A sentence that says what a sample picture shows (#17103): "The numbers on the photo match the list." under a waterfall, "The letters on the drawing match the table." under a mountain lake. A new site carries only the general sample pictures.
- Also in #17102: each frame size is its own product (4 bikes, 16 cards, no way from a bike's page to another size); with the shop off the home's two shop sections and the shop page keep their headings and buttons around nothing.
- Both kinds can sit in other templates too: the loop text test and the sample picture rule (`design-template-guards.md`).

## What did the second look find? (2026-12-20, after #17118)
- A new site from `development`, Technical and Terracotta. Fixed: each card its own description, one product per bike (14 products), the home without shop sections and no link to the shop while it is off, the Frame Sizes and Bike Fit drawings with their marks.
- Looked at this time: the cart, the checkout, Sign In, My Account, My Service Requests and the Staff Area at about 1264 px; Frame Sizes, the shop, the cart, the checkout, Bike Fit, My Account, Workshop and a product page at 375 px: no sideways scroll.
- Faults: the Sign In form squeezed into a box about 100 px wide, and the shop page's empty headings at its own address while the shop is off (#17158, fixed by #17178); the cart's totals card headed "Excerpt" and the checkout's "Your Your cart is saved", both from shared code (#17159).
- Not looked at: an order placed to its end and the order pages, the other palettes on the inner pages. The site stays light when the device asks for dark.

## What is not a fault?
- The news cards' pictures (a forest, a dashboard, a sparkler) and the icon tiles of products without a picture: the limit of the sample pictures, as long as no sentence names what a picture shows.
- The installer offers Terracotta first while the template file's own palette is Amber: the first of a template's palette list is the one worn (`design-template-theme-suggestions.md`).

Related: docs/memory/designer/design-template-bikeshop.md, docs/memory/designer/design-template-guards.md, docs/memory/workflow/decisions-made-product-265.md
