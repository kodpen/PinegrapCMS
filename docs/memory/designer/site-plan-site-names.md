---
name: site-plan-site-names
description: The plan of pages of "Describe it" never gives an address the site already uses: pg_site_plan_site_taken() and its -2, -3 endings (#17154)
module: site_plan
---

## Which addresses can a plan's page get?
- Never one the site already uses. `pg_site_plan_request()` hands `pg_site_plan_pages()` the check `pg_site_plan_site_taken()`: `check_name_availability()`, the same check a page's Save makes (pages of every design, the live one, other designs and sites made earlier; files; short links; root folders; the router's and the site languages' addresses).
- A taken address gets `-2`, `-3`, … by `pg_site_plan_unique()`, as a repeat within the plan does; each next ending is checked with the site too ("iletisim" and "iletisim-2" taken: "iletisim-3").
- The plan screen shows each page's address, so the person sees the ending before "Make my site".

## Why?
- Before (#17154) `$taken` started empty: only the plan's own repeats were seen. On dev (2026-12-20) Save refused "iletisim" and "hakkimizda" that the live design had, and a second site's home page clashed with the first site's.

## What is not covered?
- An address changed by hand on the plan screen is checked within the plan only (`sdStartParts.describe.unique()`); Save still refuses a clash then.
- A name taken between the plan and Save (another person's page) is refused by Save as before.

## Tests?
- `tests/site_plan_test.php`: `test_site_plan_pages_site_names_taken` (a stand-in check; no site name is given), the request's wiring.

Related: docs/memory/designer/site-plan-request.md, docs/memory/designer/site-run-new-design-tab.md
