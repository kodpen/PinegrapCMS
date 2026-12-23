---
name: help-centre-grows-hunt
description: Bug hunt of a help centre that grows to 200 articles (#18931, 2026-12-23): search without gone records, breadcrumbs, a rename while off the site, hourly index, suggestions, support links
module: site_search, widgets_lists_tree, record_old_address, support_requests, support_forms
---

## What was walked?
- The "Help centre" set (`help-centre-collections.md`) on a sandbox: 7 categories in three levels, 200 articles, English beside Turkish with half of them translated, a contact form that opens a support request.

## What was fixed?
- Search listed an article deleted, taken off the site or filtered out of its record page until the next daily pass, with a dead link. `pg_search_items_open()` checks the rows of every index search (widget, classic page, suggestions) against the page's record views, one query a view; an earlier name still counts, as it redirects.
- Breadcrumbs of an article in a sub-category showed that category alone: the path stopped at the first form without a field of the same name (`record-tree-lists.md`).
- An article taken off the site, renamed and brought back answered 404 at the address customers have (`platform/record-rename-address.md`).
- The hourly index run never read a record at its address name (every article of this set). `pg_search_index_delta_named_targets()` finds the changed ones, and moves a renamed record's row to its address of today first.
- "Offer articles from" on a page in another language searched and linked the source language (`search-results-folder-and-article-suggest.md`).
- An article linked by its title in the team's answer was plain words on the customer's request page, and the answer's lines ran together (`workspace/support-request-page.md`).
- A support request named the article by its reference code, in the subject too (`workspace/support-form-request.md`).

## What read clean?
- A category renamed or moved: its articles stay, its old address and `?category=<old name>` answer, in both languages.
- Search: Turkish letters and capitals, no result, paging, translated texts; lists: page links, canonical, a page past the end (404), feed, a list's own search box.
- Votes on a record taken off (404), related articles, 390 px.

## What was left?
- Search finds whole words only: "iptal" does not find "iptali" (a word typed with `*` does).
- Sub-categories shown only inside a row are in neither the sitemap nor the search (#18970).
- A new article waits for the daily pass; the related titles of a `__ref` binding stay untranslated (`collection-references.md`).
- A form that is no collection, taken off with Convert Incomplete on Edit Submitted Form, does not keep its name; the list's Status does.
- Two people editing one article: the edit screen was held by another PR.
- "Limited to 100" is counted after the gone records are left out, so a search that met one says 99 results.

Tests: `tests/help_centre_grows_test.php`.

Related: docs/memory/designer/help-centre-collections.md, docs/memory/designer/site-search-hunt.md, docs/memory/workspace/support-requests.md
