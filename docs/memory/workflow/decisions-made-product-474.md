---
name: decisions-made-product-474
description: Decisions made, product part 474 (2026-12-30): both Site keeper steps land in 2026.11.0; the licence gem becomes a gift while a campaign runs; a keeper run's default limit is 300,000
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-473.md`.

## Do the Site keeper's working by itself and its publishing after reading the web both land in 2026.11.0? (owner, 2026-12-30, poll 661)
- Owner (2026-12-30): "İkisi de insin". Both land in 2026.11.0: the constant `WS_SITE_KEEPER_ALONE` is on (PR #23582), and a run that read the web may publish one new article or page (PR #22857, plan `site-keeper-publishes-alone`).
- A duty still acts by itself only with a person's permission, given once at the step "Permission"; a permission given before the keeper worked by itself goes on proposing until an administrator says one yes (`workspace/keeper-older-permission.md`).
- Tried by a person on the development site the same day. Not tried there: the mail really arriving, the quiet hours, several publications in one day.

## How does a person notice a Pinegrap AI campaign? (owner, 2026-12-30, poll 666)
- Owner (2026-12-30): "Elmas hediye paketine dönsün". While a campaign is in force and the licence is valid, the gem on the avatar's licence badge and on the account menu's licence row becomes a gift and keeps the licence state's colour; the licence row names the campaign; at a new set of campaigns the licence panel comes open the first time the menu opens.
- No new row in the account menu, which had grown long, no call to the gateway and no schema: the campaigns are those `pg_ai_quota()` already holds, and "opened once" is kept in the browser, per user (`workspace/licence-card-campaigns.md`).
- Not chosen: the campaign written on the licence row alone; an announcement card on the dashboard.

## What is the default limit of one run of the Site keeper? (owner, 2026-12-30, poll 13355)
- Owner (2026-12-30): "300 bin olsun". `WS_KEEPER_RUN_TOKENS` is 300,000.
- Asked because a news duty that publishes by itself could not finish most articles under the default: of 139 runs that proposed an article on the development site the mean was 121,890 and the largest 203,183; 116 passed 100,000 and one passed 200,000 (the tester's count).
- Known when decided: 300,000 is also the keeper's share of a day by default (30 % of 1,000,000 tokens a day, `workspace/site-keeper-allowance.md`), so one run can take that day's whole share. The rows of the ready duties are unchanged.
- Beside it, an architect's ruling of the same day: a stop for the run's limit or the day's share does not hold a change that is ready to be written; the keeper's own guard decides (`workspace/site-keeper-ceilings.md`).

Related: docs/memory/plans/site-keeper-publishes-alone.md, docs/memory/workspace/keeper-older-permission.md, docs/memory/workspace/licence-card-campaigns.md, docs/memory/workspace/site-keeper-ceilings.md
