---
name: visitor-phone-hunt
description: Bug hunt of a visitor on a phone (2026-12-22, #18228): date box and keyboard, cookie button; issues on field zoom, pop-up menus and close button; how to look, what read clean, what was left
---

## How are the pages looked at?
- Chromium with `isMobile` and `hasTouch` at 360, 390, 430 px and 740 × 360, and an iPhone's user agent. Compare `scrollWidth` with the root's `clientWidth`, not the window's width: the starter site's viewport starts at 0.9, so its pages are laid out 11 % wider and do not slide.
- No emulation raises the keyboard or zooms on focus: read `inputmode` and the computed font size (16px over the page's scale).
- After a tap the browser reports the pointer gone (`mouseleave`), up to 100 ms later.

## What was fixed?
- The drawn date box raised the on-screen keyboard over its calendar (`ui/pg-datepicker-popup-keyboard.md`).
- A page framed in a pop-up drew a cookie button of its own over the pop-up (`inPopup()` in `pg_consent.js`).
- The cookie button lay over the lower left corner of an open drawer or modal, where scrolling could not move it (`pg_consent.css`).

## What read clean?
- About 150 pages of the starter site and the Store, Art Gallery and Restaurant designs: no sideways slide, no script error. Menus, filters drawer, lightbox, cookie Settings in landscape, product, cart, checkout, sign-in and account pages.
- Keyboards of sign-in, e-mail, phone, card and spam question fields.

## What was left?
- Issues with a tested fix in the history of PR #18228 (`frontend.src.js` and its min twin were held): #18280 a Pop-up menu's parent item follows its link at the first tap, #18281 an iPhone zooms in on fields under 16px, #18282 a pop-up's close button is 20px.
- Issues: #18283 the starter site theme's own menu, #18284 pinch zoom switched off on the sign-in screens.
- In landscape the checkout's summary is taller than the window and sticks; its button shows at the end of the column.
- Checkout address fields carry no `autocomplete`.

Tests: `tests/visitor_phone_test.php`.

Related: docs/memory/ui/zoom-large-text-hunt.md, docs/memory/platform/visitor-slow-connection-hunt.md
