# Changelog

All notable changes to this project are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/).
Only final releases are listed; `-rc.N` pre-releases fold into their final version.

## [0.6.0](https://github.com/msaifmfz/iianka/compare/v0.5.8...v0.6.0) - 2026-12-08

### Added

- Add quotation creation, saving, and Japanese quotation and itemized PDF previews/downloads ([#96](https://github.com/msaifmfz/iianka/issues/96))
- Snapshot and migrate automatically during activation (opt-in) ([#108](https://github.com/msaifmfz/iianka/issues/108))
- Add quotation PDF previews and company seal ([#115](https://github.com/msaifmfz/iianka/issues/115))
- Deactivate company user accounts without deleting records ([#116](https://github.com/msaifmfz/iianka/issues/116))
- Add internal unit costs to quotations ([#118](https://github.com/msaifmfz/iianka/issues/118))
- Keep quotation totals in view while scrolling and show internal pricing as profit ([#123](https://github.com/msaifmfz/iianka/issues/123))

### Changed

- Refresh PHP and JavaScript dependencies and pin Devbox PHP 8.5 ([#97](https://github.com/msaifmfz/iianka/issues/97))
- Upgrade ESLint 10, Babel 8, TypeScript 7, Lexical 0.53, and the Laravel Passkeys browser client 0.4 ([#98](https://github.com/msaifmfz/iianka/issues/98))
- Add restic backups to Cloudflare R2 with restore runbook ([#107](https://github.com/msaifmfz/iianka/issues/107))
- Add no-op migration to verify automatic deploy migration ([#109](https://github.com/msaifmfz/iianka/issues/109))

### Fixed

- Preserve search-result scroll position when returning from the calendar and prevent interrupted navigation ([#98](https://github.com/msaifmfz/iianka/issues/98))
- Prevent Safari stock-picker ResizeObserver errors ([#98](https://github.com/msaifmfz/iianka/issues/98))
- Update Symfony MIME to resolve CVE-2026-45070 ([#94](https://github.com/msaifmfz/iianka/issues/94))
- Repair production PDF previews and CRM geocoding results ([#100](https://github.com/msaifmfz/iianka/issues/100))
- Disable unused Inertia SSR and deploy builds ([#103](https://github.com/msaifmfz/iianka/issues/103))
- Harden artifact deploy launcher and recovery ([#104](https://github.com/msaifmfz/iianka/issues/104))
- Start workers through a current-resolving entrypoint ([#105](https://github.com/msaifmfz/iianka/issues/105))
- Create app files without world access (umask 0027) ([#106](https://github.com/msaifmfz/iianka/issues/106))
- Start pre-migration snapshot without nested --pipe ([#110](https://github.com/msaifmfz/iianka/issues/110))
- Update Composer dependencies with security advisories ([#114](https://github.com/msaifmfz/iianka/issues/114))
- Restart quotation numbering by issue date ([#113](https://github.com/msaifmfz/iianka/issues/113))
- Patch passkey dependency security advisories ([#119](https://github.com/msaifmfz/iianka/issues/119))
- Patch dev npm dependencies with security advisories ([#122](https://github.com/msaifmfz/iianka/issues/122))

## [0.5.8](https://github.com/msaifmfz/iianka/compare/v0.5.7...v0.5.8) - 2026-12-08

### Security

- Update Laravel, Symfony and passkey dependencies with security advisories

## [0.5.7](https://github.com/msaifmfz/iianka/compare/v0.5.6...v0.5.7) - 2026-12-01

### Fixed

- Hide deactivated staff outside linked records

## [0.5.6](https://github.com/msaifmfz/iianka/compare/v0.5.4...v0.5.6) - 2026-11-30

### Added

- Deactivate company user accounts without deleting records

## [0.5.4](https://github.com/msaifmfz/iianka/compare/v0.5.3...v0.5.4) - 2026-10-22

### Added

- Download attendance period as Excel ([#92](https://github.com/msaifmfz/iianka/issues/92))

## [0.5.3](https://github.com/msaifmfz/iianka/compare/v0.5.2...v0.5.3) - 2026-10-18

### Added

- Color history-less CRM pins by place registrant ([#87](https://github.com/msaifmfz/iianka/issues/87))
- Legend and staff filter include history-less pin registrants ([#90](https://github.com/msaifmfz/iianka/issues/90))

### Changed

- Bump shell-quote to 1.12.0 for GHSA-pqg4-j6r4-53mv ([#88](https://github.com/msaifmfz/iianka/issues/88))
- Update composer + npm deps ([#89](https://github.com/msaifmfz/iianka/issues/89))

## [0.5.2](https://github.com/msaifmfz/iianka/compare/v0.5.1...v0.5.2) - 2026-10-03

### Changed

- Update composer + npm deps ([#71](https://github.com/msaifmfz/iianka/issues/71))
- Pin node 22 via volta ([#75](https://github.com/msaifmfz/iianka/issues/75))
- Add @inertiajs/core as direct dep ([#77](https://github.com/msaifmfz/iianka/issues/77))
- Name npm package, drop pnpm hoist config ([#78](https://github.com/msaifmfz/iianka/issues/78))
- Symlink AGENTS.md to CLAUDE.md ([#80](https://github.com/msaifmfz/iianka/issues/80))

### Fixed

- Report geocode provider outages instead of "address not found" ([#74](https://github.com/msaifmfz/iianka/issues/74))
- Point cleaning duty breadcrumbs at 掃除当番設定 ([#76](https://github.com/msaifmfz/iianka/issues/76))
- Stop client header name wrapping per character on mobile ([#82](https://github.com/msaifmfz/iianka/issues/82))

## [0.5.1](https://github.com/msaifmfz/iianka/compare/v0.5.0...v0.5.1) - 2026-10-01

### Added

- Create clients and first pins from the CRM map ([#69](https://github.com/msaifmfz/iianka/issues/69))

### Fixed

- Update CommonMark to resolve security advisories

## [0.5.0](https://github.com/msaifmfz/iianka/compare/v0.4.11...v0.5.0) - 2026-09-20

### Added

- Add CRM clients, places and interactive client map ([#62](https://github.com/msaifmfz/iianka/issues/62))
- Add client map and client list to menu ([#63](https://github.com/msaifmfz/iianka/issues/63))
- Allow document uploads in CRM visits and client-level ([#65](https://github.com/msaifmfz/iianka/issues/65))
- Add staff-oriented CRM map ([#66](https://github.com/msaifmfz/iianka/issues/66))

## [0.4.11](https://github.com/msaifmfz/iianka/compare/v0.4.10...v0.4.11) - 2026-09-13

### Added

- Show voucher status on schedule search cards ([#52](https://github.com/msaifmfz/iianka/issues/52))

### Fixed

- Resolve npm audit vulnerabilities in browserslist deps ([#54](https://github.com/msaifmfz/iianka/issues/54))
- Dedupe SiteGuideFile factory names to stop flaky UNIQUE violations ([#56](https://github.com/msaifmfz/iianka/issues/56))

## [0.4.10](https://github.com/msaifmfz/iianka/compare/v0.4.9...v0.4.10) - 2026-08-30

### Fixed

- Correct early attendance status to early-out

## [0.4.9](https://github.com/msaifmfz/iianka/compare/v0.4.8...v0.4.9) - 2026-08-29

### Added

- Add early-out attendance status

## [0.4.8](https://github.com/msaifmfz/iianka/compare/v0.4.7...v0.4.8) - 2026-08-03

### Added

- From reception can create construction/business schedule
- Add search and link to site uploads

### Changed

- Change branding

## [0.4.7](https://github.com/msaifmfz/iianka/compare/v0.4.6...v0.4.7) - 2026-08-03

### Changed

- Added .nvmrc

## [0.4.6](https://github.com/msaifmfz/iianka/compare/v0.4.5...v0.4.6) - 2026-08-03

### Changed

- Update patch

## [0.4.5](https://github.com/msaifmfz/iianka/compare/v0.4.4...v0.4.5) - 2026-08-03

### Changed

- Update patch

## [0.4.4](https://github.com/msaifmfz/iianka/compare/v0.4.3...v0.4.4) - 2026-08-03

### Added

- Show construction schedule for stock usage

### Fixed

- Changelog script

## [0.4.3](https://github.com/msaifmfz/iianka/compare/v0.4.3...v0.4.3) - 2026-08-03

## [0.4.2](https://github.com/msaifmfz/iianka/compare/v0.4.1...v0.4.2) - 2026-07-31

### Added

- Stock ordering and capturing hardening

## [0.4.1](https://github.com/msaifmfz/iianka/compare/v0.4.0...v0.4.1) - 2026-07-31

### Changed

- Changelog

### Added

- Stock ordering and capturing hardening

### Fixed

- Update patch and fix for update

## [0.4.0](https://github.com/msaifmfz/iianka/compare/v0.3.0...v0.4.0) - 2026-07-31

### Added

- SAST tooling - larastan, typed eslint, lefthook hooks, enforced CI
- SAST follow-ups - phpstan on tests/, casts() inference, baseline ratchet
- Stock management - catalog, term purchases, schedule-driven usage
- Slash stock picker triggers mid-word, no leading space needed
- Changelog mechanism with git-cliff + release-tag CI guard

### Changed

- Remove dead code, consolidate shared frontend utils
- Shared UI primitives - pagination, confirm dialogs, type descriptors
- Dedupe schedule forms (~85% copy-paste between construction/business)
- Extract SubcontractorPicker + SiteGuideFilePicker from construction form (1765->610 lines)
- Extract calendar sidebar + scroll/floating-action hooks from construction index (1930->1138 lines)
- Extract timeline lib + useSlotDragSelection from schedule-overview (2281->1697 lines)
- Schedule-search sessionStorage layer to lib, overview shares return key
- Add reproducible devbox environment
- Rector run
- Schedule index expands cleaning-duty occurrences once, not twice
- Retire is_admin; role enum is the single source of truth
- Drop unused users.is_admin column
- Shared return-to/initial-form-values controller concern
- Extract ScheduleFormOptionsService from schedule controllers
- Extract schedule calendar building from ConstructionScheduleController
- Route role checks through shared gates (manage-content etc.)
- Fix stale selectedDate docblock + typed closures; reconcile analyzer baselines (net -120 psalm, -12 phpstan lines)
- Documentation
- Make stock text more obvious

### Fixed

- Generate wayfinder types in lint CI before type-aware eslint
- CI workflows scan setting error
- Frontend bug batch - theme sync, TZ-safe dates, search state, misc
- Malformed ?date= on schedule index 500s -> fallback to today
- Wrap multi-write store/update in DB::transaction (business/notice/cleaning-duty)
- Site guide files orphaned on disk after delete/replace
- Business schedule form leaked hidden users (picker/availability/leave records)
- Guard stock balance against decimal(12,3) overflow in both directions
- Malformed ?month= on attendance index 500s -> fallback to current period
- Admin user store could commit half-created user without role/flags
- Guide file download 500s when disk file missing -> 404, no success audit
- Reception transition audit rows written inside the transaction -> after commit
- Bound schedule availability/leave data loaded on form render (-1mo/+18mo)
- Static analysis

## [0.3.0](https://github.com/msaifmfz/iianka/compare/v0.2.0...v0.3.0) - 2026-07-16

### Added

- Static analysis and code-quality tooling — Larastan, Psalm, and type-aware ESLint — with git hooks, enforced in CI.
- Static analysis extended across the test suite, with a baseline ratchet that blocks new violations.
- Stock management: item catalog, term purchases, and schedule-driven usage tracking.
- Stock picker triggers mid-word, without requiring a leading space.
- Project changelog, generated from commit history and enforced by CI at release time.

### Fixed

- Wayfinder types are now generated before type-aware ESLint runs in CI.
- Corrected the code-scanning configuration in the CI workflows.
