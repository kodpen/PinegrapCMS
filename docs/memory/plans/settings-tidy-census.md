---
name: settings-tidy-census
description: Settings tidy (Site Settings and the settings kept outside it): the two lines still open, the image code template with no control and a person's own settings with no one home
---

## What is this?
- Owner (2026-11-21, 2026-12-25): the settings screens' contradictions mended, scattered settings gathered, old screens made modern. Every category is done; how each stands is in its `ui/settings-<category>.md`, what stays where it is and why in `ui/settings-what-stays.md`.
- Only what is still open stands here; the PR that takes a line deletes it, and the last one the file.

## What is still open?
- Image code template: `config.product_image_code_template` has no control. Each product save (`product_builder.php`) and each new group whose code holds the image loop (`add_product_group.php`) writes its own code over it, and the next new product or group starts from it, so one record's change becomes the site's default unseen. A box of its own changes what a save does: the architect's to decide.
- A person's own settings have no one home: signature and away (E-mails), Quiet hours (Channel info, decided), My meeting link, Calendar subscription, My MCP connections. No plan takes it.

Related: docs/memory/ui/settings-what-stays.md
