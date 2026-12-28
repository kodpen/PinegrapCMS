---
name: site-content-look
description: The look for the same subject before an assistant writes a new article: when draft_post is held, what similar_content in the API answer is, how two articles are compared, what is not held and why
module: site_content
---

## What happens when an assistant writes on a subject the site already has?
- In a window (`draft_post`): the first call is not run and answers `already` with the old article's title, address and language. It is written when the person says so (`anyway` true); the result and the draft's card ("Already on the site", a link) name the old one too.
- `find_post_homes` takes `about`, the subject, and answers `already` before anything is written.
- `POST /workspace/post-drafts` (Claude, an application): the draft is written as before and the answer has `similar_content` (title, url, language, what_to_do), null when there is none; a dry run too. A caller that worked keeps working.
- The flow box "Write a post": written as its settings say, live included, and the box's sentence names the old article. Nobody is there to ask.
- One request is stopped once: where the site's content rules held it (`content_rules_at` of 0 or more), the look only tells.

## How are two articles compared?
- `pg_site_content_look($title, $text, $now)` (`includes/fn/site_content.php`), code: `includes/workspace/ai_content_look.php`.
- Titles by their words, folded, without small words, other endings counted as the same word; a word many titles of the site share counts less. From 0.7 the title alone says it; from 0.5 when the texts share half of their twelve main words.
- The same article in another language is no second one: the language of both texts is told by their small words.
- Against the newest 5,000 titles of the search index, and the records changed in the last two days as they stand now (`pg_search_open_lists()`), as the index is up to an hour behind; such a record is not read from the index too, where it may have an old title. Pages and records not ticked "Include in site search" are compared too (`site-content-unticked.md`). About 7 ms on 32 rows.
- A title in quite other words is not found ("Telefon önce gelir" for "Neden önce telefon için tasarlıyorum"): the site does what it can, the reading is there for the rest.

## What is not held?
- `POST /forms/{id}/submissions`: importers write there; the `blog-post` skill of the MCP server tells the look instead.
- `propose_change` of a new form record (kind `form`, create): nothing is written until the person applies its card.
- A new page made in the page design tools: its content may be anything (a price list, a contact page) and it stays a proposal a designer applies.
- "Save as a draft post" on a document's card: the person pressed it.

Tests: `tests/site_content_test.php`. No real model was asked.

Related: site-content-reading.md, workspace-flows-overview.md
