---
name: design-template-forum-newsletter
description: Community Forum template 1.5.0 (TF6): the newsletter page with its form, contact group and welcome e-mail, the Notify Me block under it, `features` forms and site_push, why there is no ad zone
---

## What did 1.5.0 add?
- `newsletter` (public): the form (e-mail, consent, CAPTCHA) in the card of the contact page, beside "In every issue" and "Waiting for a reply?" (replies come by e-mail without it). The address joins the contact group "Community Newsletter" (`contact_groups`, the template's first); the subscriber gets `email_newsletter_welcome`.
- Under it the palette's Notify Me block (`$notify_me`, [[visitor-push-block]]) in the forum's look (`pf-band pf-tint`), id `notifications`, hidden until the browser can take notifications.
- Footer, Community: Newsletter, Notifications (`#notifications`). The privacy sample text names the newsletter.
- `features`: `forms`, `site_push`; it had none before, so Publish switched on nothing.

## Which words?
- The button is "Turn on notifications" ("Bildirimleri aç"): the block's own "Notify Me" has "haber" in Turkish, which `test_forum_turkish` keeps out.

## Why does the page not move?
- It is a form page: the forum's forms stay still ([[design-template-forum-motion]]).

## Why no ad zone?
- The template's review line asks for one, but the ad widget comes with no region, so the band would stay empty and Publish would switch Ads on for nothing. A template can name a sample region once step SP6 of `plans/template-shop-parts.md` is built; the forum's zone waits for it.

## What does a site that adds only a forum get?
- Forms alone: the newsletter page is no page of the forum capability, so `site_push` stays behind, and `ads` would too (`$blocks` in `pg_site_capability_template()`, [[site-run-capabilities]]).

## Which tests cover it?
- `test_forum_newsletter_and_push` (`tests/design_template_forum_test.php`), `test_site_capability_switches_have_their_block`.

Related: docs/memory/designer/design-template-forum.md, docs/memory/designer/design-template-social-pages.md, docs/memory/designer/design-template-refresh-rules.md
