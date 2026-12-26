---
name: page-cache-forms-cart
description: Plan page-cache-forms, the first part whole: the ground (FC1) and Add to Cart (FC2), what is built, in which files, the tests, what is out; it can be released and built without the later parts
---

## What is there after this part?
- A page whose only form is Add to Cart comes from the page cache: 1,491 of 2,197 pages, 336 more. Claimed as `[plan:page-cache-forms] FC1 - ...`, then FC2: two PRs, each under 1,000 product lines. FC6 lands with FC2 or before it, never after.

## FC1: what is built?
- `includes/fn/page_cache_forms.php`: the setting's reader (`config_text`, `page_cache_forms`), the kinds of form that may be marked with their scripts, and one pure function that takes a drawn page and gives it back with the marked forms' token emptied, `pg_kept` added and the script before `</body>`. It touches a form only when it carries the mark and posts to its kind's script.
- `pg_page_cache_apply()` calls it before it counts the token. Not cacheable after all: the page goes out as drawn.
- The gate's three changes (`page-cache-forms-visitor.md`): every reason kept, a pending question without `liveforms` anonymous, the setting raises the generation.
- `form_values.php` with its request rule and limit, and `pg_form_values.js`: `page-cache-forms-rules.md`. It answers `cart` only; site forms join with FC3.
- The way without scripts as one function, called by a form's script before `validate_token_field()`: it acts only on an empty token with `pg_kept` from the site's own page, and otherwise returns, so the refusal is today's.

## FC2: what is built?
- The card's form and the product page's form in `widgets_catalog.php` get the mark, with them the back-in-stock form and the currency form. A card's button stands outside its form and names it (`form=""`): the script listens there too.
- The card's inline `onsubmit`, `pg_civ_variants.js` (the chosen variant's `product_id`) and `pg_send_once.js` work as before: the script holds the press before they see it and sends it with the same button.
- `catalog_detail.php`: the small page, in the site's design and `noindex`. It names the product, the chosen variant and the quantity in words and has one button, "Add to Cart". Every posted field goes along as an escaped hidden field, lists too. A chosen file cannot: one sentence says that it has to be chosen again.
- `stock_notify.php` and `update_currency.php`: the page drawn fresh, the address kept, no small page.
- A cart, a currency or an offer code makes the visit personal from there on, as today.

## Which tests come first?
- A shop page is kept; its copy on disk holds no token. A page with a second, unmarked token is not. With the setting off nothing in the page changes by a letter.
- Add to Cart from a card, a product, a variant, a gift card and a second tab, with scripts; the same without scripts in two presses; with the address answering 403, 429 and 500.
- `form_values.php`: a request with this host in `Origin` and no `Sec-Fetch-Site`, as an old browser sends it, is answered; one whose `Origin` is another site of the same installation, a subdomain or `null` is refused, and so is one with neither header.
- A post without a token from another site, or without `pg_kept`: refused, nothing in the cart, nothing in the session.
- On a sandbox: Store or Market with the footer form taken out, in Chromium at 360 and 1,280 px, by keyboard; the 2,197 addresses with the setting on and off.

## What does a visitor notice?
- Nothing with scripts but a faster page: the first press takes one more round trip. Without scripts one more press.
