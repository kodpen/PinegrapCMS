---
name: decisions-made-product-402
description: Decisions made, product part 402 (2026-12-26, owner polls 578, 580, 582, 583): long comment lists, a designer form's mails, a pasted order list, a review's stars
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-401.md`.

## How is a classic comments block with very many comments drawn? (owner, 2026-12-26, agent channel poll 578)
- His choice: "200'den fazlaysa sayfalara bölünsün, yayından önce". Asked because the block drew every comment of a page in one answer.
- Up to 200 comments the block's HTML stays byte for byte; above, it shows the newest 200 in the block's own order with the page links the comments widget uses.

## What does a form's e-mail print for a chosen option? (owner, 2026-12-26, poll 580)
- "Yalnız tasarımcıda yapılmış formlarda metin yazılsın": the option's text for a form made in the designer, the stored code for a classic form as before.
- Architect: `pg_page_has_designer_form()`, asked by the submission's page, tells them apart; a form that began classic counts as the designer's once the designer owns its fields; with the page gone, the code. One function for the three mails and for a list of answers, in the mail's language, the plain-text part and the subject alike. Stored rows, exports, the API, webhooks, flows and a field inside an address keep the code. A test holds that a classic form's mails do not change by a byte.

## Where may a list of codes and quantities be pasted? (owner, 2026-12-26, poll 582)
- "İkisine de": on the site's Order Form widget and in the panel's Create Order.
- Architect: one function reads the list for both doors (tab, semicolon, comma or spaces; a quantity left out is 1; the same code twice is added up). It is read back with each product's name and an unknown code is named before anything is added. None of the shop's own rules is passed: stock, minimum and maximum, who may buy.

## How does a review's star input start? (owner, 2026-12-26, poll 583)
- "Boş başlasın, yıldız zorunlu olsun": no star is chosen at the start and a comment without one is refused, where the page's star setting is on.
- Architect: both places (`pg_comments_rating_input_html()` and the classic block's five radios) start empty and `add_comment.php` itself refuses; stored rows stay; the designer's sample row stays. The input's look: `decisions-made-product-55.md`.
