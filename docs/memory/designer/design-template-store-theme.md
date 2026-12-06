---
name: design-template-store-theme
description: Online Store template 1.3.1 (store-1): what was fixed so its pages follow the palette and the look, what keeps a fixed colour and why, what was opened on a sandbox, the tests
---

## What was fixed?
- Coral, light: primary text, links and outline buttons on `bg-body-tertiary` (the account bar's Log In, the category bands' eyebrows and See all links, the list cards' Add to Cart, the second hero offer) measured 4.46:1. The User Styles now darken the primary a seventh towards the text colour there (`color-mix(... var(--bs-primary) 85%, var(--bs-emphasis-color))`, else `--bs-primary-text-emphasis`); the dark-mode rules are more specific and still win in dark.
- The login region's sample portrait went from Berry's red `e11d48/ffffff` to the neutral `f1f5f9/334155`.
- The conversation page's "We opened an account for you" note was `alert-info` (a fixed cyan), now `alert-secondary`.
- No button had `rounded-pill`: Modern Sharp and Pill already differ.
- 1.4.0 (store-2): the hero's badge lost its `rounded-pill` (the look gives the corner), the second offer's eyebrow went from `text-primary` on grey to `text-body-secondary`, as the family draws it; the rebuilt pages were scanned again ([[design-template-store-pages]]).

## What keeps a fixed colour, and why?
- The review and comment stars keep `text-warning`, with the rating in words. The sent notice keeps `alert-success` and a held comment `text-danger-emphasis`: they say a status. The footer and the home's Fashion band are dark bands by `data-bs-theme="dark"` on `bg-body text-body` ([[design-template-theme-colours]]). The e-mails keep their inline colours: a mail client reads no theme.

## What was opened?
- Sandbox, `design_preview.php?template=pinegrap-store&page=<key>&look=<look>&palette=<palette>&still=1`, dark by `data-bs-theme` on `<html>`, reduced motion: home, newsletter, contact, help, blog, search in coral, berry, deep-teal × modern-sharp, pill × light, dark at 1440 and 390 px, scanned with `pg_contrast.js`: after the fix no text under its minimum, no sideways scroll, no PHP message, no script error.
- The preview answers 404 for shop, product, cart, checkout, order, blog_post, my_account, affiliate, inbox, conversation, staff_directory, staff, error, login and register.

## Which tests cover it?
- `test_design_template_store_follows_the_theme` in `tests/design_template_store_test.php`.

Related: docs/memory/designer/designer-blocks-store.md, docs/memory/designer/design-template-store-reviews-affiliate.md
