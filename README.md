# credfeto-trmnl

Self-hosted TRMNL server ([LaraPaper](https://github.com/usetrmnl/larapaper)) for a
TRMNL e-ink display, with no dependency on TRMNL's cloud. A local nginx serves a
mirror of the TRMNL framework CSS/JS/fonts so screens render without trmnl.com.

## Install

```sh
cp example.env .env   # set APP_KEY (see the comment)
sudo ./update
```

Open `APP_URL`, create the admin account, then set `REGISTRATION_ENABLED=0` and re-run `./update`.

## Device

1. Hold the back button about 5 seconds; join the `TRMNL` WiFi.
2. Advanced settings: server URL = `APP_URL` exactly (`https://trmnl.markridgwell.com`, no trailing slash).
3. Pick your WiFi and connect; approve/auto-join the device in LaraPaper.
4. On a TRMNL OG, turn off automatic firmware updates afterwards.

## Firmware updates

LaraPaper checks for new TRMNL firmware once a day but never gives it to a device on its own.
`larapaper-firmware-autoupdate.timer` (installed by `./update`, daily at about 05:17) does that:
for each device it takes the newest firmware LaraPaper knows for the device's model, downloads
it into LaraPaper's storage (the device cannot reach TRMNL's CDN) and assigns it, which is what
Devices > Update Firmware does. It never downgrades, and it leaves alone a device that is already
current, has an update assigned, or has not reported its version yet. The device installs the
update on its next check-in and clears the assignment itself.

```sh
sudo systemctl start larapaper-firmware-autoupdate.service   # run it now
journalctl -u larapaper-firmware-autoupdate.service          # one line per device
sudo systemctl disable --now larapaper-firmware-autoupdate.timer   # turn it off
```

## Scheduled updates

`update` installs and enables `trmnl-update.timer`, which runs `update` as root through `trmnl-update.service` once an hour, at a fixed minute with no random delay. Nothing else updates the containers.

Each run:

1. Pulls the checkout (`git pull --ff-only`) and, when that brought new commits, re-runs the new `update` once.
2. When run by hand, or when the pull brought new commits, refreshes the asset mirror and opens the ports in firewalld.
3. Pulls the images (`docker compose pull`) and runs `docker compose up -d --remove-orphans`, which recreates only the containers whose image or config changed, then removes dangling images (`docker image prune -f`). A run with nothing new recreates nothing.
4. When run by hand, or when the pull brought new commits, installs the LaraPaper timers and runs `firewall/configure`.
5. Exits non-zero on any failure, so a failed run shows in `systemctl --failed`.

A manual `update`, the timer and `trmnl-firewall-sync.timer` all hold `/run/trmnl-update.lock`, so no two of them pull the checkout at once: a manual run while another holds the lock stops with an error, a timer run waits up to 2 minutes for it and is then skipped, and a firewall sync that finds it held is skipped. As root, `update` runs git as the checkout's owner, so the scheduled pull leaves no root-owned files in the checkout.

| Variable        | Required | Default                               | Description                                                          |
|-----------------|----------|---------------------------------------|----------------------------------------------------------------------|
| `UPDATE_MINUTE` | No       | minute of `WATCHTOWER_SCHEDULE`, `47` | Minute past each hour (`0`-`59`) at which `trmnl-update.timer` runs. |

When `UPDATE_MINUTE` is unset, the minute comes from the minute field of an old `WATCHTOWER_SCHEDULE` still in `.env` (`0 47 * * * *` or `47 * * * *` gives minute `47`), so the host keeps its old Watchtower slot without an `.env` edit; with neither set, the timer runs at minute `47`, the old Watchtower default. After changing `UPDATE_MINUTE`, run `./update` to apply it.

To update by hand and check the timer:

```bash
sudo ./update
systemctl list-timers trmnl-update.timer
journalctl -u trmnl-update.service --since -1d
```

## Notes

- Published through the Traefik pair as `trmnl.markridgwell.com` and `trmnl-assets.markridgwell.com` (internal only).
- Host networking: firewalld rich rules (added by `./update`) let only the Traefik hosts reach the ports.
- LaraPaper trusts the same Traefik hosts as proxies (`TRUSTED_PROXIES`, comma-separated, never `*`), so the login and device rate limiters and the logs see the real client IP.
- Passkey sign-in is on (`PASSKEYS_ENABLED`, default `true`); passkeys belong to `APP_URL`, so register and use them via `https://trmnl.markridgwell.com`. Two-factor authentication is unchanged.
- `./mirror-assets [version]` refreshes the asset mirror; `TRMNL_FRAMEWORK_VERSION` must match.

## Host firewall

Ingress is the firewalld rich rules above: larapaper and trmnl-assets use host networking, so their ports are ordinary host ports that firewalld filters (only `ALLOWED_SOURCES`, the Traefik hosts). The device reaches LaraPaper through `trmnl.markridgwell.com`, never directly.

`update` (on a manual run, or when the pull brought new commits) also runs `firewall/configure`, which locks egress down with one nftables table, `inet trm_egress`, built and loaded by `firewall/egress`:

| Chain        | Traffic                     | Allowed                                                                                                                                                                                                                                                                                                                                |
|--------------|-----------------------------|----------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------|
| `host_out`   | host -> anywhere            | DNS to the fleet's DNS servers, NTP to the router, HTTPS to the proxies (Home Assistant, the asset mirror), journald uploads to monitoring, GitHub, ghcr.io, Docker Hub, Cloudflare, trmnl.com (`./mirror-assets`, LaraPaper's firmware and device model checks), the firmware images on S3, chaotic-aur, pkgstats, the Arch WKD, ICMP |
| `docker_fwd` | containers -> outside world | DNS, HTTPS to the proxies, ghcr.io, Docker Hub and Cloudflare                                                                                                                                                                                                                                                                          |

