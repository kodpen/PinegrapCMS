---
name: staff-answer-site-name
description: Staff's answer in a customer's form conversation, name left empty: signed with the site's name what a conversation is, the field's hint, the reply e-mail's opening, no mail to the writer
module: comments
---

## Whose name does staff's answer carry when the name is left empty?
- The site's name, `pg_comment_site_name()` (`includes/fn/comments.php`): `ORGANIZATION_NAME`, else the host. A typed name is kept; the empty name field says "If left empty: <site's name>" (`pg_comment_name_hint()`), on the widget and on the classic comments block.
- Only on a conversation, a form record's page that only its sender may open: a record view with `submitter_only`, a classic Form Item View page with submitter security (`pg_comment_is_conversation()`). A comment on a public record (a blog post, a topic) keeps `Anonymous`; its item type is `submitted_form` too, so the item type alone does not tell a conversation.
- Only for a signed-in writer who may type a name and is not the record's sender: a guest or a member of staff writing in their own conversation is never signed as the site (`pg_comment_signed_by_site()`).
- A form staff filled in for a customer (Add a submission) carries the staff member's id, yet the conversation is the customer's: `pg_comment_conversation_sender()` asks the e-mail's own rule, `pg_comment_form_filled_for_other()`. Before #20256 that answer reached the customer as "Anonymous".
- A user made with Create User has no contact either (`user_contact` NULL), so the same rule covers them.

## What does the customer's e-mail open with?
- Hello sends the conversation's e-mail from `email_reply` ("We have answered your message…") and a blog post's from `email_comment` ("Something new was written on a page you follow…"), one page for both before; each page has a comment widget of its own (`email_comment`, `email_post_comment`), as the site kit keeps a widget only with the page it names. Playground already had two pages; its `email_reply` says "Your message has an answer…".
- The opening is text on the page of a design: a site already installed keeps its own, changed in the design studio. The other templates, Store, Boutique and Bookshop among them, still share one page (#19302).

## Who is not mailed about their own answer?
- The moderators' e-mail about a published comment leaves out the writer's address: `pg_comment_admin_addresses()`, fourth argument, from `add_comment.php` and `send_comment_email_to_administrators()`. A held or scheduled comment still mails them: that e-mail carries the link to publish it.
- A guest who writes in the conversation of a form they sent in this session gets no submitter e-mail (`add_comment.php`).

## Why?
- Architect (2026-12-23): the administrator the installer makes has no contact, so the name field started empty and the shop's answer reached the customer signed "Anonymous". Answers already stored stay as they are; no setting, no schema, the installer is unchanged.

Related: docs/memory/designer/designed-page-comment-names.md, docs/memory/designer/comment-anonymous-name.md
