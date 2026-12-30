---
name: site-keeper-heartbeat-service
description: What the licence service does with the field keeper of POST /licenses/verify and the mail it sends for a silent site, as its side told on 2026-12-30; what the site sends for it
module: site_keeper_heartbeat
---

## What does the service do with `keeper`?
- `notify` with addresses: kept in place of the last list, 20 addresses at most.
- `notify` as an empty list: the list is deleted. 200 means it is gone, 503 means say it again (the site does, `pg_keeper_beat_done()`).
- No `notify`, or no `keeper`: nothing changes. `active` and `runs` are accepted, used for nothing and not kept.
- The licence answer is the same with and without the field. A malformed `keeper` or `notify` is ignored and the licence is answered.
- An address must be plain ASCII: one with other letters, or one that is no address, is left out without a word.
- A list is kept only while the licence covers the site.
- A body over 4 KB is answered 413 until the service's release with the mail, which raises that to 8 KB.

## When does the mail go?
- Once, 6 hours after the last call from the site, up to 10 minutes later. Any call to the service counts, a refused one too. After an outage of the service the 6 hours start again for every site.
- One message in Turkish and English: when the site was last heard of, and that it may still be open with only `job.php` stopped.
- The addresses are deleted together with the mail: a site that comes back is watched again only once it has sent its list again. So `notify` goes in every beat, as `pg_keeper_beat_part()` does.
- The service keeps the addresses for this mail alone. A mail that went out stays in its mail log for 30 days, with its address.
- Built and tested on 2026-12-30, live with the service's release planned before 2027-01-01. Before it the field is ignored like any unknown one.

## Which of our texts does the mail quote?
- The labels "Report to" and "A mail when the site is silent", in English and in Turkish ("Rapor", "Site sessiz kalınca e-posta", as the language files had them on 2026-12-30). A change of either is told to the platform's side through the owner before it ships.

## What does the site owe to this?
- Architect (2026-12-30): the site sends only what the service keeps: 20 addresses at most, each plain ASCII. A domain with other letters goes in its ASCII form where the server can make it, else the address is left out.
- The sentence beside the switch (`pg_keeper_beat_text()`) names the addresses that are sent, says which were left out, and says that a mail once sent stays in the service's mail log for 30 days.
- An answer other than 200 (a 413 too) to a licence check that carries the field is never read as a refused licence.

Related: docs/memory/workspace/site-keeper-seen.md