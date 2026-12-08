---
name: design-template-forum-motion
description: Community Forum & Docs 1.4.0: the home's popular tags strip on the News: Trending Topics structure, motion on the public lists, what stays still, the theme check, the test
---

## What did the polishing step place?
- The forum has its own layout and no block family, so its polish (`plans/design-template-own-looks-order.md`, item 4) is one step: the newer blocks that fit and motion, version 1.4.0.
- Home, right under the hero: the popular tags as a strip with the News: Trending Topics (`news-trending`) structure: a `bi-hash` "Popular tags" label, then the tags in one line in `.pf-strip`, a named region (`role="region"`, `aria-label` "Popular tags", `tabindex="0"`). Each tag is a `pf-tag` link to `{{page:tag}}?tag=<word>` ($tag_url), from `$popular_tags`.
- Added: no block. News: Category Columns and Author Box were not placed: the board tiles already show each board's count, and the forum has no public member profile (owner decision, [[design-template-forum-decisions]]).

## Why pf-tag and pf-strip, not the block's classes?
- The forum ships no block rule and uses none (`test_forum_css`), and an outlined button's words are too faint in a dark scheme. `.pf-strip` scrolls sideways with a thin scrollbar and a focus ring, no mask fade: the forum CSS allows no hex, `transparent` or combinator; `.pf-strip .pf-tag` keeps a tag on one line.

## Where does it move?
- `$fx` / `$rise` (slide-up on view, stagger 80) / `$fade_in` / `$list_in` (a widget's list fades in on a plain `List` wrapper, never on the widget node), as the news template's.
- Home: the hero fades in on load; the board tiles rise; Latest activity, Featured guides and From the blog fade in on view; the side cards rise (100).
- Forum, board, tag, member, unanswered, docs section, blog: the page's main list fades in on load. Board's All boards, docs' and docs section's section tiles rise; docs' featured and latest guides fade in.
- Still: topic, guide and blog post (reading pages), every form, the account, staff and sign pages, the e-mails. `test_forum_motion_where_it_moves` holds that list.

## What was opened?
- Sandbox, `design_preview.php?template=pinegrap-forum&page=<key>&look=<look>&palette=<palette>&still=1`, reduced motion, dark by `data-bs-theme`, `pg_contrast.js` over `<main>`: home, forum, board, docs, unanswered in pine, nordic, aurora × minimal, pill × light, dark at 1440 and 390 px: no text under its minimum, no sideways scroll, no PHP message, no script error. Fixed colours remain only in the e-mail frames (light by design, [[design-template-forum-layout]]).

## Which test covers it?
- `tests/design_template_forum_motion_test.php`: version, every `_fx` kept by `pg_fx_normalize()`, fade or slide-up only, none on a widget node, which pages move and which stay still; the strip's region, its tag links and place under the hero, its rules.

Related: docs/memory/designer/design-template-forum.md, docs/memory/designer/design-template-news-pages.md
