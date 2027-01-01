---
name: small-publisher-hunt
description: Bug hunt of a small book publisher (2027-01-01, #24111): print, e-book and set, pre-orders that move, authors' share, bookshops' returns, press copies, ISBN, launch evening; fixed, clean, left
module: preorder, preorder_access, order_access_sale
---

## What was walked?
- One title sold as print, as an e-book (a private folder) and as both in a set, on a sandbox: orders by the shop's own functions, the pages, feeds and mails in a browser at 1440 and 390 px. Near it: `book-launch-hunt.md`, `bookshop-hunt.md`, `affiliate-payout-hunt.md`.

## How does a publisher sell print and e-book as a set?
- The set is a bundle with the print as its part and gives the e-book's folder itself: a product that gives access cannot be a part (`product-bundle-parts-told.md`). Its file opens when the print is out.

## What was fixed?
- A set whose print is on pre-order: the receipt e-mail said "Download now", the order page and My Account named no day. A folder added to a set later opened for its old pre-orders (`preorder-file-opens-on-its-day.md`).
- Who ordered an e-book that is not out read "Get access: … $9.99" on its page (`order-access-sale.md`).
- A file refused because the access or the membership had ended answered an empty 500 to every account with a contact (`bought-access-shown.md`).
- An ISBN with its dashes, or of ten digits, stood as typed in the Product block and the pages' feeds (`product-feeds.md`).
- The classic catalog page's feed said "in stock" of a pre-order, and the Product block offered one that was full (`preorder-said-everywhere.md`).

## What read clean when tried?
- The print's day moved twice while the e-book came out; the order cancelled and restored between; one of two sets given back before the day, the other after it: the e-book bought beside it stays open, a set given back reads "refunded".
- A bookshop's 40 copies at 13.00 and 7 %, invoiced and paid; 12 back four months later, the price and the rate changed since: 156.00 and 10.92, 166.92 in credit on the account. Return, suggested refund and return invoice agree.
- A press copy at 0.00: stock, invoice, the critic may review. An author earns nothing on an own order.
- A launch evening of three places with a signed copy in the ticket: full, waiting list, one cancelled (place and book back, ticket void, the mail goes), restored.

## What was only read?
- The author's share after a part return, a payout, another currency and a changed rate; the next invoice paid from a credit; the series as a subscription; the evening moved; the old edition's address led on by a short link. Their own hunts tried them.

## What was left?
- The file's own address offered the book to who had ordered it: fixed in #24157. #24117: the e-book of a set waits for the print, and opens early when the print arrives before the day; needs a decision.
- On the day itself the page opens with the hourly job or a visit to My Account or the order.
- One order carries one affiliate code: two authors of a book share by hand.
- A press copy counts as a unit sold in best sellers and on the Performance card (read in code).
- A wish list says nothing of a pre-order.

Tests: `tests/small_publisher_hunt_test.php`, `tests/file_access_ended_test.php`.

Related: [[product-preorder]], [[product-bundles]], [[order-access-after-sale]]
