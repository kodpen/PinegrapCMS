---
name: site-plan-kit
description: The site kit a "Describe it" plan adds by rule (SC2): its parts, the "Pages the site needs to work" rows, who may open each, addresses unique with the site
module: site_plan
---

## Which parts does a plan add?
- `pg_site_plan_kit_parts($brief, $pages, $shop_on)`, by rule, never by the model: account, search and error always; shop when ECOMMERCE is on and the brief sells (kind `shop`, or a page of products); blog (with staff, which it needs) when a page is a blog or news; inbox when a page is a contact page.
- A page's kind is `pg_site_plan_kit_role($name, $address)`: a word of the name or address folded as an address (contact, iletisim, ulasin; blog, news, haber(ler), duyuru(lar); shop, store, products, urunler, magaza, catalog, katalog), or the whole name of the brief's chip (Contact us, Blog, Products) in the panel's language.
- Plan site-complete SC2 (`plans/site-complete-kits.md`); SC3 makes the pages.

## What does the plan's answer carry?
- `plan.kit` = `pg_site_plan_kit()`: `parts`, `rows` (key, part, name, address, who, elsewhere) and `stands` (kit key => plan page address); null when hello-pinegrap is missing. Kit pages are not drawn, so they take no draft and do not count in the 12 pages.
- `name` is the kit page's title (`pg_site_plan_kit_names()`; a test compares each with its page); `who` comes from the template folder (`pg_site_plan_kit_access()`): public `everyone`, registration `members`, anything else `staff` (e-mail pages too).

## How are the addresses kept unique?
- `pg_site_plan_kit_rows()`: the template's page name (`login`, `contact-us`), with -2, -3 (`pg_site_plan_unique()`) against the plan's addresses and the site's (`pg_site_plan_site_taken()`, #17154). `elsewhere` is true when the site already used the template's address: the row says "The site has such a page in another design; this design makes its own."
- The screen's twin `checkKit()` (`assets/js/designer_describe.js`) gives the addresses after the plan rows' own; a renamed kit row takes its address from the name, checked within the plan only, as a plan row is.

## What is a plan page that stands for a kit page?
- The first plan page whose kind is contact, blog or shop, when that kit page is in the kit: it is that page (`stands`), marked `kit` on the screen's row with a line ("The contact form goes on this page."). The kit's own row waits behind it and comes back when that plan row is removed.

## What does the screen show?
- Under the plan's rows, "Pages the site needs to work" with its lead, then a `pg-group-label` and a card a part: each row a name field, `/address`, a `pg-pill` (Everyone may open it gray, Members only blue, Staff only amber). No move, no Remove; an empty name is marked as a plan row's.
- "Make my site" keeps `kit` in `pg_site_plan`: `parts`, `pages` (key, name, address of the rows shown), `stands` (kit key => index in the plan's pages), from `kitPlan()`.

## Tests?
- `tests/site_plan_kit_test.php`: roles, parts by rule, who, stands, unique addresses with a stand-in site check, the request's wiring, and the Node twin.

Related: docs/memory/designer/site-kit.md, docs/memory/designer/site-plan-screen.md, docs/memory/designer/site-plan-site-names.md
