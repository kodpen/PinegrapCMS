---
name: assistant-chains-census-content
description: Census of assistant chains, a post or a page: draft, picture, translation, publish time, short link; what the kinds do, what they lack, and why a new record cannot be named in most fields
---

Read in code on 2026-12-26, not tried: findings, not rules. Paths are under `pinegrap/`.

## The post, a form's record?
- Kind `record_new` (`includes/workspace/assist_record_new.php`): `pg_rec_new_write()` (`includes/fn/record_new.php`), always saved for later. The tool `draft_post` (`includes/workspace/ai_posts.php`) writes the same draft and answers its id and address.
- Published by kind `form`, `complete`, with the gap the forms file names: no required field is checked and none of the form's e-mails goes. Way back: `complete` off.
- No kind gives a post a publish time.

## The page?
- Kind `page_new` (`includes/workspace/assist_page_new.php`): a copy of a template page, a draft. Way back: the bin.
- With `publish` its writer proposes the `page_publish` change of the page just made (`ws_assist_pn_publish_after()`): the one place where a second step already follows from the first one's id. The chain's engine is to do the same for every kind.
- Kind `page_publish`: `pg_page_draft_move()` (`includes/fn/designer.php`), both ways. Right for both: `ws_assist_pn_allowed()`, full design rights and edit access to the folder.

## The picture?
- `draft_post` alone, while it writes: an upload field takes the id of a file already on the site. `form` and `record_new` take texts, dates, times and choices (`assistant-fills-date-time.md`), and a file by `files`.
- Missing: the picture of a stored post or of a page. A product and a product group have `images`.

## The translations?
- Kinds `translation` (a page) and `record_translation` (a post) (`includes/workspace/assist_translation.php`), made by the tool `write_translation` alone, never by `propose_change`. Live at once, marked as a machine's, never over a reviewed text. Right: manager and above with edit access to the folder.
- Whether a page just made already has its texts read for translation was not found out.

## The publish time?
- Kind `page_times` (`includes/workspace/ai_design_kinds.php`): `publish_at`, `unpublish_at`, tier 3, a stored page only. A time ahead keeps the page a draft until then. Way back: an empty time.

## The short link?
- Kind `short_link` (`includes/workspace/ai_content_kinds.php`): create, update, delete; manager and above; no mail. The edit screen saves with `pg_short_link_form_save()` (`includes/forms/short_link_form.php`), the add screen inline. Missing: links for one use or a time.
- The link belongs last, after the page is on the site. What it answers for a draft was not read.

## Social posts?
- None in the product.

## Can the chain be put together today?
- As separate changes, each proposed after the one before it was applied: `page_id` of a short link and the `id` of a publish, a time or a translation want a stored number.

Related: docs/memory/workspace/assistant-chains-census.md, docs/memory/workspace/assistant-chains-census-products.md, docs/memory/workspace/assistant-chains-census-forms.md
