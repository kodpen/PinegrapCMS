---
name: design-template-account-words
description: Shipped design templates name signing in and signing up with the account widgets' own words (Log In, Sign Up) in the account bar and the page titles; the test over all templates
module: designer
---

## Which words name signing in?
- One word for one action: a template's account bar, the titles of its `login` and `register` pages and its buttons to them take the words of the account widgets, `Log In` ("Giriş Yap") and `Sign Up` ("Kayıt Ol").
- Bike Shop said `Sign In` and `Register` ("Oturum Aç", "Kayıt") until 1.0.5, while the pages they open said `Log In` and `Sign Up` (#18926); Social's account bar said `Join Now` for `Sign Up` until 1.1.5.
- A site made from the template before keeps its words: they stand in its own pages and are not changed.

## Which words are something else and stay?
- `Sign in` ("Giriş"), the short link in the note above a comment form: the Comments widget's own layout says it.
- `Register` in the Events template: it takes a place at an event and opens the registration page, not an account.
- `Sign up` in Charity and Coworking: joining an event.

- `Join Now` in Social's bands: an invitation, not the account bar.
- Signing out is not covered: the page title is `Logout` ("Güvenli Çıkış") while its widget says `Log Out` ("Çıkış Yap"), in every template but Bike Shop.

## What holds it?
- `tests/design_template_account_words_test.php` reads every shipped template: the page titles by the widget the page places, the links by their address or their `__login_url` / `__register_url` binding.

Related: docs/memory/designer/design-template-bikeshop-account.md
