# Changelog

All notable changes to this project will be documented in this file.

## [Unreleased]

### Planned

- Optional `iptools_config.php` for per-tool settings, never overwritten by
  releases, so upgrades become a straight file replacement (config currently
  lives at the top of each tool file and must be re-applied after upgrading).

## 0.1.9 - 2026-12-25

### Security

- Cap how many of the shared WHOIS, nslookup, ping and traceroute slots one
  client can hold at once (`$maxPerClient`, default 3 of 8), so a single
  visitor can't keep everyone else out. IPv6 clients are counted per /64, as
  in the rate limiter.

### Tests

- Cover the per-client cap in the slot helper and in all four tools.

### Upgrading

- Back up and reapply per-tool settings; the four tools gain `$maxPerClient`.
- Behind a reverse proxy, restore the real client IP into `REMOTE_ADDR`.
  Otherwise all visitors count as one client and share the three slots. Set
  `$maxPerClient = 0` to turn the cap off.
- No database migration or new PHP requirement.

## 0.1.8 - 2026-11-26

### Security

- Refuse unsafe existing runtime directories and state files instead of falling
  back or changing their permissions. Forwarded HTTPS headers now require
  explicit trusted-proxy opt-in; direct backend HTTPS still works.
- Tighten diagnostic target validation and MTR admission, with three requests
  per minute per client alongside its hourly and concurrent-run limits.
- Bound captured diagnostic and MTR polling output to 512 KiB; use consistent
  UTF-8-safe output escaping across the tools.

### Fixed

- Slow diagnostics release the session lock so other tabs remain usable.
- MTR launch and polling share scratch storage and deadlines; polling recovers
  from transient failures without overlapping requests and stops at completion
  or its deadline. Expired or failed runs release their reservations safely.
- Fix IPv4 mask and edge-prefix calculations, IPv6 traceroute command selection,
  embedded-IPv4 IPv6 input and exact large subnet counts. Missing GMP now shows
  a useful message; ULA generation works without GMP.
- Include the shared MTR runtime helper in release archives and align the
  footer, website and GitHub asset download link with release 0.1.8.

### Tests

- `php tests/run.php` now passes on a fresh checkout. It creates `tmp/` and
  `logs/` for the run when they are missing and removes them afterwards. Before
  this, it only passed in a working copy where an earlier run had left them
  behind.

- Expand runtime ownership, permissions, proxy-cookie, diagnostic, calculator
  and MTR lifecycle regressions, plus deterministic JavaScript polling scenarios.

### Upgrading

- Back up and reapply per-tool settings. Follow README's ownership and permission
  migration for retained runtime state and logs; fallback is only for absent
  suite tmp/, not unsafe or unwritable existing storage.
- Use backend HTTPS or explicitly enable IPTOOLS_TRUST_PROXY only behind a
  trusted proxy that overwrites inbound forwarding headers.
- Move local MTR scratch-directory and timeout overrides to IPTOOLS_MTR_TEMP_DIR
  and IPTOOLS_MTR_TIMEOUT before both endpoints load, or edit their shared
  defaults in mtr_runtime.php. Reload in-flight MTR pages after upgrading and
  account for the new three-per-minute burst limit.
- No database migration or new PHP requirement. The IPTOOLSSESSID cookie name
  is unchanged from 0.1.7; this release does not force a new sign-in or session
  reset. Reload open forms if their existing CSRF token has expired.

## [0.1.7] - 11-18-2026

### Security

- WHOIS, nslookup, ping and traceroute share eight in-flight probe slots and
  enforce five requests per minute per client alongside existing hourly limits.
- Harden rate-limit state recovery, private state permissions and failure logging.
  Shared probe admission fails closed and locks are released when workers exit.
- Reject non-string form inputs and additional special-purpose IPv6 targets,
  while retaining public embedded IPv4 support.
- Isolate sessions with IPTOOLSSESSID; support Secure cookies behind TLS proxies.
- Restrict documented sudo arguments to numeric targets with sudo 1.9.10+.

### Fixed

