---
name: bug-hunt-areas-product-questions
description: The bug hunt of product questions (2026-12-02): four faults fixed in the reply rules, the second answer, the answer's notification and the widget, what was read clean
module: product_questions
---

## Which area was hunted?
- Product questions: `includes/fn/product_questions.php`, its parts in `includes/fn/widgets_comments.php` (questions widget, form, claim, reply), `add_comment.php`, `edit_comment.php` (Answer box, delete), `view_comments.php` (filters, unanswered count), the answer mail, the API's kind, `answer_of` and `POST /comments/{id}/answer`, the bell row.
- Not read: the product page JSON-LD (`pg_product_question_jsonld*()`, `get_page_content.php`, `widgets_catalog.php`), held by plan step LD3.

## What did the hunt fix? (#12842)
- A forged or stale post stored a visitor's question under another question or an answer (drawn nested as its reply) and a review under a question; `pg_product_question_parent_fits()` refuses them in `add_comment.php`.
- Staff could answer one question twice from the page; the Answer box and the API showed the first, the mail quoted the newest. An answered question offers no reply and a second answer is refused.
- Emptying the Answer box (or the API's answer text) left the answer's bell notification: "There is a new  exist." with no id. It is deleted with the answer.
- The answer of a held or unpublished question stood alone at the top of the questions widget for visitors; `pg_product_question_rows_with_question()` drops it.

## What was read clean?
- Who answers: `edit_comment.php` checks the question's folder; the API's answer needs comments:write (roles 0 to 2); in the widget only staff of the page get a reply.
- The kind a visitor can force: only `question`, never `answer`; a question takes no file and no stars and skips the purchase gate only as a question.
- Delete: the screen and `DELETE /comments/{id}` take the answers and their notifications; a page delete takes the thread.
- The unanswered count reads the same folders as the list; the badge and the filter count any answer row.
- The mail: plain text, queued, its rule pure and tested; lang() vars are not HTML-escaped, so the subject keeps the product name as typed.
- Escaping: the badge, the answer box (liveform), the list cells.

## What was left?
- Questions can be posted to any product thread, a questions widget or not; gating them on the widget would be a behaviour choice.
- The bell row of a question keeps "waiting for an answer" after it is answered.

Related: docs/memory/designer/product-questions.md, docs/memory/workflow/bug-hunt.md
