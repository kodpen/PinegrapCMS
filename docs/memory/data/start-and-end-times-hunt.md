---
name: start-and-end-times-hunt
description: Bug hunt of what starts and ends at a set time (2026-12-23): offers, gift cards, events, programmes and feeds in the minutes around both ends; what was fixed, what read clean, what was left
module: cart_ended_notices
---

## What was the area?
- Offers and coupons, gift cards and store credit, event places, application programmes, quotes and links, one minute before and after both ends, on a sandbox whose clock was moved over 31 December, the site in New York and the server in UTC.
- There is no sale price with dates, no dated price list and no dated pop-up in Pinegrap: a price for a time is an offer.

## What was fixed?
- Cart and checkout pages opened after an offer's last day dropped the discount without a word while the code still stood in its box. Now: "The offer … has ended, so it was removed from your order." An offer taken off in a request that shows nothing (add to cart) is told on the next page (`pg_cart_ended_look()` in `check_quantity()`, `pg_cart_ended_offers_keep()` from `pg_cart_take_unshipped_lines()`, the end of every pricing).
- An applied gift card past its expiration date was still taken off the total until the purchase refused it. The page takes it off and says so (`pg_cart_take_ended_gift_cards()`).
- Google kept a sale price after the offer had ended, until the next daily feed or push: both carry the dates now (`commerce/product-feeds.md`).
- Application programmes read "Open" before their opening time and after their closing time, while the form refused every entry (`core/application-review-programme.md`).
- The dashboards' Offers card said "0 days left" on an offer's last day, on which it still runs: "Ends today".

## What must a new reader of a date keep?
- A date (Y-m-d) is the last day and counts whole: ended when it is before today in the site's zone. A moment (Unix time) ends at that second.
- What ends while a cart is open is told on the page before the total surprises the shopper; never on a payment's return (`pg_cart_payment_waits()`).

## What read clean?
- Tried: an order sent at 23:59:30 keeps the offer and the card; one sent at 00:01 from a page opened before is refused with both reasons and goes through on the second press; an event place in the cart after the event's end is taken off and said; a programme's form sent after the close shows the programme's own text.
- Read: `pg_offer_is_running()` and the SQL beside it, key codes, the API's offer, key code and gift card filters, `priceValidUntil`, the lists of offers, key codes, gift cards and shipping methods, cart and sales quotes, short links, private folder and membership end days, the membership warning, pre-orders, application keys, volunteer cut-offs.

## What was left?
- The upcoming list of a calendar and its RSS feed leave out an event that began on an earlier day and still runs, though its places are still sold: issue #18498, as `includes/fn/calendar.php` and `get_page.php` were held.
- A programme's form is drawn outside its period and refuses at sending, as Set-up says ("Text outside the period").
- The order preview page of the step by step checkout does not run `check_quantity()`: there an ended offer or card is told at the submit.
- Stored pages wait for the page cache's lifetime (`platform/page-cache-invalidation.md`).

## How is the clock moved without a restart?
- MariaDB and `php -S` start with `libfaketimeMT.so.1`, `FAKETIME_NO_CACHE=1` and `FAKETIME_TIMESTAMP_FILE` naming a file with an offset (`+691200`): writing the file moves both. PHP needs `-d opcache.revalidate_freq=0`, or a changed file is not read again after the clock goes back.

Tests: `tests/cart_ended_notices_test.php`, `product_feeds_test.php`, `merchant_center_push_test.php`, `application_programs_test.php`, `dashboard_v2_shop_test.php`.
