---
name: browser-prints-right-to-left
description: Papers the browser prints (order summary, signature receipt, posters, certificates, slips) in Arabic or Hebrew - which take dir, how a Latin address keeps its order, what is left
module: text_direction
---

## Which way is a paper the browser prints written?
- In the direction of its own language, the one `lang()` answers in while it is built: `pg_tr_dir_attr()` or `pg_guest_page_html_attrs()` on its `<html>`. The paper of a customer who reads Arabic turns, the panel of the shop does not.
- Before (until #20304) the signature receipt, the queue poster, the volunteer poster and certificate, the accessibility statement and the two Workspace exports had `lang` alone.
- The panel has no right-to-left language yet, so its papers (slip, pick list, printed order, receipt, posters) turn only once it gets one, or where `config.php` enforces one.

## How does a text of the other direction keep its order?
- `pg_rtl_isolate(h($value))` (`includes/fn/text_direction.php`) is the one place: a name, an address line, a product, a code, a telephone number, an amount with a sign. It writes a `<bdi>` when the value holds right-to-left letters, or when the page itself is right to left. Before, only the first: a Latin "1234 Any Street" read "Any Street 1234" on an Arabic order summary.
- On a paper from left to right a value without such letters comes back as it was, so English and Turkish papers are the same to the letter.
- "Villa 12, <Arabic street> 7A": in a value that begins in Latin letters the house number gets a `<bdi>` of its own, or the 7 goes to the other side of the street.
- An address on one line is isolated whole, not line by line.
- A block with markup (a contract, a rich text answer): `pg_rtl_block_attr()` gives `dir="auto"`.

## And the software's own English texts on such a paper?
- `pg_rtl_paper_css('selectors')` in the paper's `<style>`: each element follows its first letter and keeps its side, so "Reference Code: A-1" and a sentence with a full stop stay whole. '' on a paper from left to right. With a second argument it also answers for cells filled elsewhere (form answers on the slip) once they hold right-to-left letters.
- A paper with a stylesheet of its own has a `[dir="rtl"]` rule there (`certificate.css`, `cart_quote.css`).
- Sides written as left and right in a paper's style are turned round in a block printed for a right-to-left paper only.

## Which papers were gone through?
- Mended: order summary, signature receipt, queue poster, volunteer poster, volunteer and course certificates, event tickets, cart quote, ERP quote page, packing slip (gift notes and form answers too), pick list, printed order, barcode label (`dir="auto"` on its texts), accessibility statement, channel and note exports.
- Right already: legal documents (`main dir="auto"`), a site page (`pg_rtl.css`), the buyer's note (`dir="auto"`).
- PDFs, not browser prints: ERP papers, personal data summary, bulk label note ([[pdf-right-to-left-layout]]).

## What is left, and why?
- A carrier's label page (`pg_shipment_label_svg_page()`): the label is a picture, only its Print bar is text.
- Panel screens printed with Ctrl+P (reports, stock count, Ticket check-in's guests, ERP statement): `output_header()` writes no `dir`; the panel's turn to right to left is a work of its own. No badge is printed anywhere.
- My Booking (`booking_manage.php`): has its direction; a Latin place in it is not set apart yet.
- A date with its time stands as the page lays it out ("20:00 24/12/2026"), read from the right.

## Where is it tested?
- `tests/browser_prints_right_to_left_test.php`.

Related: docs/memory/core/right-to-left-pages.md, docs/memory/core/pdf-right-to-left-layout.md, docs/memory/ui/panel-printed-pages.md
