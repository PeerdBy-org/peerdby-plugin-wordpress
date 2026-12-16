# Changelog

All notable changes to the Peerdby plugin for WordPress are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and this project adheres to
[Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [0.1.4](https://github.com/PeerdBy-org/peerdby-plugin-wordpress/compare/v0.1.3...v0.1.4) - 2026-12-16

### Fixed

- Send the icon and banner to the WordPress.org page
- Show the certification again after more than 24 hours without reaching Peerdby
- Keep the verification address intact in the badge script tag
- Refuse to save the settings without any content type
## [0.1.3](https://github.com/PeerdBy-org/peerdby-plugin-wordpress/compare/v0.1.2...v0.1.3) - 2026-12-13

### Added

- Show the Peerdby logo on the plugin's blocks and settings page
## [0.1.2](https://github.com/PeerdBy-org/peerdby-plugin-wordpress/compare/v0.1.1...v0.1.2) - 2026-12-12

### Added

- Support WordPress 7.2
## [0.1.1](https://github.com/PeerdBy-org/peerdby-plugin-wordpress/compare/v0.1.0...v0.1.1) - 2026-12-01

### Fixed

- Translations come from translate.wordpress.org: the plugin no longer ships nor loads its own.

### Security

- A code block of the Markdown version can no longer end before its text does.

## [0.1.0](https://github.com/PeerdBy-org/peerdby-plugin-wordpress/releases/tag/v0.1.0) - 2026-12-01

### Added

- Link a post or a page to its Peerdby certificate from the Peerdby box, in the block editor and in the classic editor: enter the certificate identifier, or paste its verification link.
- Badge of the reviewing expert, chosen page by page: an expert card, a pill that unfolds the card, or a simple pill. Its script is shipped with the plugin.
- Certification details under the badge, in a folded block that readers can unfold and that robots and AI tools read in the page. The expert is named by first and last name.
- One placement for the badge and its details: the Peerdby badge block, the `[peerdby_badge]` shortcode, or the end of the content by default. The Peerdby box places the block in one click, and the block editor shows the details as the published page will.
- Structured data (JSON-LD) from Peerdby, and `X-PeerdBy-*` HTTP headers, on certified pages.
- The page described by Yoast SEO, Rank Math or All in One SEO names its reviewer and its certification, without any existing value being changed.
- Optional Markdown version of each linked page, at its address followed by `.md`.
- The pieces follow the certificate: shown while it is certified or awaiting attachment, removed when it is suspended or revoked, attached to another address, or could not be read for 24 hours.
- State of the certificate and last check of the page in the editor, and warnings in the WordPress administration when a check fails or a certificate is suspended or revoked.
- Linked pages leave the cache of the main caching plugins when what they show changes.
- Site settings for the content types, the default position and the Markdown version; suggested text for the privacy policy; French translation.
