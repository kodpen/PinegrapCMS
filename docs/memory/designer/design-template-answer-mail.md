---
name: design-template-answer-mail
description: Why a design template has two comment e-mail pages: email_reply says "We have answered your message" to the customer of a request or conversation, email_comment tells the followers of an open page
---

## Which e-mail page does a template's page with comments name?
- A request, booking or conversation page (a record view with `submitter_only`, folder `registration`) names `email_reply`: "We have answered your message. You can read our answer below and write back on the page."
- A page open to everybody (blog post, episode, seller, topic, guide) names `email_comment`: "Something new was written on a page you follow. You can read it below and answer it on the page." Its readers follow the page; nobody answered them.
- Before, both named `email_reply`, whose opening listed the template's kinds of request and the post in one sentence, so the customer was not told that this was the answer to their message (#19302).

## What does each of the two pages hold?
- A heading, the opening, its own comment widget, then the System region, which stays ([[comments-widget-email]]). The widgets are `email_comment` (on `email_reply`) and `email_post_comment` (on `email_comment`), both drawn from `$mail_comment_tree`: the site kit keeps a widget only with the page it names.
- The two sentences are the same in every template, so a new template adds no text of its own for them. App Studio alone writes "I have answered your message": one developer speaks on that site.
- A "Describe it" site gets `email_comment` from the site kit's `comment` part ([[site-kit]]), which the blog part and the forum capability both need: a site with either has the page, one with both has it once. The forum template's own `email_comment` is not in the capability's pages.

## Which test holds it?
- `tests/design_template_answer_mail_test.php` walks the pages of every template; a template that still shares one page stands in its list with the PR that holds its file. Take a template out of the list when it gets its second page.

## What happens to a site already made from a template?
- Nothing: the opening is text on the page of its design and is changed in the design studio.

Related: docs/memory/designer/design-template-threads.md, docs/memory/designer/comments-widget-email.md
