---
name: page-cache-starter-sites
description: Page cache on the shipped starter sites (#19354): which of a template's public pages are kept, which are drawn each time and for which reason, how it was proven
module: page_cache
---

## Is a page of a starter site kept when the page cache is on?
- A page that prints a form's token or its CAPTCHA question is drawn for each visitor (`page-cache-gate.md`). A shared footer that carries a newsletter form puts both on every page of the site.

Related: docs/memory/platform/page-cache-gate.md, docs/memory/platform/page-cache-decisions.md, docs/memory/platform/page-cache-record-address.md
