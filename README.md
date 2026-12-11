# Dastyar – Smart Site Assistant for WordPress

[![CI](https://github.com/miladahmadi5800/dastyar/actions/workflows/ci.yml/badge.svg)](https://github.com/miladahmadi5800/dastyar/actions/workflows/ci.yml)
![WordPress 6.4+](https://img.shields.io/badge/WordPress-6.4%2B-21759b)
![PHP 8.1+](https://img.shields.io/badge/PHP-8.1%2B-777bb4)
![License GPL-2.0-or-later](https://img.shields.io/badge/license-GPL--2.0--or--later-blue)

**[فارسی](#فارسی)** · English

Dastyar (Persian for *assistant*) is a chat assistant for any WordPress site. It **reads your own content** (posts, pages, WooCommerce products, any custom post type, Elementor pages, your FAQ) and answers visitors from it. When a visitor wants a real person, it **hands the conversation to you**, and you reply live from the WordPress dashboard.

AI is optional. Without it, Dastyar answers from ready answers and the most relevant sentence of your pages. With any OpenAI-compatible API it writes natural answers, based **only** on your site content.

![Dastyar on desktop](docs/screenshot-desktop.png)

## Features

- **Works on any site and any theme.** Install, activate, done. The widget is RTL-aware and fully translatable (Persian included).
- **Knows your site.** It indexes every public post type: titles, content, excerpts, Elementor text, categories and tags, WooCommerce price, stock, SKU and attributes, and optionally public custom fields. The index updates when you save content, and a full rebuild runs in the background.
- **Answers in this order:** wants a person → ready answers (FAQ with keywords) → AI with your content as context (optional) → best matching sentence plus links (with product prices) → offer a person.
- **Live hand-off.** The visitor leaves a name and phone number, you get an e-mail (and optionally a Telegram alert), and you reply from **Dastyar → Conversations**. The reply appears in the visitor's widget. If nobody answers within *n* minutes, WhatsApp, Telegram, phone and contact-page links are shown.
- **Lean.** No jQuery and no libraries. One small deferred script and one stylesheet. Nothing is printed into the page except a small config object, so it works behind full-page caches.
- **Secure by default.**
  - The API key never reaches the browser. It is read from an environment variable or `wp-config.php`, or stored encrypted (libsodium).
  - Every REST route has a permission callback. Visitor conversations are protected by a secret token that is stored only as a hash.
  - Rate limits apply per IP, plus a daily AI cap, a honeypot and a time check.
- **Clean uninstall.** Tables, options, transients and cron jobs are removed, unless you choose to keep the data.

## Requirements

- WordPress 6.4 or later
- PHP 8.1 or later, with the `sodium` extension (bundled with PHP)
- WooCommerce is optional and supported, including HPOS

## Installation

1. Download `dastyar.zip` from the [latest release](https://github.com/miladahmadi5800/dastyar/releases/latest).
2. In WordPress, go to **Plugins → Add New → Upload Plugin**, choose the zip and activate it.
3. Open **Dastyar → Settings**. Fill in *Business information*, review *Ready answers*, and set up *Talk to a person*.
4. On the **Knowledge** tab, use the *Try it* box to see how a question will be answered.

### AI (optional)

Add the key to `wp-config.php`. This is recommended because the key then never touches the database:

```php
define( 'DASTYAR_AI_KEY', 'YOUR_API_KEY_HERE' );
```

You can also set it as the environment variable `DASTYAR_AI_KEY`, or paste it on the **AI** tab, where it is saved encrypted. Then enable *AI answers*, and set the endpoint and model. Any OpenAI-compatible `chat/completions` API works, for example OpenAI, OpenRouter, Groq or a self-hosted gateway. A daily cap protects your bill.

The Telegram alert token works the same way, using `DASTYAR_TELEGRAM_TOKEN`.

## For developers

Dastyar is built to be extended through filters:

| Hook | Use |
|---|---|
| `dastyar_document` | Add or change what is read from a post, e.g. a price stored in private meta |
| `dastyar_index_post` | Exclude posts from the index |
| `dastyar_post_types` | Change the post types that are read |
| `dastyar_answer` | Change an answer before it is sent |
| `dastyar_placeholders` | Add placeholders for ready answers |
| `dastyar_ai_messages` | Change the messages sent to the AI |
| `dastyar_widget_config` | Change the widget config (never add secrets) |
| `dastyar_show_widget` | Hide the widget on certain requests |
| `dastyar_capability` | Change who can read and answer conversations (default `edit_others_posts`) |

The example below makes a theme's service price searchable:

```php
add_filter( 'dastyar_document', function ( array $doc, WP_Post $post ): array {
	if ( 'service' === $post->post_type ) {
		$price = get_post_meta( $post->ID, '_price', true );
		if ( $price ) {
			$doc['meta'] .= "\n" . __( 'Price', 'dastyar' ) . ': ' . $price;
		}
	}
	return $doc;
}, 10, 2 );
```

More details are in [docs/hooks.md](docs/hooks.md) and [docs/rest-api.md](docs/rest-api.md).

### Building

The readable source is in `assets/src`. The production build writes minified files to `assets/dist`. The plugin uses `dist` when it exists and falls back to `src` otherwise.

```bash
npm run build      # minify JS + CSS with esbuild
npm run zip        # build + create dastyar.zip for distribution
composer install && composer lint   # PHP_CodeSniffer (WordPress standard)
```

Pushing a tag `v*` builds the zip and attaches it to a GitHub release.

## Privacy

Dastyar keeps the name, phone number and messages of visitors who ask to talk to a person in your own database. When AI is enabled, the visitor's question and the matching parts of **your public content** are sent to the AI service you configured. Mention this in your privacy policy.

## License

GPL-2.0-or-later © [Milad Ahmadi](https://miladahmadi.ir)

---

<div dir="rtl">

## فارسی

**دستیار** یک چت‌بات برای هر سایت وردپرسی است. **همه محتوای سایت** را می‌خواند، یعنی نوشته‌ها، برگه‌ها، محصولات ووکامرس، هر نوع پست سفارشی، صفحه‌های المنتور و پاسخ‌های آماده، و از روی همان‌ها به مشتری جواب می‌دهد. هر وقت مشتری خواست با یک نفر صحبت کند، گفتگو **به شما وصل می‌شود** و از پیشخوان وردپرس به‌صورت زنده جواب می‌دهید.

![دستیار در موبایل](docs/screenshot-mobile.png)

### امکانات

- **روی هر سایت و هر قالبی نصب می‌شود.** راست‌چین است و کامل ترجمه شده.
- **سایت شما را می‌شناسد.**
  - همه انواع محتوای عمومی را می‌خواند: عنوان، متن، خلاصه، متن المنتور و دسته‌ها.
  - قیمت، موجودی و ویژگی‌های محصول ووکامرس را هم می‌خواند.
  - در صورت تمایل فیلدهای سفارشی عمومی هم خوانده می‌شوند.
  - با هر ذخیره، اطلاعاتش به‌روز می‌شود.
- **ترتیب پاسخ:** درخواست گفتگو با پشتیبان ← پاسخ‌های آماده ← هوش مصنوعی (اختیاری) ← مرتبط‌ترین جمله سایت همراه لینک و قیمت ← پیشنهاد گفتگو با پشتیبان.
- **اتصال به خود شما.**
  - مشتری نام و شماره‌اش را می‌گذارد و برای شما ایمیل (و در صورت تمایل پیام تلگرام) می‌آید.
  - از منوی **دستیار ← گفتگوها** جواب می‌دهید و پاسخ همان لحظه در چت مشتری نمایش داده می‌شود.
  - اگر تا چند دقیقه کسی جواب ندهد، لینک واتساپ، تلگرام، تلفن و صفحه تماس نشان داده می‌شود.
- **سبک و سریع.**
  - بدون jQuery و بدون هیچ کتابخانه‌ای؛ فقط یک اسکریپت کوچک defer و یک فایل CSS.
  - با کش کامل صفحه هم سازگار است.
- **امن.**
  - کلید API هیچ‌وقت به مرورگر نمی‌رسد. از wp-config یا متغیر محیطی خوانده می‌شود، یا رمزنگاری‌شده ذخیره می‌شود.
  - همه مسیرهای REST مجوز دارند.
  - گفتگوها با توکن مخفی محافظت می‌شوند.
  - برای هر IP محدودیت تعداد درخواست هست، هوش مصنوعی سقف روزانه دارد و جلوی ربات‌های اسپم گرفته می‌شود.
- **حذف تمیز.** با حذف افزونه، جدول‌ها و تنظیماتش هم پاک می‌شوند، مگر خودتان بخواهید بماند.

### نصب

1. فایل `dastyar.zip` را از [آخرین نسخه](https://github.com/miladahmadi5800/dastyar/releases/latest) دانلود کنید.
2. در وردپرس به **افزونه‌ها ← افزودن ← بارگذاری افزونه** بروید و افزونه را فعال کنید.
3. در **دستیار ← تنظیمات**:
   - «اطلاعات کسب‌وکار» را پر کنید.
   - «پاسخ‌های آماده» را بازبینی کنید.
   - بخش «گفتگو با پشتیبان» را تنظیم کنید.
4. در زبانه «دانش»، با کادر «امتحان کنید» ببینید هر سؤال چطور جواب داده می‌شود.

برای هوش مصنوعی، بهتر است کلید را در `wp-config.php` بگذارید:

```php
define( 'DASTYAR_AI_KEY', 'YOUR_API_KEY_HERE' );
```

</div>
