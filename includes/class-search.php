<?php
/**
 * Search over the content index and the FAQ.
 *
 * @package Dastyar
 */

namespace Dastyar;

defined( 'ABSPATH' ) || exit;

final class Search {

	/**
	 * Best matching chunks, one per post.
	 *
	 * @return array<int,array{post_id:int,post_type:string,title:string,url:string,meta:string,content:string,score:float}>
	 */
	public static function content( string $query, int $limit = 5 ): array {
		global $wpdb;
		$tokens = Text::tokens( $query );
		if ( ! $tokens ) {
			return array();
		}
		// The longest (most specific) words narrow the candidates in SQL; scoring happens below.
		usort( $tokens, static fn( $a, $b ) => mb_strlen( $b ) <=> mb_strlen( $a ) );
		$tokens = array_slice( $tokens, 0, 6 );

		$where = implode( ' OR ', array_fill( 0, count( $tokens ), 'terms LIKE %s' ) );
		$args  = array_map( static fn( $t ) => '%' . $wpdb->esc_like( $t ) . '%', $tokens );
		array_unshift( $args, Schema::table( 'index' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- $where only holds "terms LIKE %s" placeholders built above.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT post_id, post_type, title, url, meta, content, terms FROM %i WHERE {$where} LIMIT 400", $args ), ARRAY_A );

		// Rare words say more than common ones (a word on every page is weak evidence): IDF weights.
		$df = array_fill_keys( $tokens, array() );
		foreach ( (array) $rows as $r ) {
			foreach ( $tokens as $t ) {
				if ( str_contains( $r['terms'], $t ) ) {
					$df[ $t ][ $r['post_id'] ] = true;
				}
			}
		}
		$total  = max( 1, self::post_count() );
		$weight = array();
		foreach ( $tokens as $t ) {
			$weight[ $t ] = 1 + log( ( $total + 1 ) / ( count( $df[ $t ] ) + 1 ) );
		}

		$nq   = Text::normalize( $query );
		$best = array();
		foreach ( (array) $rows as $r ) {
			$title   = Text::normalize( $r['title'] );
			$score   = 0.0;
			$matched = 0;
			foreach ( $tokens as $t ) {
				$hits = substr_count( $r['terms'], $t );
				if ( $hits ) {
					++$matched;
					$score += ( 1 + min( 4, $hits ) * 0.5 ) * $weight[ $t ];
				}
				if ( str_contains( $title, $t ) ) {
					$score += 3 * $weight[ $t ];
				}
			}
			if ( mb_strlen( $nq ) > 4 && str_contains( $r['terms'], $nq ) ) {
				$score += 5;
			}
			$score *= 0.5 + $matched / count( $tokens );
			$pid    = (int) $r['post_id'];
			if ( ! isset( $best[ $pid ] ) || $best[ $pid ]['score'] < $score ) {
				$best[ $pid ] = array(
					'post_id'   => $pid,
					'post_type' => $r['post_type'],
					'title'     => $r['title'],
					'url'       => $r['url'],
					'meta'      => $r['meta'],
					'content'   => $r['content'],
					'score'     => round( $score, 2 ),
				);
			}
		}
		usort( $best, static fn( $a, $b ) => $b['score'] <=> $a['score'] );
		return array_slice( $best, 0, $limit );
	}

	private static function post_count(): int {
		$n = wp_cache_get( 'post_count', 'dastyar' );
		if ( false === $n ) {
			global $wpdb;
			$n = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(DISTINCT post_id) FROM %i', Schema::table( 'index' ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			wp_cache_set( 'post_count', $n, 'dastyar', 300 );
		}
		return (int) $n;
	}

	/**
	 * Best FAQ entry for a message, or null.
	 *
	 * @return array{q:string,keys:string,a:string,score:int}|null
	 */
	public static function faq( string $message ): ?array {
		$nq    = ' ' . Text::normalize( $message ) . ' ';
		$words = Text::tokens( $message );
		$best  = null;
		$score = 0;
		foreach ( Settings::faq() as $entry ) {
			$s = 0;
			foreach ( preg_split( '/[,،\n]+/u', (string) $entry['keys'] ) as $key ) {
				$nk = Text::normalize( $key );
				if ( '' !== $nk && str_contains( $nq, ' ' . $nk . ' ' ) ) {
					$s += 3 + substr_count( $nk, ' ' ) + 1;
				} elseif ( '' !== $nk && mb_strlen( $nk ) >= 4 && str_contains( $nq, $nk ) ) {
					$s += 2;
				}
			}
			$nqq = Text::normalize( (string) $entry['q'] );
			if ( '' !== $nqq && str_contains( $nq, $nqq ) ) {
				$s += 4;
			}
			foreach ( $words as $w ) {
				if ( mb_strlen( $w ) > 2 && str_contains( $nqq, $w ) ) {
					++$s;
				}
			}
			if ( $s > $score ) {
				$score = $s;
				$best  = $entry + array( 'score' => $s );
			}
		}
		return $score >= 3 ? $best : null;
	}
}
