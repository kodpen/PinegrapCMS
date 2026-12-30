---
name: licence-card-campaigns
description: How the account menu's licence card shows a Pinegrap AI campaign, the Site keeper's extra allowance and the advisor's tokens of the day; what the settings row says of the advisor; what is left out
module: ai_quota
---

## What does the licence card show of a campaign?
- Under the day's figure, only while the kept licence answer holds a campaign: "Licence's own allowance" with `base_daily_tokens`, then one row a campaign: its title, a "Site keeper" badge when it is for the Site keeper's work, "until 19.01.2027" when it has an end, its terms as secondary text (#23684).
- While `site_keeper` was sent: "Site keeper's extra allowance", the tokens used of the whole.
- The figure of the day stays as it was: the gateway's `daily_tokens` already holds the campaign, nothing is multiplied on the site.
- No campaign, no extra row: the card is the one before. The card promises no day by itself; what ends early is said in the terms.
- `pg_ai_quota_campaigns_html()`, `includes/workspace/ai_quota_card.php`, loaded only when the kept counter holds one of the newer fields.

## In which language and how are the title and the terms printed?
- Turkish on a Turkish panel, English on every other; the other one where that is empty (`pg_ai_campaign_said()`).
- They are the vendor's words, so a stranger's text to the site: always through `h()`, no link made of an address, cut to 120 and 600 characters when kept (`pg_ai_quota_more()`).
- The last day is the vendor's calendar day: written in the site's date order (`pg_short_time_pattern('date')`), never moved to the site's time zone.

## What is shown of the advisor?
- On the card "Advisor today" with `advisor_tokens`, drawn as the day's figure is; in Pinegrap AI's drawer "Advisor today: 1,234 tokens" after "Licence today". Nothing before the gateway sent the field.
- `advisor_daily` and `advisor_used` come without a unit, so neither is printed: only their ratio draws the 3px bar and the tone (amber from 80%, red at the limit). No limit named or no use sent: no bar.
- A run's record does not say how many of its tokens were the advisor's: no field of a call's answer names them.

## What happens when the day ends?
- The advisor's and the extra allowance's used figures count 0 with the day's own (`pg_ai_quota_view_more()`); the campaigns stay until the next licence answer.

## Tests
- `tests/ai_quota_card_test.php`; the drawer's line in `tests/settings_ai_voice_rows_test.php`.
