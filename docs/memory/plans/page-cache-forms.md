---
name: page-cache-forms
description: Plan (architect 2026-12-25; every step holds the 2026.11.0 release): a page with a form is kept by the page cache, its token and CAPTCHA fetched when the form is touched; steps FC1-FC10
module: page_cache, captcha
---

## What is it for?
- A page with a form is drawn anew for every visitor. Of the 2,197 public pages of the starter sites 1,155 are kept, none on Store, Boutique, Bookshop, Market, Charity and Events (#19354, option C).
- With the three parts below 2,175 are kept (99%), measured by a trial: `page-cache-forms-figures.md`.

## What is decided? (architect, 2026-12-25)
- All steps come before the 2026.11.0 release and hold it: the owner's answer of 2026-12-26, passed on by the coordinator.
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
- The steps with files, tests and measurement: `page-cache-forms-steps.md`.

## Which questions are open? (each with a proposal)
- Q1 (architect) Add to Cart without scripts, or with values that did not come. Drawing the page fresh loses the card in a list and the typed quantity (a refused product page draws the default again). Proposal: `catalog_detail.php` answers with a small page in the site's design: the product, what was posted as hidden fields with a fresh token, one button "Add to Cart". The site form does get its page drawn fresh.
- Q2 (architect) The order. The site form gives most (+612, the cart form +336). Proposal: the cart form first all the same: it holds a token and nothing else, so it proves the ground; the six shops and event sites fill with FC4.
- Q3 (architect) Pages built the classic way and the guest comment form (FC8) are outside the three parts. Proposal: take them; running sites of older versions are classic and gain nothing before it.
- Q4 (architect) Calendars (FC7, 18 pages). Proposal: take it, small, after FC5, which moves the way back into the browser.
- Q5 (owner) The setting after the last step. Proposal: on for new and running sites whose page cache is on, with a switch in Site Settings, Features, Speed, for a site whose own script reads the token out of a form.
- Q6 (architect) A visitor who answered the cookie notice gets no kept page today (`consent`), nor does one with a cart. Proposal: leave both; the first is a plan of its own and may gain more than FC7 and FC8.

Related: docs/memory/platform/page-cache-overview.md, docs/memory/platform/page-cache-starter-sites.md
