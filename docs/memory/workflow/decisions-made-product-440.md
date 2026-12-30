---
name: decisions-made-product-440
description: Decisions made, product part 440 (2026-12-28): a consent tick box an assistant never ticks; the day a vote of likes ends; what the file check may trust on a git checkout
---

## Where are the rules and the other parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-439.md`.

## Does an assistant tick a required box that is a person's consent or statement? (architect, 2026-12-28)
- Never, at any door, also not when its instruction says so. Nobody ticks for another.
- A submission an assistant completes is completed with the box empty. The card and the run's record name the box by its label and say it was left empty; a Site keeper's run by itself says it in the run's record and in the report's line, by kind and number.
- Whatever reads the box reads "not given". The forms the keeper publishes by itself get no second rule.

## How does a vote of likes end? (architect, 2026-12-28, record likes, #19378)
- By a day "Likes until" beside the switch, kept in the widget's settings, no schema. It is a day in the site's time zone and holds through its end; empty means no end, so running pages stay as they are.
- After it the server refuses a like and a take-back at every door, the API too, and the page says the vote has ended. The number stays on the record page, in the list and in its sort. The switch keeps its two states.
- 2026.11.0 if green by 2026-12-30, else the version after. A flow that knows the likes, the panel's view and the export are a step of the version after.

## What may lower the file check's red on a site that runs from a git checkout? (architect, 2026-12-28)
- Nothing that lies in the site's own folder. A site on a commit no tag carries stays red, as #3917 rules.
- What the check can prove comes from outside: the commit the checkout names, asked from GitHub, lying on development or a release branch of the software's own repository, with the site's files equal to that commit's list. Equal is green, one file off is red.
- Built in 2026.11.0 if it fits the small PR that mends the alert's false calls, else in the version after.

Related: docs/memory/core/file-integrity-cacert-refresh.md
