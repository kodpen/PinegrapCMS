---
name: design-template-store-reviews-affiliate
description: Store template 1.3.0 (TR8): Google Reviews on the home page, the affiliate sign-up page and its links, why the programme stays off; 1.3.1 theme pass
---

## What did 1.3.0 add?
- `features`: `commerce`, `forms` (the newsletter, contact and staff forms). Publish switches on those that are off ([[design-template-features]]).
- Home page: `google_reviews` right after the blog's posts, before the store's promises. The store has no sample testimonials, so the whole section (heading, rating, review cards, Google's attribution) is the widget's tree, under `has_reviews`: nothing shows until Google Reviews is connected and Google returns reviews ([[google-reviews-widget]]). Not a search section: Google's content is not indexed.
- Page `affiliate` (address `affiliate-program`, Turkish `ortaklik-programi`): the Affiliate Sign Up Form widget `affiliate_sign_up` (`'tree' => 'starter'`, "Send Application", its own confirmation message) under "How it works", three numbered steps in a row that slide in (`$rise`, the store's first `_fx`).
- Links: "Affiliate Program" in the footer's My Account list and a card on My Account.

## Why is the page in the registration folder?
- `affiliate_sign_up_form.php` sends a visitor who is not signed in to sign in first, so a public form would lose what was typed. The folder asks for sign-in before the form shows.

## Why is the affiliate programme not switched on?
- Its switch is Settings › Ecommerce › Affiliate (`affiliate_program`), not one of `pg_design_template_feature_names()`. The form works without it (staff approve the application), as the classic page did ([[affiliate-sign-up-widget]]); commissions need the switch. Named in PR #13417 under "Needs from the designer".

## What came after 1.3.0?
- 1.3.1 (store-1, #14169): the theme pass ([[design-template-store-theme]]) and the Online Store block family ([[designer-blocks-store]]).
- 1.4.0 (store-2): the home and shop pages on the family, with motion ([[design-template-store-pages]]). The affiliate page keeps its one moving part, the steps.

## Which tests cover it?
- `tests/design_template_store_test.php`: version and features, the Google section through `tests/helpers/template_threads.php`, the affiliate page, widget, links and motion.
