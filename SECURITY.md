# Security policy

## Supported versions

Only the latest release receives security fixes.

## Reporting a vulnerability

Please **do not open a public issue**. Use GitHub's [private vulnerability reporting](https://github.com/miladahmadi5800/dastyar/security/advisories/new) instead. You will get a reply within 7 days.

## Design notes

- Secrets (`DASTYAR_AI_KEY`, `DASTYAR_TELEGRAM_TOKEN`) are read from the environment or `wp-config.php`, or stored encrypted with libsodium `secretbox`. They are never printed, localized to scripts, returned by REST or logged.
- Public REST routes are rate limited per IP. A visitor's conversation is accessible only with its random token, which is stored as an HMAC-SHA256 hash.
- All admin routes require a capability and the WordPress REST nonce.
- Input is sanitized on the way in and escaped on output. All SQL uses `$wpdb->prepare()` or `$wpdb->insert/update/delete`.
