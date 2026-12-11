<?php
/**
 * Reads the site's content into a small search index.
 *
 * Every public post type is read (posts, pages, WooCommerce products, any custom post type),
 * including Elementor text, excerpts, taxonomy terms, product prices/stock/attributes and
 * (optionally) public custom fields. Single posts are re-indexed on save; a full rebuild
 * runs in the background through WP-Cron in small batches, never on a visitor's request.
 *
 * @package Dastyar
 */

namespace Dastyar;

use WP_Post;

defined( 'ABSPATH' ) || exit;

final class Indexer {

	public const CRON_HOOK = 'dastyar_reindex_batch';
	private const BATCH    = 40;

	public function hooks(): void {
		add_action( 'save_post', array( $this, 'on_save' ), 20, 2 );
		add_action( 'before_delete_post', array( self::class, 'remove' ) );
		add_action( 'wp_trash_post', array( self::class, 'remove' ) );
		add_action( 'woocommerce_product_set_stock', array( $this, 'on_product' ) );
		add_action( 'woocommerce_variation_set_stock', array( $this, 'on_product' ) );
		add_action( self::CRON_HOOK, array( self::class, 'cron_batch' ) );
	}

	public function on_save( int $post_id, WP_Post $post ): void {
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}
		self::index_post( $post_id );
	}

	/**
	 * @param \WC_Product $product Product.
	 */
	public function on_product( $product ): void {
		if ( is_object( $product ) && method_exists( $product, 'get_parent_id' ) ) {
			self::index_post( $product->get_parent_id() ? $product->get_parent_id() : $product->get_id() );
		}
	}

	public static function remove( int $post_id ): void {
		global $wpdb;
		$wpdb->delete( Schema::table( 'index' ), array( 'post_id' => $post_id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	private static function eligible( WP_Post $post ): bool {
		if ( 'publish' !== $post->post_status || ! empty( $post->post_password ) ) {
			return false;
		}
		if ( ! in_array( $post->post_type, Settings::post_types(), true ) ) {
			return false;
		}
		$excluded = array_map( 'absint', explode( ',', (string) Settings::get( 'exclude_ids' ) ) );
		if ( in_array( (int) $post->ID, $excluded, true ) ) {
			return false;
		}
		if ( 'product' === $post->post_type && function_exists( 'wc_get_product' ) ) {
			$product = wc_get_product( $post->ID );
			if ( $product && 'hidden' === $product->get_catalog_visibility() ) {
				return false;
			}
		}
		/**
		 * Whether a post may be read by Dastyar.
		 *
		 * @param bool    $eligible Default decision.
		 * @param WP_Post $post     Post.
		 */
		return (bool) apply_filters( 'dastyar_index_post', true, $post );
	}

	public static function index_post( int $post_id ): void {
		self::remove( $post_id );
		$post = get_post( $post_id );
		if ( ! $post instanceof WP_Post || ! self::eligible( $post ) ) {
			return;
		}
		global $wpdb;
		$doc   = self::document( $post );
		$now   = current_time( 'mysql', true );
		$head  = $doc['title'] . "\n" . $doc['meta'];
		$parts = Text::chunks( $doc['body'] );
		foreach ( array_slice( $parts, 0, 30 ) as $i => $chunk ) {
			$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				Schema::table( 'index' ),
				array(
					'post_id'   => $post_id,
					'chunk'     => $i,
					'post_type' => $post->post_type,
					'title'     => $doc['title'],
					'url'       => $doc['url'],
					'meta'      => $doc['meta'],
					'content'   => $chunk,
					'terms'     => Text::normalize( $head . ' ' . $doc['title'] . ' ' . $chunk ),
					'updated'   => $now,
				),
				array( '%d', '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s' )
			);
		}
	}

	/**
	 * Everything Dastyar knows about one post.
	 *
	 * @return array{title:string,url:string,meta:string,body:string}
	 */
	public static function document( WP_Post $post ): array {
		$title = wp_strip_all_tags( get_the_title( $post ) );
		$body  = array();

		if ( $post->post_excerpt ) {
			$body[] = Text::plain( $post->post_excerpt );
		}
		$body[] = Text::plain( $post->post_content );

		// Elementor keeps its text in post meta; read it when the post is built with Elementor.
		$elementor = get_post_meta( $post->ID, '_elementor_data', true );
		if ( is_string( $elementor ) && '' !== $elementor && strlen( $post->post_content ) < 200 ) {
			$body[] = self::elementor_text( $elementor );
		}

		$meta = array();

		// Taxonomy terms (categories, tags, product categories…).
		foreach ( get_object_taxonomies( $post->post_type, 'objects' ) as $tax ) {
			if ( ! $tax->public ) {
				continue;
			}
			$terms = get_the_terms( $post, $tax->name );
			if ( $terms && ! is_wp_error( $terms ) ) {
				$meta[] = $tax->labels->singular_name . ': ' . implode( '، ', wp_list_pluck( $terms, 'name' ) );
			}
		}

		// WooCommerce product facts.
		if ( 'product' === $post->post_type && function_exists( 'wc_get_product' ) ) {
			$p = wc_get_product( $post->ID );
			if ( $p ) {
				$price = wp_strip_all_tags( html_entity_decode( (string) $p->get_price_html(), ENT_QUOTES, 'UTF-8' ) );
				if ( '' !== trim( $price ) ) {
					$meta[] = __( 'Price', 'dastyar' ) . ': ' . trim( preg_replace( '/\s+/u', ' ', $price ) );
				}
				$meta[] = __( 'Availability', 'dastyar' ) . ': ' . ( $p->is_in_stock() ? __( 'In stock', 'dastyar' ) : __( 'Out of stock', 'dastyar' ) );
				if ( $p->get_sku() ) {
					$meta[] = __( 'SKU', 'dastyar' ) . ': ' . $p->get_sku();
				}
				foreach ( $p->get_attributes() as $attr ) {
					if ( is_object( $attr ) && $attr->get_visible() ) {
						$values = $attr->is_taxonomy() ? wc_get_product_terms( $post->ID, $attr->get_name(), array( 'fields' => 'names' ) ) : $attr->get_options();
						$meta[] = wc_attribute_label( $attr->get_name() ) . ': ' . implode( '، ', array_map( 'strval', (array) $values ) );
					}
				}
			}
		}

		// Public custom fields (keys that don't start with "_"), short scalar values only.
		if ( Settings::get( 'include_meta' ) ) {
			foreach ( get_post_meta( $post->ID ) as $key => $values ) {
				if ( str_starts_with( (string) $key, '_' ) ) {
					continue;
				}
				$v = is_array( $values ) ? reset( $values ) : $values;
				if ( is_scalar( $v ) && '' !== trim( (string) $v ) && mb_strlen( (string) $v ) <= 300 && ! is_serialized( (string) $v ) ) {
					$meta[] = str_replace( array( '_', '-' ), ' ', (string) $key ) . ': ' . wp_strip_all_tags( (string) $v );
				}
			}
		}

		// Fields the owner listed by name (may be private, e.g. "_price | Price"); lists are read row by row.
		foreach ( Settings::extra_fields() as $key => $label ) {
			$value = get_post_meta( $post->ID, $key, true );
			if ( is_array( $value ) ) {
				$rows = self::flatten( $value );
				if ( $rows ) {
					$body[] = $label . ":\n" . implode( "\n", $rows );
				}
			} elseif ( is_scalar( $value ) && '' !== trim( (string) $value ) ) {
				$text = Text::plain( (string) $value );
				if ( mb_strlen( $text ) <= 300 ) {
					$meta[] = $label . ': ' . $text;
				} else {
					$body[] = $label . ":\n" . $text;
				}
			}
		}

		$doc = array(
			'title' => $title,
			'url'   => (string) get_permalink( $post ),
			'meta'  => implode( "\n", array_filter( $meta ) ),
			'body'  => trim( implode( "\n", array_filter( $body ) ) ),
		);

		/**
		 * Filter what Dastyar reads from a post. Themes and plugins can add their own fields here,
		 * e.g. a price stored in custom meta.
		 *
		 * @param array   $doc  { title, url, meta, body }.
		 * @param WP_Post $post Post.
		 */
		$doc = (array) apply_filters( 'dastyar_document', $doc, $post );

		if ( '' === $doc['body'] ) {
			$doc['body'] = $doc['meta'] ? $doc['meta'] : $doc['title'];
		}
		return $doc;
	}

	/**
	 * Lines of text from a list field (e.g. a repeater: [ [ 'q' => …, 'a' => … ], … ]).
	 *
	 * @return string[]
	 */
	private static function flatten( array $value ): array {
		$rows = array();
		foreach ( $value as $row ) {
			if ( is_array( $row ) ) {
				$parts = array_filter( array_map( static fn( $v ) => is_scalar( $v ) ? Text::plain( (string) $v ) : '', $row ) );
				if ( $parts ) {
					$rows[] = '• ' . implode( ': ', $parts );
				}
			} elseif ( is_scalar( $row ) && '' !== trim( (string) $row ) ) {
				$rows[] = '• ' . Text::plain( (string) $row );
			}
		}
		return array_slice( $rows, 0, 50 );
	}

	private static function elementor_text( string $json ): string {
		$data = json_decode( $json, true );
		if ( ! is_array( $data ) ) {
			return '';
		}
		$out  = array();
		$walk = static function ( array $nodes ) use ( &$walk, &$out ): void {
			foreach ( $nodes as $node ) {
				if ( ! is_array( $node ) ) {
					continue;
				}
				foreach ( (array) ( $node['settings'] ?? array() ) as $key => $value ) {
					if ( is_string( $value ) && in_array( $key, array( 'title', 'editor', 'text', 'description', 'title_text', 'description_text', 'tab_title', 'tab_content', 'item_description', 'testimonial_content', 'html' ), true ) ) {
						$out[] = Text::plain( $value );
					}
					if ( is_array( $value ) && in_array( $key, array( 'tabs', 'icon_list', 'slides', 'items' ), true ) ) {
						foreach ( $value as $item ) {
							foreach ( (array) $item as $ik => $iv ) {
								if ( is_string( $iv ) && in_array( $ik, array( 'tab_title', 'tab_content', 'text', 'heading', 'description', 'title' ), true ) ) {
									$out[] = Text::plain( $iv );
								}
							}
						}
					}
				}
				if ( ! empty( $node['elements'] ) && is_array( $node['elements'] ) ) {
					$walk( $node['elements'] );
				}
			}
		};
		$walk( $data );
		return implode( "\n", array_filter( $out ) );
	}

	/* ------------------------------------------------------------------
	 * Full rebuild in the background
	 * --------------------------------------------------------------- */

	public static function schedule_full_rebuild(): void {
		update_option( 'dastyar_rebuild_offset', 0, false );
		wp_clear_scheduled_hook( self::CRON_HOOK );
		wp_schedule_single_event( time() + 5, self::CRON_HOOK );
	}

	public static function cron_batch(): void {
		$offset = (int) get_option( 'dastyar_rebuild_offset', 0 );
		$res    = self::batch( $offset );
		if ( $res['done'] ) {
			update_option( 'dastyar_rebuild_offset', -1, false );
			return;
		}
		update_option( 'dastyar_rebuild_offset', $res['next'], false );
		wp_schedule_single_event( time() + 10, self::CRON_HOOK );
	}

	/**
	 * Index one batch. Offset 0 empties the index first.
	 *
	 * @return array{done:bool,next:int,total:int}
	 */
	public static function batch( int $offset ): array {
		global $wpdb;
		if ( 0 === $offset ) {
			$wpdb->query( $wpdb->prepare( 'TRUNCATE TABLE %i', Schema::table( 'index' ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
		$q = new \WP_Query(
			array(
				'post_type'              => Settings::post_types(),
				'post_status'            => 'publish',
				'posts_per_page'         => self::BATCH,
				'offset'                 => $offset,
				'orderby'                => 'ID',
				'order'                  => 'ASC',
				'fields'                 => 'ids',
				'update_post_term_cache' => false,
			)
		);
		foreach ( $q->posts as $id ) {
			self::index_post( (int) $id );
		}
		$next = $offset + count( $q->posts );
		return array(
			'done'  => $next >= (int) $q->found_posts || ! $q->posts,
			'next'  => $next,
			'total' => (int) $q->found_posts,
		);
	}

	/**
	 * @return array{posts:int,chunks:int,rebuilding:bool}
	 */
	public static function stats(): array {
		global $wpdb;
		$t = Schema::table( 'index' );
		return array(
			'posts'      => (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(DISTINCT post_id) FROM %i', $t ) ), // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			'chunks'     => (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $t ) ), // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			'rebuilding' => (int) get_option( 'dastyar_rebuild_offset', -1 ) >= 0,
		);
	}
}
