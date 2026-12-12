# Hooks

All filters are prefixed with `dastyar_`.

## Content

### `dastyar_document`
What Dastyar reads from a post, just before it is indexed.

```php
apply_filters( 'dastyar_document', array $doc, WP_Post $post );
// $doc = [ 'title' => string, 'url' => string, 'meta' => string (one "Label: value" per line), 'body' => string ]
```

Lines in `meta` that start with the translated word *Price* or *Availability* are shown together with the answer and next to links.

### `dastyar_index_post`
Return `false` to keep a post out of the index.

```php
add_filter( 'dastyar_index_post', fn( $ok, $post ) => $ok && ! has_term( 'internal', 'category', $post ), 10, 2 );
```

### `dastyar_post_types`
The post types that are read. Default: the types chosen in the settings, or every public type except attachments.

## Answers

### `dastyar_answer`
`[ 'type' => 'answer'|'answer_handoff'|'handoff'|'nomatch', 'text' => string, 'links' => [ [ 'title', 'url', 'note' ] ] ]`

### `dastyar_placeholders`
Placeholders for ready answers. Default: `{site_name}`, `{site_url}`, `{phone}`, `{whatsapp}`, `{contact_url}`, `{business_info}`.

```php
add_filter( 'dastyar_placeholders', function ( $map ) {
	$map['{hours}'] = 'Sat–Thu 9:00–18:00';
	return $map;
} );
```

### `dastyar_catalog_words`
Words that name a post type in questions such as "what services do you offer?". Default: the post type's plural and singular labels.

```php
add_filter( 'dastyar_catalog_words', function ( $words, $type ) {
	if ( 'product' === $type ) {
		$words[] = 'کالا';
	}
	return $words;
}, 10, 2 );
```

### `dastyar_ai_messages`
The messages sent to the AI API (system prompt with context, recent history, question).

## Widget and access

### `dastyar_widget_config`
The config object printed for the widget. **Never add secrets.**

### `dastyar_show_widget`
Return `false` to keep the automatic floating button off a request, e.g. `add_filter( 'dastyar_show_widget', fn() => ! is_front_page() );`. The `[dastyar]` and `[dastyar_button]` shortcodes are not affected.

### `dastyar_is_shop_flow`
Whether the current page is a cart / checkout / account page (hidden when *Hide on cart, checkout and account pages* is on). Add your own payment pages here.

### `dastyar_capability`
The capability needed for the Conversations inbox and its REST routes. Default `edit_others_posts`.
