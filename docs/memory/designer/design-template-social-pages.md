---
name: design-template-social-pages
description: Social Community 1.0.4 (social-2): home, post, member and photo-grid pages on the Social block family, motion, what is not built (counts, Save, Share), the theme check, tests
---

## Which pages place which block?
- Home: `$social_hero` (Social: Community Hero, label Community Hero): eyebrow, h1, lead, the site search, Join the Community (`register`), Look around first (`explore`), four faces (`pg-social-faces`), a mosaic of six members' first posts (each opens its first tag) and Lena's post pinned (`pg-social-pin`). Words rise on load, mosaic and pin fade in.
- Home newest posts: Social: Feed Post (label Social (Feed Post)): `home_latest_posts` (now 3 feed cards in one column) beside `$social_aside` (parts.php): five most-used sample tags ranked (`pg-social-tags`), the six topics.
- Post page (`post_view` widget): one feed post card (byline, date, topic badge, photo, `pg-social-actions` with the comment count and "Report this photo" at the end, caption as h1, place, tags) beside `$social_aside('h2')`.
- Member page: Social: Member Profile (label Social (Member Profile)): `member_profile` in a card (`$profile_view`: large picture, name h1, city, topic, words, website as text, Meet All the Members) beside `member_posts`.
- Photo grids (explore, tag, saved, featured, member posts, topics page): the family tile `pg-social-tile` with the count chip `pg-social-count` (`$tile_count`, bound to `number_of_comments`) in lists; the samples on Topics carry none ([[design-template-social-true-texts]]). The old `psc-tile`/`-info`/`-col` rules are gone.
- Feed cards (`$post_live_card`: home, My Posts): member, place and date, topic badge, photo, actions (comments, Open the post, "Report a post"; "Report" alone is a document in Turkish), caption, tags.

## Motion?
- `$fx`, `$rise`, `$fade_in` in parts.php (`props._fx`): section headers fade in, card rows and grids rise as the page scrolls; still under reduced motion.

## Where does a visitor turn notifications on?
- 1.1.0: the palette's Notify Me block under the newsletter form (`$notify_me` in standard.php, id `sc-notify`: every id of the template starts with `sc-`); the footer's Community column links it ("Notifications"). Hidden until `pg_site_push.js` finds the browser can take them.
- `features`: `forms`, `site_push`, so Publish switches both on. Test: `test_social_standard_notify_me`.

## What was left out, and why?
- The profile block's counts (Posts, Comments, Saved), the feed block's Save and Share and the tags' post counts: no record holds them and the template has no share; a static figure would be false on a live site. Saving stays the follow box under a post's comments.

## How do the rules ship?
- `pg_design_template_user_styles(array('social-hero', 'social-feed', 'social-profile'), $social_css)`.

## What was opened?
- Sandbox `design_preview.php`: home, topics, explore, people in berry, plum, lavender × modern-soft, pill × light, dark (forced `data-bs-theme`) at 1440 and 390 px, reduced motion, `pg_contrast.js`: nothing under its minimum, no sideways scroll, no PHP message, no page error. No fixed colour found to fix. `post`, `tag`, `member`: the preview gives 404 (record views).

## Tests?
- `test_social_pages_on_the_social_blocks` in `tests/design_template_social_assembly_test.php`.

Related: docs/memory/designer/design-template-social.md, docs/memory/designer/designer-blocks-social.md
