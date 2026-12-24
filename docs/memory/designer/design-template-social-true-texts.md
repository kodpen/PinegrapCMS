---
name: design-template-social-true-texts
description: Social Community 1.1.7: the staff page says a report's notes stay with the moderators, no sample tile carries a comment count, the comment e-mail's subject names the post
---

## What does the staff page say about a report's notes?
- The notes under a report are for the moderators only and are e-mailed to nobody (`staff_report` has no comment e-mail page). The member who sent the report sees its status, set with Change Status, on My Reports.
- The Staff Area's welcome line and its All Reports shortcut say so. Before (#19366) they said that a note reaches the member by e-mail and "answer the member": a moderator believed the member was answered.

## Which posts show a comment count?
- Only a figure bound to the record (`number_of_comments`): the lists, the post page, the staff's list.
- A sample drawn in the page (`$post_tile` on Topics, the pinned post of the home page) shows none: it stands beside live lists, where the same photo said "0 comments". `$social_posts[…]['comments']` is only the canvas sample of a bound count.

## What is the subject of the e-mail about a new comment?
- `New comment on a photo[[: ^^caption^^]]` (page `post`, `comments.email_subject`): the caption is the post's title. A post without one gets the words before the colon (`[[…]]` prints nothing while its field is empty).
- "a photo", not "a photo you saved": one subject serves the post's sender and those who saved it (`pg_designer_save_page()` writes both columns).
- The caption goes in as typed: quotes and an ampersand stay characters, never entities. The form sets it no length: the list of queued mails cuts its copy to 255, the e-mail carries it whole. A line break in it is dropped by the mailer, so the words around it run together; no header can be added that way.
- Sites already made keep their stored pages and subject.

## Which tests cover it?
- `test_social_staff_page_says_who_reads_the_notes`, `test_social_public_samples_carry_no_comment_count`, `test_social_posts_comment_mail_subject_names_the_post`: the last reads all five languages.

Related: docs/memory/designer/design-template-social.md, docs/memory/designer/design-template-social-pages.md, docs/memory/designer/comments-watcher-mail.md
