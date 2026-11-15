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
