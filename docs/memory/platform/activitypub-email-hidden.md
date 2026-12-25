---
name: activitypub-email-hidden
description: E-mail protection (EMAIL_PROTECTION) and the posts sent to Fediverse followers: which texts of an Article lose an address, what stays, why an update of the site sends no old post again, replies
module: activitypub_outbox
---

## Which texts of a post lose an e-mail address?
- With the protection on, those a record gives: its RSS title (the Article's `name` and its pictures' `name`) and its RSS description (the `content`, `mailto:` links and the pictures' `alt` and `title` included). Before, followers were sent the address in clear while the page and its RSS feed left it out (issue #20153).
- One place does it, `pg_ap_object_for_record()` with `pg_ap_article()`, by the feeds' helpers (`email_in_text.php`), after the text is sanitized. Create, Update, the outbox collection and the object's own address all carry that Article. Settings › Fediverse and the Site API show a delivery's type, address and state, never its text.
- An ellipsis stands in the address's place. A title or a description that was nothing but an address counts as not filled in: the name is then the post's address, and the content is the link alone. A feed prints "…" there.

## What stays?
- A page's title and meta description, typed for the head (`email-protection-page-head.md`): a page's Article holds no other text.
- A Fediverse handle (`@name@server`), a mention link, a web address with an @ in it, the link to the post, picture addresses, the actor's own profile. With the protection off, everything.

## Are old posts sent again after the update?
- No. The sweep compares change times with the log (`pg_ap_sweep_plan()`), never texts. A post sent before keeps its text at the followers' servers and in the outbox collection, whose log holds the activity as it was sent, until the record is changed and an Update goes out. Its own address builds the Article anew and hides the address at once.

## What about a reply the site sends?
- `pg_ap_local_reply_activity()` sends a staff reply to a remote comment as it was typed, an address included. It is written by hand for one reader and stands on the page as plain text too, where only `mailto:` links are hidden.

## Where are the tests?
- `tests/activitypub_email_hidden_test.php`.

Related: docs/memory/platform/activitypub-outbox.md
