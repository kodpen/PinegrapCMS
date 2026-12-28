---
name: panel-installed-app-hunt
description: Bug hunt of the panel installed as an app on a phone, and on a bad line: start, sign out, another person, the offline notice; what was fixed, what read clean, what is left
---

## How is it walked?
- Chromium at 390 x 844 with `isMobile` on a sandbox, `context.setOffline(true)` for the lost line. Wait for `navigator.serviceWorker.ready` first: the worker of the first visit answers only from the next page on.
