---
name: design-template-news-subscription
description: News Portal 1.3.0 (TR11): the paid subscription (recurring plans, Subscribe page, shop pages), the Listen block in the article, Notify Me on the newsletter page, its features
---

## What did 1.3.0 add?
- A Subscriptions group with two recurring plans, `PGN-1001` Monthly ($8 / ₺280) and `PGN-1002` Yearly ($80 / ₺2,800, featured), made with the catalog's `'recurring'` key, the helper Magazine's TR12 landed ([[design-templates-catalog-and-look]]). Built in `includes/design_templates/pinegrap-news/subscription.php`, included by the main file before the search marks.
- The Subscribe page (`subscribe`, slug "subscribe"): what the money pays for (three points that fade in on view), the plans (a `catalog_listing` of the group, cards that slide up on view, Subscribe adds to the cart), then the free newsletter and the notifications. Product, cart, checkout and order pages and the `email_order` receipt use the starter trees.
- The Listen block (`listen-buttons`, [[designer-blocks-listen]]) inside the article of `blog_post`, under the byline; its `pg-listen` rule ships in User Styles.
- The Notify Me block (`newsletter-notify`, [[visitor-push-block]]) at the end of the newsletter page, `id="notify"`.
- `features`: `forms`, `commerce`, `site_push`, and `ads` since 1.5.0 ([[design-template-features]]).

## Why does the subscription lock nothing?
- A news site's articles feed search, the lists, RSS and the breaking strip: a paywall would need a members' folder for records, which the Articles form does not have. The plans grant no folder and no membership; the page and the receipt say every article stays free and the money pays for the reporting.

## Where is it linked?
- With the shop (`$shop`, read when the template is opened): the masthead's Subscribe button (without the shop it keeps leading to the newsletter), the More menu, the menu drawer and the footer's "Your account" list. Without it no part links `{{page:subscribe}}`.
- Notifications: the footer's "Notifications" and the front page's Follow Us list link `{{page:newsletter}}#notify`.

## Why are the blocks' buttons filled, not outlined?
- The template's rule (`test_news_css`): an outlined button with words is too faint in the dark scheme of the plain palette. The Listen buttons are `btn-primary` / `btn-secondary`; the marks and structure are the block's.

## Where does a reader see the subscription and an old price?
- Since 1.5.0: My Subscriptions in My Account, and the reference price line on the plan card: [[design-template-news-features]].

## What happens to sites made from an older version?
- Nothing: an installed design is never changed. Opening the template again makes the Subscriptions group when the shop is on.

## Which tests cover it?
- `tests/design_template_news_subscription_test.php`: the group and its plans' recurring columns, the Subscribe page and its motion, the links with and without the shop, the Listen block in the article, Notify Me and its links, the features and the version. `design_template_news_test.php` lists the new e-mail and preview pages with the shop.
