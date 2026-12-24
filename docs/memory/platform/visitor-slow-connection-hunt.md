---
name: visitor-slow-connection-hunt
description: Bug hunt of visitor pages on a slow line: forms sent once (pg_send_once.js), booking holds and lost confirmations, site chat sends, related products; what read clean, what is left
module: widgets_booking
---

# The visitor pages on a slow connection

## What keeps a form of a site page from being sent twice?

`assets/js/pg_send_once.js`, printed in the head of every site page by
`get_page_content.php`. It listens for `submit` on the window, after every
other handler: a plain POST into the same window is let through once, and the
same button of the same form does nothing while the answer is awaited, for at
most 20 seconds (3 minutes when a file is picked). A fixed line at the foot of the window ("It is being sent…") comes at
the second press, or by itself after 3 seconds. `pageshow` (Back) frees it.

It fixed: "Add to cart" and an event's ticket pressed twice put two in the
cart; a custom form or a registration pressed twice was saved, yet the
visitor saw "session expired".

A form a script sends with `form.submit()` fires no `submit` event and is not
watched; one whose handler calls `preventDefault()` keeps a guard of its own.
The panel's twin is `pgSubmitGuard` in `backend.src.js`.

Without a connection (`navigator.onLine` false) the press sends nothing: the
form stays and the line says "There is no connection. What you typed is still
here…". A site on the same machine still answers a HEAD request and then gets
the form. Before, the browser's error page took the form's place; a tablet in
full screen has no Back button to return to it.

## Why does the server not refuse the second post itself?

Adding the same product again is a normal act, and the session id changes at
registration, so a stored "last post" could not tell the two apart.

## What does the booking widget do on a slow line?

- A pressed time locks the list and says "Loading…"; a failure says so,
  frees the list and gives the focus back.
- Back, or another day picked while the hold runs, posts `release` and drops
  the late answer (`dropHold()`).
- The times of the day before leave the list as soon as another day is
  picked; a failure of an earlier day says nothing.
- The confirmation sends its `staff` and `start`. When its answer is lost and
  it is sent again, `pg_booking_confirm_repeats()` finds the booking this
  session made (`$_SESSION['software']['booking_made']`) and answers "done"
  again. It said "expired" before, and the visitor booked twice.

## What does the site chat do when a send gets no answer?

`api()` in `chat_site.src.js` gives such a request a message ("Could not be
sent…") and the code `lost`. The text stays in the box. When the next poll
brings that message, it did arrive, and `clearSent()` empties the box. Text
typed while a send was on its way stays (it was wiped before). In
`chat_site.min.js` the function is `pgSent()`; its `api()` twin is `de()`,
whose local names must not hide `i`, the strings.

## What did the related products do?

`cross_sell` showed the answer that came last, not the one asked for last,
and never asked again after a failure. Both twins are fixed.

## What read clean?

Checkout with an offline payment: pressed twice, or sent again after a lost
answer, one order. Wishlist, reviews, article vote, course and bundle scripts
free their buttons after a failure. Catalog filters are plain links.

## What is left?

Issues: after a lost checkout answer the visitor finds an empty cart and no
word of the order; product and blog pictures without a width and height move
the page as they arrive.

Tests: `booking_slow_line_test.php`, `visitor_send_once_test.php`,
`visitor_slow_line_scripts_test.php`.
