---
name: product-questions-hunt
description: Bug hunt of product questions and answers (2026-12-12, #15169): the questions widget's count and paging, the asker's mail on a later publish, what read clean, what was left
module: product_questions
---

## What was the area?
- `includes/fn/product_questions.php`, the questions mode of the comments widget (`includes/fn/widgets_comments.php`), `add_comment.php`'s kind and refusals, `edit_comment.php`'s Answer box and delete, `view_comments.php`'s filters and badge, the bell's question row, the Product JSON-LD, the templates' `product_questions` widget, `POST /comments/{id}/answer` and `DELETE /comments/{id}`, the page copy's kind columns.
- Not read again: page comments and reviews in general ([[comments-reviews-hunt]]).

## What did it fix?
- The questions widget's title read "4 Questions" for two answered questions: the count took answers in. It counts questions only (`pg_product_question_count()`).
- The questions widget and the reviews widget beside it both paged at `?comments_page=` and aimed at `#software_comments`: paging the reviews moved the questions to their last page and back again. Questions now page at `?questions_page=` with `#software_questions` (`pg_product_question_list_names()`).
- A question held for moderation and published after staff answered it, or a held answer published later, never mailed the asker. Each publish path asks `pg_product_question_published()` now ([[product-questions-output]]).
- `job.php`'s scheduled publish asks it too, after the watchers' mail (#15170). Only a comment the job claimed from held to published (`pg_comment_schedule_claim_sql()`, one affected row) gets there, so a comment the screen published first is not mailed again; a question and answer published in the same run mail once, at the second.

## What is left?
- `questions_page` is not in the reserved query names of `includes/fn/widgets.php` (held by another PR then); no list filter uses that name.
- Watchers of a product's thread hear of questions and answers as of reviews: the two lists share one thread. A behaviour question, not changed.

## What read clean?
- Kind and refusals: a visitor's question under a question, a comment under a question or answer, a second answer: refused (`pg_product_question_parent_fits()`); a question takes no file and no stars.
- Delete: a question takes its answers and their notifications on the screen and the API; emptying the Answer box removes the answer's notification.
- API: `text` is a required string of at most 5000; the dry run's mail rule matches the save's; 409 and 503 as written.
- JSON-LD: only published questions with a published answer, ten at most, only while the page places a questions widget for this product.
- The page copy maps `answer_of` to the copied question.
