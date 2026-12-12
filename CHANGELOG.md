# Changelog

All notable changes are documented here. The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the project uses [Semantic Versioning](https://semver.org/).

## [1.3.0] – 2026-12-12

### Added
- Operators: several support people, each with name, role, photo, a linked WordPress account and their own messengers. Visitors see who answers; linked operators get the e-mail alerts.
- Messengers: WhatsApp, Telegram, Bale, Eitaa, Rubika, Instagram, phone and e-mail, for each operator and for the business. Offered when nobody answers in time or live chat is off.
- "What services / products do you offer?" lists the items of the post type the visitor names (filter `dastyar_catalog_words`).
- Inbox: All / Open / Closed filter, a sound and a tab-title counter for new messages, operator names on replies, and a "Conversations" link with a counter in the admin bar.
- Chat button color setting; the icon picks black or white for contrast, and the button has a white ring so it stays visible on dark sites.

### Changed
- Suggested questions stay available above the input during the whole conversation, together with the "talk to a person" button.

## [1.2.0] – 2026-12-12

### Changed
- Simpler shortcodes: `[dastyar]` shows a chat box inside the page, `[dastyar_button]` shows the floating button on that page only. The `height` and `mode` attributes were removed.

## [1.1.0] – 2026-12-12

### Added
- `[dastyar]` shortcode (inline chat box, custom height, or floating button on one page) and an "every page" switch.
- Hidden on cart, checkout and account pages (WooCommerce, EDD) by default; filter `dastyar_is_shop_flow`.
- *Extra fields* setting: read any custom field by name (also private theme fields such as `_price`), including repeater lists.

### Changed
- Suggested questions disappear after the first question.
- Answers show the page facts that match the question (e.g. delivery time).

### Fixed
- Inbox: list bullets, thread scrolls to the latest message, localized unread counts.

## [1.0.0] – 2026-12-11

### Added
- Chat widget, vanilla JS, RTL-aware, accessible, mobile full-screen.
- Content index of all public post types, including Elementor text, taxonomy terms, WooCommerce price/stock/SKU/attributes and optional public custom fields; auto-update on save, background rebuild.
- Answer pipeline: person request → ready answers → optional AI (any OpenAI-compatible API) → best sentence + links → person offer.
- Live hand-off with inbox, e-mail and Telegram alerts, WhatsApp/Telegram/phone/contact fallbacks.
- Encrypted secret storage (libsodium), env/constant support, rate limits, daily AI cap, honeypot.
- Persian (fa_IR) translation.

[1.3.0]: https://github.com/miladahmadi5800/dastyar/releases/tag/v1.3.0
[1.2.0]: https://github.com/miladahmadi5800/dastyar/releases/tag/v1.2.0
[1.1.0]: https://github.com/miladahmadi5800/dastyar/releases/tag/v1.1.0
[1.0.0]: https://github.com/miladahmadi5800/dastyar/releases/tag/v1.0.0
