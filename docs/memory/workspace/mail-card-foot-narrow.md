---
name: mail-card-foot-narrow
description: The e-mail card's foot on a phone: which words go first so no button lies over the next, by the foot's own width (wsmailfoot), and what keeps the full name
---

## How does the e-mail card's foot fit a narrow card?
- It stays one line (`workspace-channel-cards.md`) and is measured by its own width (`@container wsmailfoot`), not the window's.
- Its buttons never shrink. Under 33 rem the long words go (Send again, WhatsApp, SMS: `longWords()`), under 25 rem every word (`.ws-card-word`); the icon stays and the full name is the button's `aria-label` and `title`. The status word is cut last, with "…"; its `aria-label` and `title` say it whole.
- Symptom: at 390 px the words of Reply, Open and Send again lay over each other and over the status, in Turkish most; at 320 px the "⋯" stood outside the card.
- A button added to the foot needs an icon and goes through `shortWords()` or `longWords()`.

## How is it checked?
- On a sandbox, by the boxes of the foot's children at every width from 320 to 1440 px in each language: no tool of the repository measures a screen's overlaps (`tools/overlap.php` is about open PRs).

Tests: `tests/workspace_channel_cards_test.php`.

Related: docs/memory/workspace/workspace-channel-cards.md
