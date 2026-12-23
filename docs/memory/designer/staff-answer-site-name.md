---
name: staff-answer-site-name
description: Staff's answer in a customer's form conversation, name left empty: signed with the site's name on the page and in the mail; what counts as a conversation, who counts as staff, the field's placeholder
module: comments
---

## Whose name does staff's answer carry when the name is left empty?
- The site's name, `pg_comment_site_name()` (`includes/fn/comments.php`): `ORGANIZATION_NAME`, else the host. A typed name is kept; the empty name field shows the site's name as its placeholder.
- Only on a conversation, a form record's page that only its sender may open: a record view with `submitter_only`, a classic Form Item View page with submitter security. A comment on a public record (a blog post, a topic) keeps `Anonymous`; its item type is `submitted_form` too, so the item type alone does not tell a conversation.
- Only for a signed-in writer who may type a name and is not the record's sender: a guest or a member of staff writing in their own conversation is never signed as the site.

## Why?
- Architect (2026-12-23): the administrator the installer makes has no contact, so the name field started empty and the shop's answer reached the customer signed "Anonymous". Answers already stored stay as they are; no setting, no schema, the installer is unchanged.

Related: docs/memory/designer/designed-page-comment-names.md, docs/memory/designer/comment-anonymous-name.md
