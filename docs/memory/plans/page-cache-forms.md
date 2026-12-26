---
name: page-cache-forms
description: Plan (architect 2026-12-25; every step holds the 2026.11.0 release): a page with a form is kept by the page cache, its token and CAPTCHA fetched when the form is touched; steps FC1-FC11
module: page_cache, captcha
---

## What is it for?
- A page with a form is drawn anew for every visitor. Of the 2,197 public pages of the starter sites 1,155 are kept, none on Store, Boutique, Bookshop, Market, Charity and Events (#19354, option C).
- With the three parts below 2,175 are kept (99%), measured by a trial: `page-cache-forms-figures.md`.

## What is decided? (architect, 2026-12-25)
- All steps come before the 2026.11.0 release and hold it: owner, 2026-12-26, agent channel message 10033.
- No token and no CAPTCHA state in a kept copy. The site's own `no-store` address hands them out, answers only the page's own request and starts the session there. The server's checks do not change.
- A press before they arrive waits, then sends. Values that cannot be fetched draw the page fresh with what was typed.
- One setting keeps today's gate while the steps land: the `config_text` row `page_cache_forms`; empty is today's gate. No new column.
- Each step is one PR of at most 1,000 product lines, measured on the same 2,197 addresses.
- Not taken: a link in the templates' footer in place of the form.

## How does it work, in one paragraph?
- A page is drawn as today, values included. A renderer this plan names marks its form (`data-pg-values`). Only when everything else lets the page through does the gate take the values out of the marked forms and add the script. It then counts the token again: one left anywhere keeps the page out, as today. A page drawn for a visitor with a session of their own is sent as it was drawn.

## Which file says what?
- The first part whole, the ground and Add to Cart: `page-cache-forms-cart.md`.
- The address, the moment it is asked, a visitor without scripts, Back, a second tab, accessibility: `page-cache-forms-rules.md`.
- What else in a page is one visitor's, and what makes a copy old: `page-cache-forms-visitor.md`.
- Every place that prints a token on a public page, with its step: `page-cache-forms-tokens.md`.
- The visitor who answered the cookie notice: `page-cache-forms-consent.md`.
- The steps with files, tests and measurement: `page-cache-forms-steps.md`.

## What was answered? (architect, 2026-12-26)
- Q1: Add to Cart without scripts, or with values that did not come, gets a small page: `page-cache-forms-cart.md`. The site form gets its page drawn fresh.
- Q2: the cart form first, though the site form gives more pages. It holds a token and nothing else.
- Q3, Q4: classic pages and the guest comment form (FC8) and the calendars (FC7) are taken. Most running sites are classic: FC8 is the step they gain by.
- Q6: a visitor who answered the cookie notice gets the kept copy: FC11, `page-cache-forms-consent.md`. A visitor with a cart stays as today.
- Q5: Owner (2026-12-26): "Sayfa önbelleği açık olan her sitede açık". After the last step the setting is on on every site whose page cache is on, old and new, with its switch in Site Settings, Features, Speed. A site whose own script reads the token out of a form turns it off there, and the card says so in one plain sentence.

Related: docs/memory/platform/page-cache-overview.md, docs/memory/platform/page-cache-starter-sites.md
