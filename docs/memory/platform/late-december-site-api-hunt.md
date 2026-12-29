---
name: late-december-site-api-hunt
description: Bug hunt (2026-12-28, #23060) of the changes that landed from 26 December on in pages, widgets, forms, the designer and the API, walked together on one site: fixed, clean, left
---

## Do the changes of the last days before 2026.11.0 break each other on a visitor's site, in the designer or over the API?
- Three did; each was right alone. Walked: the shop template published as the site's design, Turkish and English, 1440 and 390 wide, signed out and in; an upgrade from 2026.4.10.

## What was fixed?
- Publishing a template as the site's design asked "A shared component was changed meanwhile" about its own relinked header and footer (base check meets template replace; `designer/design-base-version.md`).
- The comment form and Like button of a designed page led to the sample site's old sign-in page (`core/sign-in-page-recycle-bin.md`).
- A record's date that names its time zone was in English for a signed-in member (`designer/form-mail-absolute-dates.md`).

## What read clean?
- Home, blog, post, contact form with its mails, search, cart, checkout and error page: status, `lang`, overflow, raw tokens, broken pictures, script errors, PHP log.
- Shop search in the page's language: a product is found by its translated and by its own name, and the sort form keeps the query. Donation amounts "12,50", "1.250,00", "12.50" add up the same in both languages; empty and 0 are refused in the page's language. A set's variants change address, heading and product.
- Likes: page cache, lists, a vote that has ended ("Voting has ended.", the number stays).
- The designer: add, undo, redo, save, publish; the page then drawn for a guest.
- The API: 170 GET routes agree with their schema, the rest are storefront routes that need a cart token or had no row. A record made and changed over the API reads the same on the site.
- Upgrade 2026.4.10 to 2026.11.0: tables and columns equal to a fresh install, steps run twice, 181 pages opened signed out and in without a PHP warning.
- Lighter loading: on a server that notes each `function_exists()` answering "no" for a function the tree has, 15 pages in two languages, the root files by GET and the API's GET routes met only guards that load their file next and one fallback of equal value. Scheduled jobs were not run this way.

## What looks like a fault and is not?
- "12.27.2026 3:35 PM" on the site's own language and "12/27/2026 15:35" in English: the first follows Site Settings, the second the language's own format.
- A record's text stays in its own language unless the widget translates records.
- The upgraded sample site's `flexslider is not a function`: its old theme takes the slider from an outside address.

## What was left?
- #23080: a product's JSON-LD, its breadcrumb and `ItemList` keep the site's own language on a translated page (waits for #22966).
- #23081: a page's own comment form on a designed page has the sign-in fault fixed in the widget (`get_page_content.php` was held by #22901); read, not tried.

Related: docs/memory/release/update-from-older-hunt.md, docs/memory/core/load-by-entry-point-hunt.md
