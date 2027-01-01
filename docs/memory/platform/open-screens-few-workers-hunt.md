---
name: open-screens-few-workers-hunt
description: Bug hunt of a team's open panel and Workspace screens beside a shop on five PHP workers and ten database connections (2027-01-01, #24263): what was fixed, what read clean, what was left
---

## What does a team's open panel cost the shop?
- Nothing a visitor sees while answers are quick: with ten channel screens open the home page took 26 ms, the cart 36 ms, the checkout page 55 ms; with nobody in the panel 27, 36 and 54 ms. What each screen asks: `open-screens-few-workers-table.md`.
- Trouble begins when the workers are held: by waits for somebody else's machine, then by what every open tab adds to the queue.

## What was fixed (#24263)?
- Six questions to a slow MCP agent took all five workers, and the home page waited 24.7 s: `workspace/assistants-waited-for-at-once.md`.
- Timers asked again while the last question was still out. All workers held for 45 s: My Notes sent 7 and had 7 out at once, a channel 4, the others 3; now 4, 3 and 2, each question once. Also Team chat and the visitor's chat bubble (every 2 to 5 s), the door check-in and the Studio's beat: `ui/panel-background-polls.md`.
- New dashboard: one failed refresh replaced the figures with "This card could not be loaded."; old dashboard: a refused batch was asked again card by card, 1 request became 4: `ui/panel-load-failures.md`.
- Later (#24317): a pressed AI button counts among the same three places (`workspace/ai-buttons-share-the-places.md`).
- The Activity tab of Channel info went on asking every minute in a hidden tab.
- My Notes said the failure of its own 30 second look of the list, which nobody had asked for.
- In 2026.4.10 already: the bell and the heartbeat, the chat, the old dashboard. The rest is newer.

## What read clean?
- A hidden tab: the bell, the heartbeat, the channel, My Notes and the dashboards ask nothing and ask once when seen again; the chats by reading.
- Errors: no screen asks faster. The channel's look goes on every 4 s.
- All workers freed at once: the home page right after took 134 to 162 ms with six screens open.
- Database connections all taken: visitors get the 503 page that reloads itself after 30 s, a posted form 503, `api.php` JSON with `retry_after`, `job.php` ends with exit code 1 and the next run works; the site was back at the first request after.
- Calls that wait let the session go, so the person's other tabs go on: the kicks, "Write with AI", panel calls to outside services (`outside-call-session-release.md`).
- The Excel export of the Orders list 0.9 s, of 3,000 products 0.6 s.
- The queue screens (`queue_reads.js`, `queue_page.js`), the guest page, a run of a flow: one question at a time, by reading.

## What was left?
- The Studio beats every 20 s in a hidden tab too: the page's lock lives on it (`designer/designer-collab-locking.md`).
- How long an MCP agent is waited for (45 s, 90 s in the job) is a question with the owner.
- Not tried: the Studio with a page open, a canvas or a live page, the queue screens in a browser, a call, a big upload, a backup, an import, an e-mail fetch, a campaign, a webhook's delivery, a slow payment or carrier service, an order posted while the connections run out.

## How is it driven again?
- `site-on-nginx-fpm-hunt.md` (#24237) says how the servers are set up; a database user with `MAX_USER_CONNECTIONS 10`. A PHP file that sleeps, called five times, holds every worker; one that opens ten connections fills the database. A prepended file writes each request's action, time and memory.
- The machine had four processors; a shared host is slower.

Tests: `tests/open_screens_few_workers_test.php`.

Related: docs/memory/platform/shared-hosting-hunt.md, docs/memory/ui/panel-slow-connection-hunt.md
