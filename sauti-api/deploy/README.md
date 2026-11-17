# Queue worker

Saved links are read in a background job (`IngestSavedItem`). Without a running
worker, saves stay `queued`. This directory holds a systemd user unit that keeps
the worker running.

## Install (Linux)

```sh
mkdir -p ~/.config/systemd/user
cp deploy/skillup-queue.service ~/.config/systemd/user/
# Adjust WorkingDirectory in the unit if the project lives elsewhere.
systemctl --user daemon-reload
systemctl --user enable --now skillup-queue.service
```

To keep the worker running after logout and across reboots:

```sh
sudo loginctl enable-linger "$USER"
```

## Check

```sh
systemctl --user status skillup-queue.service
journalctl --user -u skillup-queue.service -n 50
```

`--max-time=3600` makes the worker exit hourly so it picks up code changes;
systemd restarts it immediately.


## Scheduler (staged-media expiry)

`media:expire` is scheduled hourly in `routes/console.php`. Install the timer:

```sh
cp deploy/madini-scheduler.service deploy/madini-scheduler.timer ~/.config/systemd/user/
systemctl --user daemon-reload
systemctl --user enable --now madini-scheduler.timer
systemctl --user list-timers madini-scheduler.timer
```

Remember `sudo loginctl enable-linger "$USER"` so both the queue worker and
this timer survive logout.
