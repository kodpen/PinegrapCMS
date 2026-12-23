---
name: order-long-words
description: A long product code, answer or address without a space breaks inside its cell on View Order, the receipt page, My Account's order and the receipt e-mail (PR #18537)
module: order_view
---

## Why does a long code no longer push the prices out of sight?
- `pg_order_long_words_breakable($html)` puts each word of more than 16 letters into a `span` with inline styles: `inline-block`, `overflow-wrap:anywhere`, `word-break:break-word`, `min-width:4em`. Issues #18425, #18426, #18427.
- Before, a 70-letter code made View Order 1,116 px wide on a 390 px phone, the receipt page 904 px and the receipt e-mail 1,565 px at every width.

## Where is it called?
- On the ready markup, last: `get_order_receipt.php` (page and e-mail) and `get_view_order_screen_content.php`, each for the system and the custom layout, so a layout copied from `includes/templates/` before the change is covered too.
- In `view_order.php` around the answers of a line (shipped to an address or not) and the custom billing form. The rest of that screen already breaks by class (`text-break`, `.pg-line-name`).

- The Order View widget, on its page and in the designed receipt e-mails, by `pg_sw_order_long_words()` (`widgets_lists_order.php`, #18504): on the renderer's two returns and on each row `pg_sw_lists_expand()` draws for an `order_view`, so no text is boxed twice. It sets aside the values the finish pass still reads (`pg-cv` and `pg-lv` carriers, `^^name^^(%%format%%)`).

## Why a span and not a rule on the table?
- A mail program loads no stylesheet, and an order without a long word must be printed exactly as before: it gets no span at all.
- A whole cell that may break anywhere shrinks to single letters beside a long description. The least width keeps the column readable; with `4em` five columns with five-digit prices fit a 390 px e-mail.
- Only text is touched: attributes, comments, `script`, `style`, `textarea`, `select` and `title` stay, and `&nbsp;` ends a word, so a price never becomes one.

## What does not use it yet?
- The recurring charges table of the classic receipt e-mail has six columns; with five-digit prices it is about 20 px too wide at 390 px with any code: issue #18505.
- Tests: `tests/order_long_word_test.php`.
