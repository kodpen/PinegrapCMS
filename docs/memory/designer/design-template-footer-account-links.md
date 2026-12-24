---
name: design-template-footer-account-links
description: A design template's footer offers Log In and Sign Up only to a signed-out visitor, and My Account, My Orders and Log out to a signed-in one; the page condition it uses and the test over all templates
---

## Which account links does a template's footer show?
- Signed out: Log In and Sign Up. Signed in: My Account, My Orders and Log out. Links that serve both (Shopping Cart, Favourites) carry no condition.
- The condition stands on the list item, not on the link, so no empty item is left in the list.

## Which condition is it?
- The page fact `__visit_signed_in` ([[page-conditions]]) with `not_empty` or `empty`. The header's `is_signed_in` / `is_signed_out` are flags of the login region widget and mean nothing in a footer, which stands outside any widget.

## Which templates have such links?
- Store and Boutique, since 1.6.1. The other footers link My Account alone, which asks a signed-out visitor to sign in.
- `tests/design_template_footer_account_links_test.php` holds the rule for every template: a footer link to the login or register page needs the signed-out condition, and such a footer needs the signed-in links.

## What was the symptom?
- A buyer who was signed in still read Log In and Sign Up under My Account in the shop's footer, while the header showed their account.

Related: docs/memory/designer/page-conditions.md
