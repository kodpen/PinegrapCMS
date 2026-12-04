---
name: flows-assist-box-steps-6
description: Plan flows-assist-box, steps AB14 (translations), AB15 (page text and review dates) and AB16 (comments, pages with SEO problems, addresses not found)
---

## What do the three steps share?
- Each adds change kinds to the catalogue (`ws_change_types()`, with apply, undo and the rights check of the kind), marks its areas ready in `ws_assist_areas()`, adds sources or filters to the list's registry (`workspace/workspace-flows-assist-list.md`) and a view to the difference drawer. No table or column: what the site lacks goes to the architect.
- Read first: `flows-assist-box-areas.md`, `workspace/workspace-flows-assist-list.md`, `workspace/workspace-flows-assist-jobs.md`.

## What does AB14 build?
- Pictures: `sources` (the filter "Translation missing" with language chips), `scope` (languages), `diff-translation`. Read first: `core/content-translation-*.md` (search `core/INDEX.md`).
- A change kind `translation`: a record's or page's texts in one language, written through the site's own translation functions; undo puts back what stood before.
- The tool `write_translation` (record, language, texts) under the gate with the area `translations`; `read_record` gives the source texts and which languages lack them.
- The filter "Translation missing" (`translation_missing` {languages}) for pages and records; the area's narrowing "Only these languages".
- The drawer: a tab for each language ("Translation EN · 14 new"), columns "Source · <language>" and "The assistant's translation · <language>", long lists folded ("… 11 more").
- The card's row "<title> · EN, DE", "Translation written". Tests: the filter; the gate with a language outside the narrowing; undo.

## What does AB15 build?
- Pictures: `diff-page`, `sources` (the filter "Review date reached"). Read first: `designer/design-replace-text.md`; search `docs/memory/*/INDEX.md` for "review date".
- Area `page_text`: the tool `propose_page_text` (page, list of {find, replace}) builds a change of the `replace_text` operation; only words change. The drawer's tab "Page text" marks the words and has the note "Only the text changes; design, images and links stay as they are." A text found more than once or not at all is refused to the assistant with that reason.
- Area `review_dates`: a change kind setting a page's or record's next review date; the filter "Review date reached"; the drawer's line "Review date: <old> → <new>". If the site keeps no review date for records, the area covers pages only.
- The foot's "Open the page". Tests: the find list's refusals; the date's change and undo.

## What does AB16 build?
- Pictures: `sources` (the group "Site upkeep"), `card-upkeep`. Read first: `api/api-seo-not-found.md`; search `docs/memory/*/INDEX.md` for "comment" and "seo".
- Sources under "Site upkeep", each with its count: "Comments" (filters "Unanswered", "Waiting for approval"), "Pages with SEO problems" (what the panel's own SEO check lists: a missing or long title or description), "Addresses not found" (the 404 log; filter "Asked for at least N times").
- Area `comments`: kinds answer (a reply saved as the run's actor, unpublished at `propose`), publish, hide. Area `redirects`: a redirect from an address not found to a page of the site; never to an outside address; undo removes it.
- An SEO problem is a `page` update of `page_info`: no new kind.
- A comment's text reaches the assistant as data, as `flows-assist-box-rules.md` says: it is a visitor's text.
- Card rows as in the picture: "Comment · reply draft · <product>", "Comment · hide · advertisement", "SEO · title 78 → 56 characters", "Redirect · asked for 37 times".
- The drawer shows a comment with its reply, a redirect as "from → to" with the count.
- Tests: each source's list and filter; the redirect's target check; comment kinds' rights. Sandbox: one job over each source.
