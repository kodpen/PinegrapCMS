---
name: bug-hunt-site-from-brief
description: Bug hunt of code area site-from-brief (2026-11-29): what was read, the three faults fixed (Home and Contact chips in Turkish, focus on the first marked field, a page named __proto__)
---

## What was read?
- `includes/fn/site_brief.php`, the brief's parts of `assets/js/designer_describe.js` (`check()`, `collect()`, `restore()`, `mark()`, `plan()`, the own pages), `pg_designer_describe_pane()`, `pg_site_plan_input()` and `tests/site_brief_test.php`, with `designer/site-from-brief.md` and `describe-start.md`.

## Which faults were fixed?
- The chips Home and Contact read "Ev" (a house) and "Kişi" (a person) in a Turkish panel, and the chip's name is the page name the plan is asked with. They now use the keys "Home page" and "Contact us" ("Ana sayfa", "İletişim").
- With both the brand colour and the pages wrong, "Plan my site" focused the first page chip, below the colour field: the codes list the pages first. It now focuses the first marked field in the pane's order (`firstMarked()`).
- The browser's check kept a page named `__proto__` twice where the server's keeps it once (a plain object cannot hold that key). It now dedupes in an object without a prototype.

## What read clean?
- Escaping of the pane (`h()` on every value, `esc()` in the own chips), the twin's lengths (code points on both sides), the colour, the kind and tone fallbacks, the brief kept and restored from `pg_site_brief`, the server's check on the cleaned brief the browser sends.
