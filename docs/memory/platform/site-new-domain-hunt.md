---
name: site-new-domain-hunt
description: Bug hunt of a running site that takes a new domain name on the same installation while the old name still answers (2026-12-28): what was fixed, what read clean, what was not walked
module: site_address_move
---

## Which story was it?
- A shop built at a test name goes live at its own name, and an older shop with two languages and messages under way takes a new domain; the old name points to the same server for a year.
- Tried on a sandbox with five `*.example.test` names in `/etc/hosts`, plain http; the Hostname changed in Settings, General, in Turkish and in English.

## What was fixed (PR #23106)?
- Translations were lost when Find & Replace, which the panel advises, changed an address inside a text: `core/content-translation-link-addresses.md`.
- The save did not name CAPTCHA keys (bound to a domain; it called them "connected services"), nor SMS campaigns, WhatsApp messages, the cookie policy address, form fields, Flows, product feed settings and other places.
- It did not say that the old name goes on opening the pages, nor how to send visitors on.
- A new Hostname that leads to no server was saved without a word, with every visitor redirected to it when the redirect was on.
- E-mails and text messages waiting in the queues went out with links to the old name.
- Product feed files kept the old addresses until the daily job.
- How each works now: `platform/site-moved-address-hunt.md`.

## What read clean?
- On the old name `canonical`, `og:url` and `hreflang` name the new one; `sitemap.xml` and `robots.txt` hold no old address.
- With "Redirect other host names to the site address" on, pages, unknown addresses, RSS and the site manifest get a 301 that keeps the query string, from the bare name and the old one; sitemap, panel and scripts under the software folder answer where they are called.
- The password, e-mail preferences, Workspace guest, shipment and payment callback addresses reach their scripts on the old name with the redirect on and off. A short link answers directly with its destination.
- Signing in to the panel and saving on the old name; a payment returns to the host the buyer's cookie is on (by reading), webhooks and OAuth use the Hostname (by reading).

## What is left as it is?
- Session cookies belong to one host: with the redirect on, a visitor signed in at the old name signs in again and an open cart there is not carried over.
- The RSS title starts with the name the feed was asked at, not the Hostname (`get_page_content.php`); issue #23124.

## What was not walked?
- Real certificates and Secure Mode with a new name; a complete order, booking and unsubscribe link with real tokens; a real provider's payment; printed QR codes (they carry a short link's or a page's address); a phone's installed panel app.
