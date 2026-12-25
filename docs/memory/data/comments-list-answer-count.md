---
name: comments-list-answer-count
description: How the Comments list counts the answers of its questions, and why no subquery on comments.answer_of runs once per comment (MySQL reads the whole table each time)
module: comment_list_edit
---

## How does the Comments list know how many answers a question has?
- Its answers are counted once for the comments shown, not by a subquery run for each comment. MySQL judges `idx_answer_of` useless while every `answer_of` is 0 and would read the whole table once per comment.
