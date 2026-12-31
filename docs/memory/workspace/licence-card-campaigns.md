---
name: licence-card-campaigns
description: How a Pinegrap AI campaign shows on the licence card, its row and the profile picture's badge (a gift for the gem, the first opening); the Site keeper's extra allowance, the advisor's tokens
module: ai_quota
---

## What does the licence card show of a campaign?
- Under the day's figure, only while the kept licence answer holds a campaign: "Licence's own allowance" with `base_daily_tokens`, then one row a campaign: its title, a "Site keeper" badge when it is for the Site keeper's work, "until 19.01.2027" when it has an end, its terms as secondary text (#23684).
- While `site_keeper` was sent: "Site keeper's extra allowance", the tokens used of the whole.
- The figure of the day stays as it was: the gateway's `daily_tokens` already holds the campaign, nothing is multiplied on the site.
- No campaign, no extra row. The card promises no day by itself; what ends early is said in the terms.
- `pg_ai_quota_campaigns_html()`, `includes/workspace/ai_quota_card.php`, loaded only when the kept counter holds one of the newer fields.

## How is a campaign noticed before the card is opened?
- Owner (2026-12-30): while a campaign runs the licence's gem becomes a gift, so that a person notices it.
- With a valid licence and a campaign on the card: `bi-gift` for `bi-gem` on the profile picture's badge and on the licence row, the badge's title names the campaign, and the row carries the first one's name as a pill beside the licence's state, "+N" for the others. The colours still tell the licence's state. Without one the markup is the one before.
- `license_check(array('output' => 'campaign'))` gives it (`pg_ai_quota_campaign()`, null for none); it reads the counter only where the card does, so a page asks nothing more.
- The row stays one line: icon, state, pill, days, chevron. Only the pill is cut, never the state or the days; to leave it room the row drops "Pinegrap" from the licence's name while a campaign runs.

## When does the card open by itself?
- The first time the account menu is opened while a campaign's id is not among those this browser has seen for this person (`pg_licence_campaign_init()`, `backend.src.js`; localStorage `pg.licence.campaigns:<path>:<user id>`). An ended campaign opens nothing.
- It is written before the card opens: a browser that refuses storage never opens it by itself, instead of every time.

## In which language and how are the title and the terms printed?
- Turkish on a Turkish panel, English on every other; the other one where that is empty (`pg_ai_campaign_said()`).
- They are the vendor's words, so a stranger's text to the site: always through `h()`, no link made of an address, cut to 120 and 600 characters when kept (`pg_ai_quota_more()`).
- The last day is the vendor's calendar day: written in the site's date order (`pg_short_time_pattern('date')`), never moved to the site's time zone.

## What is shown of the advisor?
- On the card "Advisor today" with `advisor_tokens`, drawn as the day's figure is; in Pinegrap AI's drawer "Advisor today: 1,234 tokens" after "Licence today". Nothing before the gateway sent the field.
- `advisor_daily` and `advisor_used` come without a unit, so neither is printed: only their ratio draws the 3px bar and the tone (amber from 80%, red at the limit). No limit named or no use sent: no bar.
- A job's record names the advisor's tokens of its own calls: `ai-advisor-tokens-of-a-job.md`.

## What happens when the day ends?
- The advisor's and the extra allowance's used figures count 0 with the day's own (`pg_ai_quota_view_more()`).
- A campaign whose `ends_on` has passed on Istanbul's calendar since the answer was read is gone (`pg_ai_quota_campaigns_now()`, #23921): with the last one for all the limit is `base_daily_tokens` again, with the last one for the Site keeper its extra allowance goes. One with no end stays until the next licence answer.
- An answer read after `ends_on` that still names the campaign is the vendor's word and shown.

## Tests
- `tests/ai_quota_card_test.php`; the drawer's line in `tests/settings_ai_voice_rows_test.php`.
