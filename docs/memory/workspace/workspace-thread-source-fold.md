---
name: workspace-thread-source-fold
description: "The message it is about" in a discussion panel folds with a chevron, starts folded under 576 px, the person's choice kept per browser (#16128)
---

## How does it fold?
- The block under the head (`.ws-thread-source`, `th_about`) folds on every screen: a chevron button at the end of its head row ("Show the whole message", `aria-expanded`, `aria-controls` the message). Folded it is one line: the writer, the time and the start of the message (`plain()`), cut with an ellipsis (`.ws-thread-source-line`).
- Under 576 px it starts folded, wider open. The person's last choice is kept per browser (`localStorage` `ws-thread-source`: `folded` / `open`) and wins over the width (`threadSourceFolded()`, `tests/workspace_thread_source_fold_test.php`).
- Open it keeps the 30% height limit and its own scroll. Under 576 px the fold button and "Show it in the channel" are 44 px touch targets (`--pg-tap`).
- A deleted or missing message has no fold button: the block says "This message was deleted."
- The message is the channel's own when it is loaded there, else `about` of the discussion's `ws_channel_open` (`ws_thread_about()`, PR #18821): from the bell or a link the block held the discussion's name alone.

## Why?
- Owner (2026-12-17): "tartışma mobilde ekranın yarısına açıklama alanı dolduruyor telefondan kullanımı ciddi derecede engelliyor ya katlamalı yapalım yada mobilde katlanik yapalım" (#16128): on a phone the head, the follow line and this block took half the screen.

Related: docs/memory/workspace/workspace-channel-panels.md
