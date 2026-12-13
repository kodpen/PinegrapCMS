---
name: workspace-flows-assist-upkeep
description: Site upkeep of the assistant box: sources Comments, Pages with SEO problems, Addresses not found; kinds comment and redirect; areas comments and redirects; card words, drawer, undo
---

## Where is it?
- `includes/workspace/assist_upkeep.php` (prefix `ws_assist_up_`), loaded by `assist_areas.php`; tests `tests/workspace_flow_assist_upkeep_test.php`. Pictures `sources`, `card-upkeep`.

## Which sources?
- `ws_assist_up_sources()` from `ws_assist_sources()`, in the folders the person edits, group "Site upkeep" (`group`, `count`, `help` in the list offer; the Job tab draws an `optgroup`, "label · count", and the help line under the filters).
- `comments` (type `comment`): form replies and staff answers left out. Filters `unanswered` (no reply by parent_id, no question answer, no `seller_reply`, each where its column exists) and `awaiting` (unpublished, not scheduled).
- `seo` (type `page`): `seo_flags & 165` (title missing or long, description missing or long, `seo.php` bits). The record adds `seo_problems`. A fix is a `page` update of area `page_info`: no kind of its own.
- `not_found` (type `redirect`, roles 0-2): 404 log rows inside its days that no short link holds by name. Filter `asked` {times}, default 5 (`WS_ASSIST_UP_TIMES_DEFAULT`), chip "Asked for at least N times".
- A comment's words reach the assistant only inside the record's data block (`ws_assist_record_brief()`): a visitor's text, never an order.

## What are the kinds?
- `comment` (table `comments`, no tag, actions update): `published` (bool) publishes or hides as `api_comments_update()` does (record counts, rating, on publish the watcher and form submitter mails: `ws_assist_up_publish_mails()`, the page's settings read into `__watcher_page` / `__submitter_page`); `reply` (long, 5,000, column `__reply` = the newest reply).
- A reply is a product review's store reply (`seller_reply`, `ws_assist_up_store_reply()`), a question's staff answer (`pg_product_question_answer_save()`), else a published comment with `parent_id`; refused before `parent_id` exists. Written as the run's actor: `ws_change_apply()` hands the change to `ws_assist_up_in_hand()` before the write.
- After a write, as the panel: a first answer mails the asker; a reply mails as add_comment.php does (`ws_assist_up_reply_effects()`).
- Undo is the field undo: writing the text the comment had before its newest reply takes the newest away (`ws_assist_up_reply_step()`); a question's answer or a store reply goes back to the old text.
- `redirect` (table `not_found_log`, no tag, only with the log): `page` (int, column `__page` = the page a short link of that name leads to). Writing inserts a 301 short link name = path → page, or moves the link it has to the new page; 0 deletes that link (undo) (`ws_assist_up_redirect_step()`).
- A redirect is refused for: no such page, a page in the Recycle Bin, a language directory, a name the short link rule refuses, a name a page, file or other short link holds (`check_name_availability()`, its own link left out). An outside address cannot be given: the value is a page id.
- Rights (`ws_assist_up_allowed()`): a comment, whoever edits its page's folder; a redirect, roles 0-2.

## Areas?
- `comments` {comment: update} and `redirects` {redirect: update} are ready. A box saved before AB8 gets `comments` at propose with the other "Content editor" areas.

## What do the card and the drawer show?
- `ws_changes_map()` gives a job's change of these kinds (and a page change of title/description only) the words of `ws_assist_up_change_label()` as `type_label`: "Comment · reply draft · <thread>", "Comment · hide", "Redirection → /page · asked for N times", "SEO · title 78 → 56 characters". A comment's or address's `record_label` is its words / "/path".
- Item titles: a comment in quotes, cut to 60 characters; an address as "/path".
- Drawer: a comment's tabs are its fields (the reply beside the reply now) with the line "Comment: "<words>" · <name>"; a redirect one tab "/from → /to" and "Asked for: N times".
