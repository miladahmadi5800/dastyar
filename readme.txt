=== Dastyar – Smart Site Assistant ===
Contributors: miladahmadi
Tags: chatbot, live chat, ai, customer support, woocommerce
Requires at least: 6.4
Tested up to: 6.9
Requires PHP: 8.1
Stable tag: 1.3.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

A chat assistant that answers visitors from your own site content and hands the conversation to you for a live reply.

== Description ==

Dastyar reads your posts, pages, WooCommerce products, custom post types, Elementor pages and FAQ, and answers visitors from them. When a visitor wants a person, they leave a name and phone number and you reply live from the dashboard. AI answers are optional and work with any OpenAI-compatible API. The answers stay grounded in your content, and the key never reaches the browser.

* Works with any theme, RTL ready, translatable (Persian included)
* Show it on every page, or only where you place `[dastyar]` (chat box in the page) or `[dastyar_button]` (floating button on that page)
* Hidden on cart, checkout and account pages; uses your theme's font
* Reads WooCommerce prices, stock and attributes
* Ready answers with keywords and placeholders
* Live chat hand-off with several operators, e-mail and Telegram alerts
* WhatsApp, Telegram, Bale, Eitaa, Rubika, Instagram, phone and e-mail for each operator
* No jQuery, one small deferred script, page-cache friendly
* Encrypted secrets, rate limits, daily AI cap, clean uninstall

= External services =

If you enable **AI answers**, the visitor's question, recent messages and the matching parts of your public site content are sent to the API endpoint you configure (by default OpenAI: https://openai.com/policies/terms-of-use, https://openai.com/policies/privacy-policy). Nothing is sent while AI is off.

If you add a **Telegram bot token** and chat ID, new-conversation alerts (visitor name, phone, message and an admin link) are sent through the Telegram Bot API: https://telegram.org/tos, https://telegram.org/privacy.

== Installation ==

1. Upload the plugin and activate it.
2. Go to Dastyar → Settings and fill in Business information.
3. Optional: add `define( 'DASTYAR_AI_KEY', 'YOUR_API_KEY_HERE' );` to wp-config.php and enable AI answers.

== Frequently Asked Questions ==

= Does it work without AI? =
Yes. It answers from your ready answers and the most relevant sentence of your pages, with links.

= Will it show private content? =
No. Only published, non-password-protected content of public post types is read. You can exclude IDs too.

= How do I show it on one page only? =
Untick "Show the chat button on all pages automatically" and put `[dastyar]` (a chat box in the page) or `[dastyar_button]` (the floating button) on that page.

= Does it work with page caching? =
Yes. Answers are fetched from the REST API and the page only contains a small config.

== Screenshots ==

1. The assistant answering from site content and handing off to a person.

== Changelog ==

= 1.3.0 =
* Operators with their own messengers (WhatsApp, Telegram, Bale, Eitaa, Rubika, Instagram, phone, e-mail).
* Lists your services or products when visitors ask for them.
* Inbox filters, sound alerts and an admin-bar counter; operator names on replies.
* Suggested questions always available; more visible chat button.

= 1.2.0 =
* Simpler shortcodes: [dastyar] for a chat box in the page, [dastyar_button] for the floating button on one page.

= 1.1.0 =
* [dastyar] shortcode (inline box, custom height, floating on one page) and an "every page" switch.
* Hidden on cart, checkout and account pages.
* Extra fields: read any custom field by name, including private and list fields.
* Cleaner widget flow and inbox fixes.

= 1.0.0 =
* First release.
