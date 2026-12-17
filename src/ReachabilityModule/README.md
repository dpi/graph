# Reachability

Checks whether the URLs of other sites that your site links to and media are reachable.

The module does its work in the background via [Symfony Messenger](https://www.drupal.org/project/sm).

Nothing happens until a command runs the messages. Choose **one** of the two options below, depending on what your
hosting supports.

## Before you start

Run a sync. This takes the URLs from your content and adds them to the Reachability database:

```bash
dr reachability:sync
```

## Option 1: a long-lived worker (recommended)

Use this option when your hosting can keep a process running, such as with Supervisor or systemd.

Run one worker that consumes the schedule and the fetches:

```bash
dr messenger:consume scheduler_reachability asynchronous --time-limit=3600 --memory-limit=256M
```

## Option 2: a short run from cron

Use this option when your hosting only runs scheduled commands (ala "Cron"), or limits how long a process may run.

`reachability:run` handles everything that is due now, then stops. The command is off by default: enable it with
*Enable the run command* on the settings page, then add to your crontab or other configuration or interface:

```bash
dr reachability:run
```

Ideally the command is ran as often as possible, i.e every minute. The accuracy, current-ness, and quantity of fetched results is the primary concern.