- Show both usable addresses for IPv4 /31 networks; /32 remains N/A.
- Normalize ULA addresses consistently and update the website and analytics.
- Normalize checkout line endings and release archive permissions.

### Tests

- Extend state, slot, input, IP, session and poller ownership regressions.
- Assert fixture seeding before ownership checks and guard router path-info.

### Upgrading

- A writable shared tmp/ is recommended for shell-tool state, not required by
  the new helpers: they fall back to the system temporary directory. MTR still
  requires its writable tmp/ directory.
- Reload open forms and in-flight MTR pages after the cookie name change.
- Replace old sudoers rules with the anchored numeric-address rule in README;
  older sudo installations should use mtr-packet cap_net_raw+ep without sudo mode.
- Reapply local tool edits after extracting. WHOIS, nslookup, ping and traceroute
  add/reset $maxConcurrent (8), $burstRequests (5) and $burstWindow (60 seconds).
  Keep the shared cap consistent. There are no database migrations.

## [0.1.6] - 10-23-2026

### Fixed

- Release 0.1.5 incorrectly displayed v0.1.4 in its footer; the footer now
  correctly displays v0.1.6.

### Tests

- Added a version-drift regression check that compares the rendered footer
  with the release builder's version.

## [0.1.5] - 10-22-2026

### Security

- Restricted web access to test tooling in source checkouts and documented
  required web-server protections. Release archives already exclude `tests/`.

## [0.1.4] - 10-04-2026

### Security

- MTR runs now use unique output files and lock-protected active-run
  reservations. Slot accounting fails closed and no longer depends on output
  size, including for concurrent requests from one browser session.
- The MTR poller now uses the shared hardened session setup, including strict
  mode and consistent Secure, HttpOnly, and SameSite cookie attributes.

### Fixed

- MTR polling remains attached to the run that opened the results page and
  reliably handles completion, launch failure, and timeout cleanup.

### Tests

- Added dependency-free regression coverage for MTR concurrency, output
  isolation, reservation failures, lifecycle cleanup, and poller-first cookies.

## [0.1.3] - 09-16-2026

### Security

- SSRF guard bypass: numeric host shorthand (`127.1`, `2130706433`,
  `0x7f000001`), `/etc/hosts` names, and DNS failures were allowed through
  because the guard failed open when DNS returned nothing, while the probe
  binaries resolved those names to internal addresses. The guard
  (`iptools_resolve_target()`) now fails closed and hands ping, traceroute,
  and MTR the vetted IP instead of the name, which also closes the DNS
  rebinding window.
- The guard now also refuses CGNAT (100.64.0.0/10), benchmarking, multicast,
  Teredo, local-use NAT64, and IPv6 forms that embed a private IPv4 address
  (IPv4-mapped, NAT64 `64:ff9b::/96`, 6to4 `2002::/16`). Uses
  `FILTER_FLAG_GLOBAL_RANGE` on PHP 8.2+.
- Rate limiting counts IPv6 clients per /64, so rotating addresses no longer
  bypasses it.
- All shell commands run under `timeout`, so hung lookups can't exhaust PHP
  workers; MTR runs are capped at `$maxConcurrent` in flight.
- `mtr.php` no longer spawns `sudo mtr --version` and `whoami` on every page
  view, and only shows server paths, the web user, and sudoers hints when
  `$showDiagnostics` is enabled.
- MTR no longer requires sudo (`$mtrUseSudo`, default off); when enabled,
  the documented sudoers rule is restricted to the exact arguments used.
- MTR output files are named by a random per-session id instead of the
  session id, and `tmp/` gets a runtime deny-all `.htaccess`. The root
  `.htaccess` `RedirectMatch` now also matches web-root installs.

### Fixed

- nslookup accepts underscore names (`_dmarc`, `_domainkey`, …) and, with
  the intl extension, internationalized domain names.
- Tool output lines with invalid UTF-8 (common in whois) no longer vanish on
  PHP < 8.1, and lines too long for PCRE are shown uncolored instead of blank.
- Hostnames containing whitespace are rejected instead of silently having
  the spaces stripped.

