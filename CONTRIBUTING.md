# Contributing

Thanks for helping! Bug reports, translations and pull requests are welcome.

1. Fork and create a branch from `main`.
2. Keep changes focused. One fix or feature per pull request.
3. Edit the readable source in `assets/src`. Never edit `assets/dist` by hand, because `npm run build` creates it.
4. Before opening a PR, run:
   ```bash
   composer install && composer lint     # WordPress Coding Standards
   npm run build && npm run check        # minify + JS syntax check
   ```
5. User-facing strings use the `dastyar` text domain. After adding strings, regenerate `languages/dastyar.pot` (`wp i18n make-pot . languages/dastyar.pot`).

## Ground rules

- No new runtime dependencies (no jQuery, no frameworks) without discussion.
- Never send secrets to the browser and never commit keys. Use `YOUR_API_KEY_HERE` in examples.
- Every REST route needs a real `permission_callback`.
