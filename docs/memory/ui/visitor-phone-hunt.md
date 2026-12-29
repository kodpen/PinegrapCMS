---
name: visitor-phone-hunt
description: Bug hunt of a visitor on a phone (2026-12-22, #18228): how to look, why the starter site reports 433 px on a 390 px phone and does not scroll, what was fixed, what was left
---

## How are the pages looked at?
- Chromium with `isMobile` and `hasTouch` at 360, 390, 430 px and 740 × 360, and an iPhone's user agent. Compare `scrollWidth` with the root's `clientWidth`, not the window's width: the starter site's viewport starts at 0.9, so its pages are laid out 11 % wider and do not slide.
- No emulation raises the keyboard or zooms on focus: read `inputmode` and the computed font size (16px over the page's scale).
- After a tap the browser reports the pointer gone (`mouseleave`), up to 100 ms later.

## Why is a starter site page 433 px wide on a 390 px phone?
- It is not too wide. The starter design's stored styles say `initial-scale=0.9`: 390 / 0.9 = 433, 360 gives 400, 320 gives 355. Layout, visible area and content have that one width, so nothing scrolls sideways; text is drawn 10 % smaller.
- Measured on 2026-12-28 on 153 pages at 390, 360 and 320 px, signed in and out, Turkish and English, cookie notice open, a product in the cart: `scrollWidth` equals the root's `clientWidth` on all (one pixel more at 360 px is rounding).
- The page templates of Page Design say `initial-scale=1` and report the phone's own width.

## What was fixed?
- The drawn date box raised the on-screen keyboard over its calendar (`ui/pg-datepicker-popup-keyboard.md`).
- A page framed in a pop-up drew a cookie button of its own over the pop-up (`inPopup()` in `pg_consent.js`).
- The cookie button lay over the lower left corner of an open drawer or modal, where scrolling could not move it (`pg_consent.css`).

## What read clean?
- About 150 pages of the starter site and the Store, Art Gallery and Restaurant designs: no sideways slide, no script error. Menus, filters drawer, lightbox, cookie Settings in landscape, product, cart, checkout, sign-in and account pages.
- Keyboards of sign-in, e-mail, phone, card and spam question fields.

## What was left?
- Issue #18283: the starter site theme's own menu. The menu tap, field zoom, close button and pinch zoom it also found are fixed: `ui/site-by-touch.md`.
- In landscape the checkout's summary is taller than the window and sticks; its button shows at the end of the column.
- Checkout address fields carry no `autocomplete`.

Tests: `tests/visitor_phone_test.php`.

Related: docs/memory/ui/site-by-touch.md, docs/memory/ui/zoom-large-text-hunt.md, docs/memory/platform/visitor-slow-connection-hunt.md