## [0.1.2] - 07-12-2026

### Added

- Output syntax highlighting across the network tools, matching the theme:
  amber for key numbers (ping/RTT times, whois domain and expiry date),
  green for good answers (resolved records, name servers, signedDelegation,
  0% packet loss), red for failures (timeouts, unreachable, NXDOMAIN,
  packet loss, dead hops), and dim for chrome (whois field labels, hop
  numbers, table headers). Implemented server-side in
  `iptools_highlight()` (iptools_common.php); output is escaped before
  spans are injected. Colors only — no bold — so monospace column
  alignment in traceroute/MTR tables is preserved.
- The MTR live view now streams highlighted output (mtr_output.php returns
  an escaped, highlighted HTML fragment).

## [0.1.1] - 07-11-2026

### Added

- `index.php`: landing page with a dashboard of all tools.
- `subnets.php`: IPv4 + IPv6 subnet cheat sheet in the suite theme. Tables
  are generated with GMP, so all values are exact (the old hand-typed IPv6
  counts had float rounding errors). `subnets.html` now redirects here; its
  Matomo tracking scripts were dropped (the suite CSP would block them —
  whitelist your Matomo origin in `iptools_common.php` if you want them back).

### Changed

- Nav reordered: whois, nslookup, ping, trace, mtr, calc4, calc6, ula,
  cheatsheet. The `iptools://` brand now links to the landing page.
- Output panels size to their content: snug around short results, stretching
  to the full viewport for wide output (e.g. whois), with horizontal scroll
  inside the block for extreme lines.

## [0.1.0] - 07-11-2026

### Added

- `iptools_common.php`: shared security + theme layer required by every tool.
- CSRF tokens on every command-executing form.
- SSRF / internal-probe guard: ping, traceroute, and MTR refuse targets that
  are (or resolve to) private/reserved addresses. Configurable via
  `$allowPrivateTargets`.
- Security headers: `X-Frame-Options`, `X-Content-Type-Options`,
  `Referrer-Policy`, and hardened session cookies (HttpOnly, SameSite=Lax,
  Secure on HTTPS).
- Green-phosphor terminal theme with a shared nav bar across all tools.
- nslookup.php: TXT record query type.
- subnetcalc.php: usable host count; rejects non-contiguous subnet masks.
- traceroute.php: hop count capped (`$maxHops`) so runs can't hang.

### Fixed

- Content Security Policy was never actually delivered: the full license
  block emitted output before `header()`, and PHP drops multi-line header
  values. CSP is now a single-line, nonce-based policy sent before any
  output, with `unsafe-inline` removed entirely.
- Rate limiting was session-based and could be bypassed by discarding the
  session cookie. It is now file-based and keyed by client IP.
- Query logs were written into the web root as world-readable `.txt` files.
  They now go to a `logs/` directory with an Apache deny-all `.htaccess`.
- ping.php: broken IPv6 regex replaced with `filter_var` validation; IPv6
  targets now use `ping -6` on Linux.
- subnetcalc.php: `/0` prefix produced an invalid mask (undefined shift).
- mtr.php / mtr_output.php: session id sanitized before use in file paths.
- nslookup.php: failed IPv6 PTR conversion no longer falls through to an
  undefined-variable command build.

### Changed

- Full 22-line MIT license block in every source file replaced with a
  two-line pointer to LICENSE.txt (the canonical license text).
- Duplicated validation, rate limiting, logging, and CSS consolidated into
  `iptools_common.php`.

## [0.0.5] - 01-30-2024

### Added

- Initial public pre-release.

## [0.0.6] - 07-27-2024

### nslookup.php

- Added configurable to set DNS server for queries.

## [0.0.8] - 10-25-2024

### nslookup.php
### ping.php
### subnetcalc-ipv6.php
### subnetcalc.php
### traceroute.php
### whois.php

- UI improvements.

- Added security features:
* Content Security Policy for mitigating risks like Cross-Site Scripting (XSS).
* Rate Limiting options.
* Optional Logging of queries to a logfile for auditing.
