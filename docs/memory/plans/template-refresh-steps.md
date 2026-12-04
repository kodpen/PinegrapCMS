---
name: template-refresh-steps
description: Steps TR1 to TR18 of plan template-refresh: the templates whose own look is not made or half made, and the features each one gets
---

## Where is the plan?
- `template-refresh.md`. Its holder, the architect, marks lines `free`; no TR line carries the word until TF1 and TF2 have landed.

## How is a line read?
- Template id (without `pinegrap-`), then what it gets. "Booking" is a new `book_online` page with the booking widget and sample records; "booking samples" only the `booking` key of a template that has the page.
- "Queue" a link and a short text to the walk-in queue's page; "calendar" a page with `calendar_view` and its event page; "tickets" event tickets on those events; "ratings" `'rating' => true` on the product page's comments; "map" the "Map of places" block on the contact page.
- After its TR step each of these templates gets the own-looks round's `-1` and `-2` (clinic, dealership, restaurant: only `-2`).
- Templates with no line lack nothing that was found: forum, hello, playground, portfolio, social, recruitment, ferry, filmstudio, travel; drivingschool gets only TF2's key.

## Which steps?
- TR1 (M) salon: queue, gift card product, map.

- TR2 (M) cafe: booking (a table), map.

- TR3 (M) courses: course blocks (progress, lessons, mine, done) on its course pages, courses switched on.

- TR4 (S) law: map.

- TR5 (M) realestate: booking (a viewing), map.

- TR6 (M) market: wishlist, ratings, Google reviews.

- TR7 (S) charity: volunteering page linked from "Get involved".

- TR8 (S) store: Google reviews, affiliate sign-up page.

- TR9 (S) boutique: Google reviews, gift card product.

- TR10 (S) bookshop: Google reviews, gift card product.

- TR11 (M) news: "Notify Me" block, "Listen" block on the article page, a paid subscription product.

- TR12 (M) magazine: "Notify Me" block, "Listen" block on the article page, a paid subscription product.

- TR13 (M) theatre: calendar, tickets, gift card product, donation product, ratings.

- TR14 (M) veterinary: queue, ratings.

- TR15 (M) gallery: calendar (exhibitions), wishlist, ratings, Google reviews.

- TR16 (M) clinic: queue, map.

- TR17 (M) dealership: booking (a test drive, a service visit), map.

- TR18 (M) restaurant: gift card product, map, ratings.
