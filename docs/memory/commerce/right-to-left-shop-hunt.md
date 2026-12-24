---
name: right-to-left-shop-hunt
description: Bug hunt of a shop in Arabic and Hebrew with English beside it (2026-12-24, #19828): direction of the page, the shop, the mails and papers, digits; what was fixed, what read clean, what is left
module: text_direction, translate
---

## What was walked?
- On a sandbox, the Boutique template with Arabic texts, products and customer: site in Arabic with English beside it, in Hebrew, Hebrew alone, and English with Arabic as the second language; 390 and 1440 px.
- Home, menu drawer, search, language menu, shop and its filters, product, cart, coupon, checkout in the UAE, order page, receipt e-mail, invoice print, contact form with its conversation and mails, My Account, blog comment, site chat, date picker, picture viewer, a cart kept through Arabic, English, Arabic.
- For staff: orders list, View Order, the printed order. The visual designer's canvas.

## What was fixed?
- How a page read from right to left is made (`dir`, Bootstrap's file, direction marks, digits): [[right-to-left-pages]]. Before, a site whose own language is Arabic had no `dir` at all, and every design kept Bootstrap's left-to-right file.
- "-$36.50" stood as "$36.50-", also after the checkout's script wrote the totals again (`drawFigure()`).
- An Arabic street ending in "3B" lost its B on View Order, the printed order and the invoice print, and the name in View Order's grey line swallowed the item count: `pg_rtl_isolate()`.
- Physical sides in the software's own CSS: order timeline, themes' form fields and pagination, picture viewer (its arrows, swipe and keys too), date picker (opens at the field's start, arrows outwards), site chat.
- Arabic digits: refused as a CAPTCHA answer and dropped by quantity and card boxes.
- The canvas and the preview drew an Arabic site from left to right.

## What read clean?
- Menu drawer, dropdowns, breadcrumbs, tabs, steppers, badges, price ranges, dates and times, e-mail and telephone fields, addresses and tables of the mails, `lang`, canonical and the language switcher.
- A coupon typed with Arabic digits is found (the column's collation reads them as 0-9). Phone separators with direction marks in them (`pg_sms_number()`).
- Left-to-right pages: ten pages at both widths compared with `development`, the same HTML but for one stylesheet's version number, and the same picture.

## What looks like a fault and is not?
- A range "$55.00 - $145.00" stands with the lower price on the right: it is read from there. So do "2 / 4" and "15/12/2026 3:51 PM".

## What is left?
- Done since: the software's English texts and arrow icons on such a page ([[right-to-left-texts-and-icons]]), joined letters in PDFs ([[pdf-right-to-left]]).
- In the templates' own markup: Boutique's "01" in two flex items reads "10"; a counter "40" with a "+" beside it.
- Classic themes (Bootstrap 3, floats) are mirrored in part only: their CSS names left and right.
- A telephone number inside a chat message is not marked (the bubble is drawn by script). The chat bubble stays at the bottom right.
- Not walked: booking, product options, load more, a card payment, an SMS as sent, a calendar file, a phone's own Arabic keyboard, Firefox and Safari.

Related: docs/memory/core/right-to-left-pages.md, docs/memory/core/pdf-right-to-left.md, docs/memory/core/language-added-later-hunt.md, docs/memory/commerce/visitor-other-currency-hunt.md
