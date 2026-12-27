---
name: page-cache-forms
description: Pages with a form in the page cache, start here: why, what was decided, how a kept page gets its token and CAPTCHA, which file holds what, FC1 to FC11 with PRs, what was not taken
---

## What is it, and why?
- A page with a form was drawn anew for every visitor: of the 2,197 public pages of the starter sites 1,155 were kept, none on Store, Boutique, Bookshop, Market, Charity and Events (#19354). Now 2,195 are (`page-cache-starter-figures.md`).
- A page is drawn as before, values included. A renderer on the list marks its form (`data-pg-values`). When everything else lets the page through, the gate takes the values out of the marked forms and adds the script; a token left anywhere keeps the page out. A page drawn for a visitor with a session of their own is sent as it was drawn.

## What was decided?
- Owner (2026-12-26): "Üç adım da yayından önce": every step came before the 2026.11.0 release.
- Owner (2026-12-26): "Sayfa önbelleği açık olan her sitede açık": on on every site whose page cache is on, old and new. Its switch "Keep Pages with a Form" (Site Settings, Features, Speed) is for a site whose own script reads the token out of a form.
- Architect (2026-12-25): no token and no CAPTCHA state in a kept copy. The site's own `no-store` address hands them out, answers only the page's own request and starts the session there. The server's checks do not change.
- A press before the values arrive waits, then sends. Values that cannot be fetched draw the page fresh with what was typed.
- Add to Cart without scripts, or with values that did not come, gets a small page; the site form gets its page drawn fresh.
- A visitor who answered the cookie notice gets the kept copy; a visitor with a cart stays as before.

## Which file holds what?
- `page-cache-form-values.md`: the setting `page_cache_forms`, the mark, the script, the way without scripts (FC1, #21718; on everywhere FC9, #22073). `page-cache-form-values-address.md`: the address that hands the values out.
- `page-cache-cart-forms.md`: Add to Cart, back-in-stock and currency forms (FC2, #21797). `page-cache-site-forms.md`: the site form (FC3, #21804). `page-cache-form-question.md`: the CAPTCHA question (FC4, #21973).
- `page-cache-event-address.md` and `page-cache-calendar-page.md`: a public event and a calendar (FC5, FC7, #21910).
- `page-cache-customer-posts.md`: a customer's purchase no longer empties the cache (FC6, #21717).
- `page-cache-classic-pages.md`: classic pages and the comment form (FC8, #22040). `page-cache-consent-answer.md`: the cookie notice's answer (FC11, #21798). `page-cache-back.md`: Back to a kept page.
- `page-cache-forms-marked.md`: every marked form and what stays out. `page-cache-forms-visitor.md`: what on a page is one visitor's.

## What was not taken?
- A link in the templates' footer in place of the form.
- A form with a fee, the staff view of a form and a form for members: not marked, always drawn.

Related: docs/memory/platform/page-cache-overview.md, docs/memory/platform/page-cache-starter-sites.md
