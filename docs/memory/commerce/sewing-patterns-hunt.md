---
name: sewing-patterns-hunt
description: Bug hunt of a shop that sells sewing patterns as files, fabric by the half metre and kits to many countries (2026-12-25): what was fixed, what read clean, what was left
---

## How does a shop sell fabric by the half metre?
- `order_items.quantity` and the stock are whole numbers, so the unit is the half metre: 2.5 metres are 5 pieces of a product named and priced for 50 cm. The way holds: the tax, the shipping weight, a part return and the offer all follow the pieces.
- One stock figure is one roll. With 1 metre left (2 pieces) an order of 4 is refused: "Not enough stock. Available: 2". The shop cannot say that 5 pieces come from two rolls: keep the longest roll in the stock.

## What was fixed? (#20587)
- A private file refused to somebody who had not bought it answered an empty 500: `get_file.php` loads no `functions.php`, and `pg_order_access_selling_names()` asks the stock. `order_access_sale.php` loads its own readers now, and counts the public's stock.
- The product's receipt message (the download link) stood on the classic receipt only. The designed order page and its e-mail print it too: `pg_order_view_told_messages()`.
- The Store and Boutique templates showed a review's photo as a file name alone; they draw the picture (1.6.6).

## What read clean?
- A download, 5 half metres and a kit in one order to France, Italy and the United States: the address asked, the tax of each line by country, the shipping; no delivery address for a download alone.
- Payment received by hand: the mail goes, the file opens, the other formats stay closed; a replaced file is asked for again on the next download (`private, no-cache`).
- The fabric returned: 54.00 with its tax, the pattern stays open. A half price weekend on the Patterns group leaves the fabric alone, on the page and in the cart.
- Five mails from "joined a contact group" profiles, each with its unsubscribe link. With a send time, a length of 1 day means the first 08:00 after a full day: for the next morning the length is 0.
- The One-Stop Shop Report keeps goods and downloads apart by country and rate; refunds are not in it, and it says so. A product's Performance card gives its units and revenue.

## What is left?
- #20602 a newsletter form that opens an account and grants a folder tells nobody; #20603 the review photo in the other templates.
- A download cannot be put in a return (the same root as #20508).
- No count of how often a private file was downloaded, and no sizes in inches for one visitor alone (Units is one choice for the site). Features, not faults.
- Not tried: a card payment, twelve licences for a class (planned: places for several people), a real year's wait.

Related: docs/memory/commerce/bought-not-shipped-hunt.md, docs/memory/commerce/order-access-after-sale.md, docs/memory/commerce/product-review-photos.md
