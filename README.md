# دستیار؛ چت‌بات هوشمند برای وردپرس

[![CI](https://github.com/miladahmadi5800/dastyar/actions/workflows/ci.yml/badge.svg)](https://github.com/miladahmadi5800/dastyar/actions/workflows/ci.yml)
![WordPress 6.4+](https://img.shields.io/badge/WordPress-6.4%2B-21759b)
![PHP 8.1+](https://img.shields.io/badge/PHP-8.1%2B-777bb4)
![License GPL-2.0-or-later](https://img.shields.io/badge/license-GPL--2.0--or--later-blue)

فارسی · **[English](#english)**

<div dir="rtl">

**دستیار** یک افزونه چت برای هر سایت وردپرسی است. همه محتوای سایت را می‌خواند و از روی همان به سؤال‌های مشتری جواب می‌دهد. هر وقت مشتری خواست با یک نفر صحبت کند، گفتگو را به صاحب سایت وصل می‌کند تا از پیشخوان وردپرس، زنده جوابش را بدهد.

نیازی به هوش مصنوعی ندارد. اگر بخواهید، می‌توانید هر سرویس سازگار با OpenAI را وصل کنید تا جواب‌ها طبیعی‌تر نوشته شوند؛ باز هم فقط بر اساس محتوای سایت خودتان.

![دستیار در دسکتاپ](docs/screenshot-desktop.png)

## چه کار می‌کند؟

### ۱. سایت شما را می‌شناسد
- نوشته‌ها، برگه‌ها، محصولات ووکامرس و هر نوع محتوای سفارشی (خدمات، نمونه‌کار و…) را می‌خواند.
- متن صفحه‌های ساخته‌شده با المنتور را هم می‌خواند.
- از محصولات ووکامرس قیمت، موجودی، شناسه محصول و ویژگی‌ها را برمی‌دارد.
- در صورت تمایل، فیلدهای سفارشی هم خوانده می‌شوند؛ حتی فیلدهای خصوصی قالب یا افزونه‌ها (مثل قیمت خدمت) با بخش «فیلدهای اضافه».
- با هر بار ذخیره یک مطلب، اطلاعاتش خودکار به‌روز می‌شود.
- پیش‌نویس‌ها و صفحه‌های رمزدار هرگز خوانده نمی‌شوند.

### ۲. به ترتیب درست جواب می‌دهد
1. اگر مشتری بخواهد با یک نفر صحبت کند، مستقیم به شما وصل می‌شود.
2. اگر سؤال یکی از کلیدواژه‌های «پاسخ‌های آماده» را داشته باشد، همان پاسخ را می‌دهد.
3. اگر بپرسد «چه خدماتی دارید؟» یا «چه محصولاتی دارید؟»، فهرست خدمات یا محصولات را با لینک و قیمت نشان می‌دهد.
4. اگر هوش مصنوعی روشن باشد، فقط از روی محتوای سایت جواب می‌نویسد.
5. در غیر این صورت، مرتبط‌ترین جمله سایت را همراه لینک صفحه و قیمت نشان می‌دهد.
6. اگر جوابی پیدا نکند، پیشنهاد گفتگو با پشتیبان را می‌دهد.

سؤال‌های پیشنهادی و دکمه «گفتگو با پشتیبان» در تمام طول گفتگو بالای کادر نوشتن در دسترس‌اند.

### ۳. مشتری را به خود شما و همکارانتان وصل می‌کند
- **چند اپراتور:** برای هر نفر نام، سمت، عکس و پیام‌رسان‌های خودش را تعریف می‌کنید و می‌توانید او را به یک حساب وردپرس وصل کنید. مشتری نام و عکس کسی را که جوابش را می‌دهد می‌بیند.
- **همه پیام‌رسان‌ها:** واتساپ، تلگرام، بله، ایتا، روبیکا، اینستاگرام، تلفن و ایمیل؛ هم برای هر اپراتور، هم برای خود کسب‌وکار.
- مشتری نام و شماره تماسش را وارد می‌کند.
- برای شما ایمیل می‌آید. اگر توکن ربات تلگرام بدهید، پیام تلگرام هم می‌آید.
- از منوی **دستیار ← گفتگوها** جواب می‌دهید و پاسخ همان لحظه در چت مشتری نمایش داده می‌شود.
- اگر تا چند دقیقه کسی جواب ندهد (یا گفتگوی زنده خاموش باشد)، کارت اپراتورها با دکمه پیام‌رسان‌هایشان به مشتری نشان داده می‌شود.
- **صندوق گفتگوها در پیشخوان:** فیلتر همه / باز / بسته، صدای اعلان و شمارنده روی عنوان صفحه برای پیام تازه، و لینک «گفتگوها» با شمارنده در نوار بالای وردپرس.
- گفتگو با رفتن به صفحه دیگر سایت از دست نمی‌رود.

![مراحل گفتگو در موبایل](docs/screenshot-mobile.png)

![صندوق گفتگوها در پیشخوان وردپرس](docs/screenshot-admin.png)

### ۴. هر جا بخواهید نمایش داده می‌شود
- با تیک «نمایش خودکار در همه صفحه‌ها»، دکمه چت به کد سایت اضافه می‌شود و در همه صفحه‌ها هست.
- اگر تیک را بردارید، دستیار فقط جایی نمایش داده می‌شود که کد کوتاهش را گذاشته باشید:

| کد کوتاه | نتیجه |
|---|---|
| `[dastyar]` | کادر چت داخل خود صفحه (مثلاً در صفحه تماس) |
| `[dastyar_button]` | دکمه شناور چت، فقط در همان صفحه |

- در صفحه‌های سبد خرید، تسویه حساب و حساب کاربری (ووکامرس و EDD) دکمه چت نمایش داده نمی‌شود تا مزاحم پرداخت نشود. این هم از تنظیمات قابل تغییر است.
- ظاهر چت فونت قالب سایت شما را می‌گیرد؛ هیچ فونتی جداگانه بارگذاری نمی‌شود.

### ۵. سبک و سریع است
- بدون jQuery و بدون هیچ کتابخانه‌ای.
- در سایت فقط یک اسکریپت کوچک (حدود ۵ کیلوبایت فشرده) و یک فایل CSS بارگذاری می‌شود.
- با کش کامل صفحه سازگار است.
- راست‌چین، قابل استفاده با کیبورد و کاملاً ترجمه‌شده به فارسی.

### ۶. امن است
- کلید API هیچ‌وقت به مرورگر نمی‌رسد. یا در `wp-config.php` قرار می‌گیرد یا رمزنگاری‌شده ذخیره می‌شود.
- هر گفتگو با یک توکن مخفی محافظت می‌شود و کسی گفتگوی دیگران را نمی‌بیند.
- برای هر IP محدودیت تعداد درخواست هست و هوش مصنوعی سقف روزانه دارد تا هزینه از کنترل خارج نشود.
- جلوی ربات‌های اسپم گرفته می‌شود.
- با حذف افزونه، همه داده‌هایش پاک می‌شود، مگر خودتان بخواهید بماند.

## نصب

1. فایل `dastyar.zip` را از [آخرین نسخه](https://github.com/miladahmadi5800/dastyar/releases/latest) دانلود کنید.
2. در وردپرس به **افزونه‌ها ← افزودن ← بارگذاری افزونه** بروید، فایل را انتخاب و افزونه را فعال کنید.
3. در **دستیار ← تنظیمات**:
   - «اطلاعات کسب‌وکار» را پر کنید (تلفن، آدرس، ساعت کاری و…).
   - «پاسخ‌های آماده» را بازبینی کنید.
   - بخش «گفتگو با پشتیبان» را تنظیم کنید (واتساپ، تلگرام، ایمیل اطلاع‌رسانی).
4. در زبانه «دانش»، با کادر «امتحان کنید» ببینید هر سؤال چطور جواب داده می‌شود.

### هوش مصنوعی (اختیاری)

امن‌ترین روش این است که کلید را در `wp-config.php` بگذارید تا اصلاً در دیتابیس ذخیره نشود:

```php
define( 'DASTYAR_AI_KEY', 'YOUR_API_KEY_HERE' );
```

بعد در زبانه «هوش مصنوعی» گزینه «پاسخ با هوش مصنوعی» را روشن کنید و آدرس سرویس و نام مدل را وارد کنید. هر سرویس سازگار با OpenAI کار می‌کند. توکن ربات تلگرام هم به همین شکل با `DASTYAR_TELEGRAM_TOKEN` تنظیم می‌شود.

## پیش‌نیازها

- وردپرس ۶.۴ یا بالاتر
- PHP نسخه ۸.۱ یا بالاتر
- ووکامرس اختیاری است و پشتیبانی می‌شود

## برای توسعه‌دهنده‌ها

با فیلترهای `dastyar_*` می‌توانید رفتار افزونه را تغییر دهید، مثلاً اطلاعات اختصاصی قالب خودتان را به دانش دستیار اضافه کنید. فهرست کامل در [docs/hooks.md](docs/hooks.md) و مسیرهای REST در [docs/rest-api.md](docs/rest-api.md) آمده است.

## حریم خصوصی

نام، شماره و پیام‌های مشتری‌هایی که درخواست گفتگو می‌دهند در دیتابیس سایت خودتان ذخیره می‌شود. اگر هوش مصنوعی را روشن کنید، سؤال مشتری و بخش‌های مرتبط از محتوای **عمومی** سایت به سرویسی که انتخاب کرده‌اید فرستاده می‌شود. بهتر است این را در صفحه حریم خصوصی سایت بنویسید.

## مجوز

GPL-2.0-or-later © [میلاد احمدی](https://miladahmadi.ir)

</div>

---

## English

Dastyar (Persian for *assistant*) is a chat assistant for any WordPress site. It **reads your own content** (posts, pages, WooCommerce products, any custom post type, Elementor pages, your FAQ) and answers visitors from it. When a visitor wants a real person, it **hands the conversation to you**, and you reply live from the WordPress dashboard.

AI is optional. Without it, Dastyar answers from ready answers and the most relevant sentence of your pages. With any OpenAI-compatible API it writes natural answers, based **only** on your site content.

![Dastyar on desktop](docs/screenshot-desktop.png)

## Features

- **Works on any site and any theme.** Install, activate, done. The widget is RTL-aware and fully translatable (Persian included).
- **Knows your site.** It indexes every public post type: titles, content, excerpts, Elementor text, categories and tags, WooCommerce price, stock, SKU and attributes, optionally public custom fields, and any field you list by name under *Extra fields* (even private ones such as a theme's `_price`). The index updates when you save content, and a full rebuild runs in the background.
- **Answers in this order:** wants a person → ready answers (FAQ with keywords) → AI with your content as context (optional) → best matching sentence plus links (with product prices) → offer a person.
- **Several operators.** Name, role, photo, a linked WordPress account and their own messengers (WhatsApp, Telegram, Bale, Eitaa, Rubika, Instagram, phone, e-mail). Visitors see who replies.
- **Live hand-off.** The visitor leaves a name and phone number, you get an e-mail (and optionally a Telegram alert), and you reply from **Dastyar → Conversations**. The reply appears in the visitor's widget. If nobody answers within *n* minutes, WhatsApp, Telegram, phone and contact-page links are shown.
- **Shortcode or every page.** Show the floating button on all pages automatically, or only where you place `[dastyar]` (a chat box inside the page) or `[dastyar_button]` (the floating button on that page). It stays off cart, checkout and account pages, and uses your theme's font.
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
