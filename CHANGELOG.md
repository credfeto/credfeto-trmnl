# Changelog
All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

<!--
Please ADD ALL Changes to the UNRELEASED SECTION and not a specific release
-->

## [Unreleased]
### Security
- LaraPaper passkey (WebAuthn) sign-in enabled via `PASSKEYS_ENABLED` (default true) (#18)
- LaraPaper trusts the Traefik proxies, so login throttling keys on the real client IP (#16)
### Added
### Fixed
- trmnl-firewall-sync and trmnl-update share the update lock, so their pulls never race (#25)
### Changed
- Use shared commit action instead of git-auto-commit-action in update-egress-ranges workflow
- Replaced Watchtower with trmnl-update.timer, an hourly ./update at UPDATE_MINUTE (#23)
### Deprecated
### Removed
### Deployment Changes

<!--
Releases that have at least been deployed to staging, BUT NOT necessarily released to live.  Changes should be moved from [Unreleased] into here as they are merged into the appropriate release branch
-->

## [0.0.2] - 2026-12-09
### Security
- Firewall: the proxies' Servers VLAN addresses are no longer allowed; now DMZ VLAN only
- Firewall: the proxies' DMZ VLAN addresses are allowed, so proxy-01/02 can move one at a time
- Host egress firewall is one atomically loaded nftables table (`inet trm_egress`), not firewalld
- Host egress lockdown (`firewall/configure`, `trmnl-firewall-sync.timer`), observation mode first
### Added
- Daily timer assigns the latest TRMNL firmware to out-of-date devices (local download)
### Fixed
- LaraPaper logs at info, not debug: device telemetry no longer floods the journal at error level
- The egress script takes a lock and uses a unique temp file, so concurrent runs no longer fail
- `./update` re-runs itself after `git pull`, so update script changes apply on the same run
- Disabled core dumps for larapaper (`ulimits: core: 0`) so chromium crashes can't fill the disk
### Changed
- All containers use `restart: always`, so containers always come back after a reboot
- SDK - Updated DotNet SDK to 11.0.101

## [0.0.1] - 2026-11-15
### Added
- larapaper-restart.timer restarts larapaper every 6 hours, as chromium leaks memory
- LaraPaper TRMNL server stack (compose, watchtower, asset mirror, Traefik firewall rules)
- github-cli instructions: `cfwf issue view --comments` and `cfwf comment view --comment-id`
### Fixed
- larapaper has memory (1536m) and PID (256) limits, so a chromium leak can no longer OOM the host
- mirror-assets makes the asset mirror world-readable so nginx can serve it under a 027 umask
### Changed
- SDK - Updated DotNet SDK to 11.0.100

## [0.0.0] - Project created