Because LaraPaper runs on the host network, its plugin fetches are host egress: a polling plugin whose URL is not behind the proxies needs a rule in `firewall/configure`.

The whole table, address sets included, is replaced in a single `nft -f` transaction: a refresh never makes firewalld reload, and a ruleset that fails to load leaves the previous one in place. firewalld keeps the host's base zones and never sees this table.

Two timers keep it current:

- `trmnl-egress-refresh.timer` (30 seconds after boot, then every 10 minutes) rebuilds the table's address sets for destinations without a stable address: names resolved from DNS (a name that does not resolve keeps its last good addresses), plus GitHub's and Cloudflare's published ranges (`firewall/github-egress-ranges` and `firewall/cloudflare-egress-ranges`). It only loads the table when it differs from the loaded one.
- `trmnl-firewall-sync.timer` (every 15 minutes) pulls the checkout and re-runs `firewall/configure` when anything under `firewall/` changed since the commit it last applied. It skips a run while `update` holds its lock, since that run applies the firewall itself. Container and compose changes are applied by `trmnl-update.timer` (see [Scheduled updates](#scheduled-updates)).

The `Repo: Update egress ranges` workflow regenerates the two range files daily and commits any change to main, refusing a list that has shrunk by more than a fifth.

`TRMNL_FIREWALL_ENFORCE` in `.env` is the only switch. Unset or anything other than `true` is observation mode: every rule is in place, but traffic that matches none of them still flows and is logged with the prefix `trm-egress-unmatched:` or `trm-egress-docker-unmatched:` (rate-limited to 30 a minute). Run in observation mode for at least a week (the device model check is weekly) and check the journal for anything legitimate that is not covered:

```sh
sudo journalctl -k --since -7d | grep -E 'trm-egress(-docker)?-unmatched'
```

then set `TRMNL_FIREWALL_ENFORCE=true` and run `./update`. To see the live egress rules:

```sh
sudo nft list table inet trm_egress
```

## Build Status

| Branch  | Status                                                |
|---------|-------------------------------------------------------|
| main    | [![Build: Pre-Release][pre-release-img]][pre-release] |
| release | [![Build: Release][release-img]][release]             |

## Changelog

View [changelog][changelog].

## Contributing

See [contributing guidelines][contributing].

## Security

See [security policy][security].

## Licence

This project is licensed under the [MIT Licence][licence].

[changelog]: CHANGELOG.md
[contributing]: CONTRIBUTING.md
[licence]: LICENSE
[pre-release-img]: https://github.com/credfeto/cs-template/actions/workflows/build-and-publish-pre-release.yml/badge.svg
[pre-release]: https://github.com/credfeto/cs-template/actions/workflows/build-and-publish-pre-release.yml
[release-img]: https://github.com/credfeto/cs-template/actions/workflows/build-and-publish-release.yml/badge.svg
[release]: https://github.com/credfeto/cs-template/actions/workflows/build-and-publish-release.yml
[security]: SECURITY.md
