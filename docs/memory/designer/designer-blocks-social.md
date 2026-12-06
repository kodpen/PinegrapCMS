---
name: designer-blocks-social
description: Social Community block family (social-, own group): community hero with a photo mosaic, feed post with trending tags, member profile with a photo grid; blocks placed instead; test
---

## Where does it live?
- `assets/js/style_designer_blocks_social.js`, one `StyleDesigner.registerBlockFamily()` call ([[designer-block-family-files]]); prefix `social-`, rule classes `pg-social-`, palette group "Social Community" (`bi-people`). Built in the template's polishing round (`plans/design-template-own-looks-order.md`, `social-1`); the template's pages place the blocks since `social-2` ([[design-template-social-pages]]). The template's own `psc-` classes stay in its User Styles.

## Which blocks does it hold?
- `social-hero` (Social: Community Hero): eyebrow, `h1`, lead, Join the Community (`btn-primary`), Look around first (`btn-outline-primary`), four faces (`pg-social-faces`, ringed in `--bs-body-bg`) and the member count.
- Beside it `pg-social-mosaic`: six `pg-social-tile` photos, the first over two columns and two rows, three across. A post pinned over its lower left corner from 992 px (`pg-social-pin`, `h2`): member, place, topic badge, caption, comment count. Text rises on load; photos and pin fade in.
- `social-feed` (Social: Feed Post): `h2` header; one post card: member and place, topic badge, 4:3 photo, `ul.pg-social-actions` (comments, Save, Share, Report link at the end), caption `h3`, tags, two comments (`pg-social-comments`), Read all comments.
- Beside the post `pg-social-aside` (sticky from 992 px): `h3` Trending tags as a ranked `ol.pg-social-tags` with post counts, `h3` Topics as `btn-outline-secondary` links.
- `social-profile` (Social: Member Profile): a card with the large picture (`pg-social-avatar-lg`), name `h2`, place, words, `dl.pg-social-counts` (Posts, Comments, Saved; figure over its name), interests as badges, See all posts and Meet All the Members.
- Beside it `h3` Latest posts and `pg-social-grid` (two across, three from 768 px) of six square tiles (`pg-ratio-1x1`), each with its comment count chip `pg-social-count` on `--bs-body-bg`.

## Why are these not reused blocks?
- The hero is not `photo-hero` (a filmstrip of one photographer's work) nor `bento-gallery`/`image-masonry` (pictures only): it joins members' faces, a mosaic and one member's post. The feed post is not a `blog-*` card: it carries a member, actions, tags and comments. The profile is not `news-author-box` nor `team-profiles`: it holds a member's counts beside their photo grid.
- No like, follow or message: the template does not have them (#6296); the test refuses such words and icons.

## Which general blocks does a community site place instead?
- `stats-icons`, `steps-numbered` (first post), `features-list` (guidelines), `faq-accordion`, `blog-grid` (Community News), `newsletter-split`, `cta-simple`. None was extended.

## What trap did it meet?
- `pg_designer_block_css()` skips a rule whose class an earlier rule already names: the mosaic rule first named `.pg-social-tile`, so the tile rule never reached the page (photos overflowed sideways). The mosaic's first tile is `> :first-child`; the test checks no rule names another's class.

## How is it tested?
- `tests/designer_blocks_social_test.php` through `tests/helpers/designer_family_run.php`: own group, one `h2` a block, no fixed colour, status colour, `rounded-pill` or `psc-` class, `{var}` filled, no year or month, entrances kept; each block's headings, six tiles, actions, tags, counts; the rules through `_pg_designer_block_css_parse()` with theme variables and no colour value.
- On the sandbox (social-1) the three blocks were drawn in the home in berry, plum, lavender × modern-soft, pill × light, dark at 1440 and 390 px: `pg_contrast.js` found nothing under its minimum, no sideways scroll.

Related: docs/memory/designer/design-template-social.md, docs/memory/designer/designer-blocks-general.md
