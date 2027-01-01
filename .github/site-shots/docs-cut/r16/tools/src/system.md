@@text
including the ones that keep private folders from being downloaded; and whether the web server lets ==> including the ones that keep private folders from being downloaded; whether the server really follows them (OpenLiteSpeed, for one, reads the file only when it is started); and whether the web server lets
@@part-append cron-setup
Some hosts start a task only every 15 minutes. The general job still works there, but scheduled publishing, reminders, flows, webhooks and queued e-mail then wait up to that much longer, and a campaign sends one batch at each turn. One-time codes by text message are valid for ten minutes, so they need the job at least every five.
