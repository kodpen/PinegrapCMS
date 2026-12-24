---
name: product-question-shop-answer
description: The shop's answer to a product question: signed with the site's name from every door, marked "Answer from the shop", the page's answer form, the moderators' e-mail about a question, the JSON-LD author
module: product_questions
---

## Whose name does an answer carry?
- The site's, `pg_product_question_shop_name()` ([[staff-answer-site-name]]), whoever wrote it. `pg_product_question_answer_save()` sets it itself and ignores the name its caller passes: Edit Comment's Answer box, `POST /comments/{id}/answer` and a Workspace flow go through it. `add_comment.php` sets the same for a comment of kind `answer` (Reply on the product page).
- Architect (2026-12-23): a product question is answered by the shop, so no person's name is opened under an answer. Before, the panel stored the sign-in name and the page "Anonymous".
- An answer stored earlier keeps the name in its row, also when its text is changed, but nobody reads it: the widgets draw the site's name (`pg_product_question_shop_name()`) and no photo of the writer for every answer (architect, 2026-12-24). Staff still see the user name beside it; the API gives the stored name.

## How is it marked?
- "Answer from the shop" in the badge place (`__comment_badge`, `comment_has_badge`) of every row of kind `answer`, over the writer's own badge: the questions widget, the list of recent comments, the comment e-mail card. Drawn from the kind, so earlier answers carry it too. A design without the badge element shows no mark.

## What form does staff answer in on the page?
- "Reply" under a question loads the page at `?reply_to=` (no `data-pg-comment-reply`, `reply_loads`): the server then draws the answer form with `pg_product_question_answer_form()`, which rewrites the words of the widget's layout: "Your answer", "Send answer", the heading beside the form "Answer the question"; no name part (`name_mode` ''). The layout itself keeps its question words, so a site made earlier gets the form too.
- A Reply drawn as a `<button>` has no address: the script moves the question form as before, and only the stored name and the mark follow the rule.

## What do the owner's e-mails say?
- A question: subject "New question about <product>" (`pg_product_question_mail_subject()`, over the page's own subject, which speaks of reviews), body "The following question…" (`pg_product_question_mail_label()`), from `add_comment.php` and `send_comment_email_to_administrators()`. The writer of a published answer is left out ([[staff-answer-site-name]]); the asker's mail stays ([[product-questions-output]]).

## What does the structured data say?
- The author of every answer is an `Organization` with the site's name, whatever name its row holds.

## Where is it tested?
- `tests/product_question_shop_answer_test.php`. Sandbox: a question answered on the page and one in the panel, both e-mails, the JSON-LD.
