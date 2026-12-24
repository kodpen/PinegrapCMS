---
name: print-shop-files-hunt
description: Bug hunt of a print shop (2026-12-24): the customer's print file from product page to order, the proof to approve, order again a year later, erasure and sweep; what was fixed, clean, left
module: product_form_uploads
---

## What was walked?
- A UK shop in pounds on a sandbox: business cards with paper, two artwork files and a note (one form per product). Cart, express order, order screen, prints, My Account, Reorder, erasure, the 30-day sweep; the words also in French and Turkish.

## What was fixed (#20203)?
- An iPhone's HEIC photo named `image.jpg` was taken as artwork, and `IMG_1.HEIC` was refused without saying what to do: `pg_pfu_file_refusal()` reads the bytes and gives the shared sentence (`platform/heic-photo-refused.md`).
- The designed cart's and express order's file box named no types, so an iPhone sent the HEIC as it was: `accept` comes from the field's rule (`__field_accept`; an `accept` the design sets itself stays).
- The order screen and the prints listed back, front, paper once the shopper had pressed Update again: the answers stand in the form's order (`product-form-upload-order-readers.md`).
- A request over `post_max_size` named that limit as the largest file, so the next try was refused too: both limits are named (`platform/upload-limits-and-empty-post.md`).

## What read clean?
- Tried: a 40 MB PDF, a wrong kind, a changed file (the old one goes), Cyrillic, Greek and Turkish names (readable letters), a second file of one name (`small[1].pdf`), checkout stopped without the required file.
- Tried: a guest is sent to sign in, the buyer and order staff open the file; erasing the person deletes the files and keeps the order without the name; the sweep took a 31-day-old cart's file and left the order's.
- Tried: a proof through Submit Form on the product: the order opens a form record with a copy of the artwork, the shop and the customer write comments with files there, each is mailed, a guest cannot open the attachment.

## What was left?
- A name in Japanese or Arabic letters is stored as `file.pdf` (`pg_ascii_file_name()` knows no table for them); it downloads under the order's number and the field's name (`order-files-download.md`).
- Reorder brings today's price and no answer or file, as `order-history-reorder.md` says; nothing tells the customer to send the artwork again.
- No approval of a proof on an order: the comment "Approved" is text, the order screen does not name the form record, nothing holds the order or reminds the customer.
- The cart does not say the largest size or the types before the upload.
- A cancelled order mails the customer and keeps the file; the proof record beside it says nothing of it.
- Not tried: two parcels, a reprint, backups, the object store, a variant set of quantities, a real phone or slow line.

Tests: `tests/print_shop_files_test.php`.

Related: docs/memory/commerce/product-form-uploads.md, docs/memory/commerce/product-form-uploads-hunt.md, docs/memory/commerce/personalised-goods-hunt.md
