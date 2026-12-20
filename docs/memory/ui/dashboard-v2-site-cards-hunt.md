---
name: dashboard-v2-site-cards-hunt
description: Bug hunt of the new dashboard's visitor and site cards (Visitor summaries, Visitor map, Not found (404), Site search, SEO health): what was fixed, what read clean, what was left
---

## Which area was it?
- `includes/dashboard/v2/cards/visitors.php`, `visitmap.php`, `notfound.php`, `sitesearch.php`, `seo.php`, their renderers in `assets/js/pg_dash_cards_visitors.js` and the SEO renderer in `pg_dash_cards_content.js`.
