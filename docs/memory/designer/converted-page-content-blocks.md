---
name: converted-page-content-blocks
description: What a classic page converted to a widget keeps once it has content or a signed-in member: the account's security block, the comments; what the move must not do to the comment e-mails
module: widgets_account, widgets_comments, layouts, layout_convert, legacy_to_designer_plan, legacy_to_designer_run
---

## Where does a converted account profile show the signed-in devices and two-step verification?
- After the profile form, as on the classic page: `_render_system_widget_account_profile()` appends `pg_account_security_section()` itself, the classic page's own part.
- Only with the widget setting `security_section` (`pg_sw_profile_security_shown()`), which a conversion carries (`pg_layout_widget_seed()`, by the move and by "Convert to design elements"). A profile widget made in the designer has none and is unchanged; the widget's panel has the switch "Sign-in and devices".
- A Preview as somebody else never shows it: it would list the designer's own devices.
- A page's own layout that prints `$account_security` last, right after its form (the generated layout does), converts: `pg_layout_profile_security_cut()`. Printed in another place the piece is reported and the page stays classic in the move.

## How do the comments of a converted page stay?
- The classic System region printed them at its end, so they went with it. The fixed comments block (region `comments_block`) now follows the widget: `pg_ltd_type_comments()` in the move, `_sdClassicKeepComments()` in the editor's Convert.
- Only where the page's comments are on and nothing on the page or in a component it places shows them (`pg_ltd_type_needs_comments()`, from `pg_comments_page_census_facts()`): a theme that places the block elsewhere, or a product widget with its own block, gets no second one.
- A page whose System region sits in a shared frame component (the photo galleries) is not converted at all and keeps its comments there.

## Why does the block draw the page's classic region once more?
- The thread is read where the page's own System region is drawn, so the block brings that region along and drops its output (`get_page_content.php`, the synthetic region). Keep it: for a record page this is also what refuses a record the visitor may not open, and answers a page opened without a record or event, as classic does. The price is the page type drawn twice.
- `pg_comments_block_needs_region()`: before, any other page's region on the page (a blog post with the list in its side column) kept the block empty. A standard page (built in the designer) keeps that.

## Which comment settings does the move write?
- Comments on, label, new comments and rating; the rest is not sent and stays as stored (`pg_ltd_page_keep_comments()`). The editor has one field for the e-mail to the record's sender and the one to the followers. Sent back by the move it set both, so on 12 pages of each starting site senders would have begun to get an e-mail nobody had set. The editor's own Save still writes both.

## What still differs on such a page?
- A member's comment is signed with their display name, not the username: the rule of designed pages ([[designed-page-comment-names]]), with or without the types.
- The profile shows one State box where the classic layout shows a text box and a pick list while no country is chosen.
- Order preview and shipping method draw the widget's short list of items instead of the layout's table with the picture: not done here.

## How was it checked?
- Both starting sites, 1,440 and 390 px, signed out, as the sender and as another member (2027-01-01): the comments' HTML and place the same on ten record and event pages, a comment posted from two of them; in the profile a device signed out, all devices signed out, two-step verification turned on and off. Passkeys need https and were not offered on the sandbox, classic or converted.
- `tests/converted_page_keeps_blocks_test.php`, `tests/comments_widget_designer_test.php`.

Related: docs/memory/designer/legacy-types-step.md, docs/memory/designer/comments-widget-conversion.md, docs/memory/designer/layout-type-converter-account-forms.md
