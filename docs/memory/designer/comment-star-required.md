---
name: comment-star-required
description: The star input of a comment or review form starts empty and a star is required (#21541): who is asked, what each door does without a star, the mark of a form that draws no stars
module: comment_stars
---

## What was decided?
- Owner (2026-12-26, poll 583): the form starts with no star chosen, and a star is required. Before, the fifth star was checked from the start, so a writer who never touched the stars was published with five.
- Stars already stored stay; nothing is recounted. The input's look is the decision of 2026-11-15 ([[comments-widget-open-slots]]).

## Who is asked for a star?
- `pg_comment_star_missing()` (`includes/fn/comment_stars.php`, loaded by its callers only): a post of `add_comment.php` on a page with comments and stars on, that is no question and names no `parent_id`, staff included. A value outside 1 to 5 is none.
- A reply is never asked: with no star chosen it is stored with 0 (before, the preset five).
- The refusal is an error of the field `rating`, found together with the other fields' errors: text, name and a chosen star come back as after any refusal.

## What does the form say?
- The widget (`pg_comments_rating_input_html()`) and the classic block (`get_page_content.php`): `required` radios in a named `radiogroup`, "Please choose a star rating." under them (`pg_comment_stars_note_html()`), shown by the server after a refusal and by the inline script on the browser's `invalid` event.
- One widget form serves comments and replies: Reply only changes `parent_id` in the browser. The inline script sets `required` from `parent_id` as the send button is pressed; without it a reply would be held back.
- The classic radios are clipped, no longer `display:none`: a required control that cannot take the focus blocks the form with no word, and the keyboard never reached it.
- The script keeps the browser's own bubble back: it speaks the browser's language and covered the sentence.
- The editor's canvas draws the slot as five outlines (`_sdCommentsSectionSample()`); a shown review of the canvas keeps its stars.

## What if the design draws no stars?
- The page's stars are on, but the design left the `comment_rating_input` section out (or hides it): the form carries the hidden field `no_stars`, signed for the page (`pg_comment_no_stars_mark()`), and is not asked. The page's designer decided that; a post that only leaves `rating` out is refused.
- A form somebody wrote by hand in HTML, posting to `add_comment.php` without a `rating` field, is refused on a page with stars on: switch the page's stars off or add the field.

## What do the other doors do without a star?
- A review request's e-mail links to the product page's own form: asked there.
- Site API and storefront API: no route creates a comment. Fediverse replies, imports, a duplicated page, the assistant's and the shop's answers, a reply to a submission: stored without a star as before, left out of every average.
- Edit Comment and the quick edit may still save a comment without a star.

Tests: `tests/comment_star_required_test.php`.
