---
name: design-template-charity-pages
description: Charity template 1.2.0 (charity-2): home and signature pages on the Charity block family, where each block sits, its links, motion, what stayed, tests
---

## What did 1.2.0 change?
- Home, donate, campaigns and the campaign page place the Charity blocks ([[designer-blocks-charity]]), built in `parts.php` (`$appeal_hero`, `$campaign_cards_band`, `$campaign_card`, `$gift_amounts_block`) and in `campaigns.php` (`$campaign_record_card`, the campaign page's card). Block rules ship in User Styles: `pg_design_template_user_styles(array('charity-appeal', 'charity-campaigns', 'charity-gifts'), $charity_css)`.
- Charity-2, PR #14184. New installs only; installed designs unchanged.

## Where does each block sit?
- Home: Appeal Hero on the featured campaign `wells` (its title is the page's `h1`, 318 donors as sample), then impact figures, the Campaign Cards band holding `home_campaigns`, Gift Amounts, causes, how it works, promises, events, News, donate band. The old mission hero and gift cards went.
- Donate: Gift Amounts in place of the gift cards, keeping the `gift-amounts` search anchor; its links open `#give-online` (the gift list).
- Campaign page (`campaign_detail`): the Appeal Hero's gift card filled from the record: raised, goal, bar on `{{percent}}`, four amounts and Donate to This Campaign, each a `$page_link('donate', campaign => title)`. `pch-amounts` keeps the amounts two to a row at every width, on the home too: the block's four columns from 576 px pushed "Give $250" out of its button.
- Campaign cards (our_work samples, `campaigns_list`, `home_campaigns`): the Campaign Cards card: title links its campaigns (sample) or its page (record), Give to This Campaign opens the donate page on the campaign.

## Where do the links go?
- Every way to give opens `{{page:donate}}?campaign=<title>`: the pledge form's campaign list reads `?campaign=` (`url_param`), so the page stands without the shop. The home's amounts open the donate page plain.
- The record cards' title is no longer a stretched link, so their button can be clicked.

## Which motion was added?
- Appeal: words rise on load, gift card after (delay 200), picture fades in. Campaign page card rises on load; donate hero words and spending card rise on load.
- Rows rise on view (`$rise`, `parts.php`): impact figures, cause tiles, gift steps, promises, about values, our_work cause cards, volunteer ways. List widgets (campaigns, events) fade in from a wrapper: no `_fx` inside a widget tree.

## What stayed as it was?
- Campaigns collection and its filters, donations as donation products, pledges, events, volunteer offers and shifts, account and staff pages, e-mails. The spending bars keep `pch-progress` (`$progress` takes a class); a campaign's bar is `pg-charity-progress`.

## Why did a report without a file show a Download button?
- Its `pg-hide-if-empty` box took its value from an element holding only the link, and `pg_sw_has_content()` counts a link as content even without an address (issue #17743). The file is bound as text in a hidden `pg-field-value d-none` span before the link, and that span decides (PR #17777, `test_charity_report_no_button_without_file`).

## Which tests cover it?
- `test_charity_assembly_pages_on_the_charity_blocks` (`tests/design_template_charity_assembly_test.php`): version, labels, one `h1`, motion kept by `pg_fx_normalize()`, every `pg-charity-` class ruled, the appeal's links and bar, four amounts and one marked, the record cards' and campaign page's donate links.

Related: docs/memory/designer/design-template-charity.md, docs/memory/designer/design-template-charity-theme.md
