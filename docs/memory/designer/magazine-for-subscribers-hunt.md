---
name: magazine-for-subscribers-hunt
description: Bug hunt of a magazine that sells its articles to subscribers (2026-12-24, #19396): what a visitor, a reader and an editor meet around a paid article; what was fixed, what read clean, what was left
module: order_access_account
---

## What was the area?
- The Magazine template with half of its articles on a second story page in a private folder, one issue as a page of its own, a members' page; access sold for 30 days, 365 days and one issue without an end. Walked as a visitor, as readers with, without and with ended access, and as staff.

## What did it fix?
- A reader whose access ended was sent to "order #…, where you can buy it again", but the order page of every shipped design has no way to buy again. The link now leads to the product: `commerce/order-access-after-sale.md`.
- A reader who holds a folder without an end was not told at the checkout that a product for a folder inside it adds nothing: `commerce/order-access-account.md`.

## How are free and paid articles of one form kept apart?
- Two story pages, one in the private folder, each with a filter on a field of the form, and a list for each: a list has one detail page. An article that changes sides keeps its comments and views ([[comment-record-threads]]); its old address leads to the other page ([[record-view-moved-record]]). An article that is a page of its own keeps them when its folder changes.

## What read clean?
- The feed (title, link, date, category), sitemap, search results, list pages, PDF and feed addresses of a paid article for a visitor and for a reader without access.
- Search for a reader with access finds the paid articles, for one whose access ended it does not.
- A guest who buys reads on in the same browser; sign-in leads back to the article; a letter under a paid article waits for the editor.

## What was left?
- #19419 a designed order page and receipt say nothing of the opened account or of access that waits; #19420 "Summarize with AI" under a private article; #19421 the tab title of a refusal.
- With a decision: #19422 quantity 8 for eight people; #19423 how a visitor learns that an article is for subscribers and where to subscribe; #19425 sign-up ends on My Account.
- Not tried: card payment and renewals, a site in two languages, ActivityPub.
- Walked since: The page cache on, campaigns sent into a mail sink: `core/site-walks-left-untried-hunt.md`.

Related: docs/memory/commerce/product-access-grants-hunt.md, docs/memory/commerce/membership-one-year-hunt.md, docs/memory/designer/design-template-magazine-refresh.md
