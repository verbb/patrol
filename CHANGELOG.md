# Changelog

## Unreleased

### Fixed
- Fixed code that’s deprecated in PHP 8.4 and later.

## 6.1.0 - 2026-11-29

### Added
- Added the `patrol/authorized-ips/list`, `patrol/authorized-ips/remove` and `patrol/authorized-ips/clear` console commands to manage IP addresses authorized through an access token. ([#24](https://github.com/verbb/patrol/issues/24))

### Changed
- IP addresses authorized through an access token are now stored in the database and checked alongside `maintenanceModeAuthorizedIps`, instead of being added to plugin settings. ([#24](https://github.com/verbb/patrol/issues/24))

### Fixed
- Fixed access tokens causing an error on environments where `allowAdminChanges` is disabled. ([#24](https://github.com/verbb/patrol/issues/24))
- Fixed access tokens not authorizing an IP address when `maintenanceModeAuthorizedIps` is set in `config/patrol.php`, and copying other `config/patrol.php` settings into project config. ([#24](https://github.com/verbb/patrol/issues/24))

## 6.0.8 - 2026-11-01

### Fixed
- Fixed dynamic values such as `{cpTrigger}` and `{siteUrl}` not being parsed in SSL routing settings, which caused a `/{cpTrigger}` restricted URL to force SSL across the whole site.

## 6.0.7 - 2026-10-07

### Changed
- Require Verbb Base 3.0.20 or later so shared control-panel layouts use the current asset bundle namespace. ([verbb-base#3](https://github.com/verbb/verbb-base/issues/3))

## 6.0.6 - 2026-10-05

### Fixed
- Fixed a moderate-severity HTTPS enforcement bypass vulnerability.
- Fixed a low-severity credential exposure vulnerability.

## 6.0.5 - 2026-10-02

### Changed
- Updated the required version of `verbb/base` to 3.0.19.

### Fixed
- Fixed a moderate-severity authorization bypass vulnerability.
- Fixed a low-severity open redirect vulnerability.
- Fixed a low-severity hard-coded credential vulnerability.

## 6.0.4 - 2026-09-30

### Changed
- Route plugin settings through the plugin’s authorized settings controller.

### Fixed
- Fixed a high-severity access control vulnerability.

## 6.0.3 - 2026-09-14

### Changed
- Updated documentation for clearer, more consistent guidance.

## 6.0.2 - 2026-09-13

### Changed
- Normalize plugin settings.

## 6.0.1 - 2025-07-18

### Changed
- Update English translations.
- Update non-English translations.

## 6.0.0 - 2024-05-13

### Changed
- Now requires PHP `8.2.0+`.
- Now requires Craft `5.0.0+`.

## 5.0.3 - 2025-07-18

### Changed
- Update non-English translations.
- Update English translations.

## 5.0.2 - 2023-05-27

### Changed
- Only admins are now allowed to access plugin settings.

### Fixed
- Fix a warning being thrown - `Element query executed before Craft is fully initialized`.

## 5.0.1 - 2022-08-01

### Fixed
- Fix an error with permissions definitions.

## 5.0.0 - 2022-07-26

### Changed
- Now requires PHP `8.0.2+`.
- Now requires Craft `4.0.0+`.
- Renamed `verbb\patrol\models\SettingsModel` to `verbb\patrol\models\Settings`.
- Renamed `verbb\patrol\services\PatrolService` to `verbb\patrol\services\Service`.

## 4.0.1 - 2022-07-26

### Fixed
- Fix incorrect return value when detecting requested IP address.

## 4.0.0 - 2022-07-26

> {note} The plugin’s package name has changed to `verbb/patrol`. Patrol will need be updated to 4.0 from a terminal, by running `composer require verbb/patrol && composer remove selvinortiz/patrol`.

### Changed
- Migration to `verbb/patrol`.
- Now requires Craft 3.7+.

## 3.1.3 - 2019-12-19

### Fixed
- Fixed issue [#16] where `sslRoutingBaseUrl` was causing issue when set to `empty` or `/`

[#16]: https://github.com/selvinortiz/craft-plugin-patrol/issues/16

## 3.1.2 - 2019-11-23

### Fixed
- Fixed issue [#12] where the requesting IP could not be determined if behind some proxies
- Fixed critical issue where Patrol would explode on sites without a proper `baseUrl` set

[#12]: https://github.com/selvinortiz/craft-plugin-patrol/issues/12

## Updated
- Updated default value of baseUrl to `app.request.hostInfo`
- Updated documentation for baseUrl

> {note} Thank you, Simon Davies and Chris Rowe for your feedback and PRs

## 3.1.1 - 2019-08-25

### Fixed
- Fixed typo in previous CHANGELOG entry
- Fixed an issue with plugin store versioning (maybe)

### Updated
- Updated composer dependencies

## 3.1.0 - 2019-08-22

### Added
- Added the ability to configure the `redirect status code`
- Added the ability to enforce a primary domain
- Added the ability to use **access tokens** for dynamic IP whitelisting
- Added the ability to send a custom HTTP response if no `offline` template is set

### Fixed
- Fixed an issue with improperly registered user permission for Patrol

### Updated
- Updated config settings and APIs to align with Craft

## 3.0.2 - 2017-04-01

### Changed
- Compatibility with newer Craft 3 versions

## 3.0.1 - 2017-02-03

### Fixed
- Fixed an issue where SSL Routing was forced by default

### Changed
- Updated file based settings support

## 3.0.0 - 2017-02-02

- Initial (beta) release for Craft 3
