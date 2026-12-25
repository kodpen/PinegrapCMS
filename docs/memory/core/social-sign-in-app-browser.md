---
name: social-sign-in-app-browser
description: "Continue with Google" inside an app's own browser (Instagram, Facebook, TikTok, WeChat …): the page that says to open the phone's browser, how the browser is recognised, which providers refuse
module: signin_in_app
---

## What does a visitor see?
- A link to the site opened inside a social app shows in the app's own browser. "Continue with Google" there ended on Google's "Access blocked" page (`disallowed_useragent`), in Google's words and without a way on (#19182).
- Now `signin.php` answers first with its own page, in the reader's language: Google does not accept a sign-in there, the app's menu opens the page in the phone's browser ("Open in browser"), or the e-mail and password form. No script is needed.
- "Use e-mail and password" leads back to the page the button was on; when that is not known, to the login, registration or membership screen with `send_to`. The session goes on, so the cart stays.
- "Continue with Google anyway" (`anyway=1`) goes on to Google: the check adds a page, it refuses nobody.
- "Open in browser" opens the address of this very page, and the phone's browser goes straight on to Google from it.

## Which browsers are recognised?
- `pg_signin_in_app_browser()` (`includes/fn/signin_in_app.php`) reads the user agent: the apps' own marks, and `; wv)`, the mark of Android WebView in any app. A browser it does not know goes on to Google as before.
- An iPhone app that adds no mark (Telegram) sends the same user agent as the site opened from the home screen: neither is matched, on purpose. So "an iPhone without Safari in the name" must never become a rule.
- A link an app opens in Chrome Custom Tabs or Safari's in-app view looks like the browser itself and Google accepts it.

## Which providers refuse?
- Only Google (`pg_signin_in_app_refuses()`): its OAuth policies forbid embedded user agents and its documentation names WKWebView and Android WebView (read 2026-12-23).
- Microsoft recommends the system browser but still documents embedded web views; Apple documents no refusal. Both go on as before.

## What is left out?
- "Connect with Google" on My Account goes on to Google as before: its link carries a token of this browser session, so it would not work in the phone's browser.

Related: docs/memory/core/social-sign-in.md, docs/memory/core/social-sign-in-buttons.md, docs/memory/waf/waf-inapp-browsers.md
