<?php
/**
 * Admin screens: Inbox and Settings.
 *
 * @package Dastyar
 */

namespace Dastyar\Admin;

use Dastyar\Channels;
use Dastyar\Conversations;
use Dastyar\Frontend;
use Dastyar\Indexer;
use Dastyar\Rest;
use Dastyar\Secrets;
use Dastyar\Settings;

defined( 'ABSPATH' ) || exit;

final class Admin {

	private const INBOX    = 'dastyar';
	private const SETTINGS = 'dastyar-settings';

	public function hooks(): void {
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_init', array( $this, 'register' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( DASTYAR_FILE ), array( $this, 'action_links' ) );
	}

	/**
	 * "Conversations (n)" in the admin bar, on the site and in the dashboard, for people who answer chats.
	 *
	 * @param \WP_Admin_Bar $bar Admin bar.
	 */
	public static function admin_bar( $bar ): void {
		if ( ! is_user_logged_in() || ! current_user_can( Rest::capability() ) ) {
			return;
		}
		$n = Conversations::unread_total();
		$bar->add_node(
			array(
				'id'    => 'dastyar',
				'title' => '<span class="ab-icon dashicons dashicons-format-chat" aria-hidden="true"></span><span class="ab-label">' . esc_html__( 'Conversations', 'dastyar' ) . ( $n ? ' <span class="awaiting-mod count-' . $n . '"><span class="pending-count">' . esc_html( number_format_i18n( $n ) ) . '</span></span>' : '' ) . '</span>',
				'href'  => admin_url( 'admin.php?page=' . self::INBOX ),
			)
		);
	}

	public function register(): void {
		register_setting(
			'dastyar',
			Settings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( Settings::class, 'sanitize' ),
				'show_in_rest'      => false,
			)
		);
	}

	public function action_links( array $links ): array {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=' . self::SETTINGS ) ) . '">' . esc_html__( 'Settings', 'dastyar' ) . '</a>' );
		return $links;
	}

	public function menu(): void {
		$unread = current_user_can( Rest::capability() ) ? Conversations::unread_total() : 0;
		$bubble = $unread ? ' <span class="awaiting-mod count-' . $unread . '"><span class="pending-count">' . number_format_i18n( $unread ) . '</span></span>' : '';

		add_menu_page( __( 'Dastyar', 'dastyar' ), __( 'Dastyar', 'dastyar' ) . $bubble, Rest::capability(), self::INBOX, array( $this, 'inbox' ), 'dashicons-format-chat', 26 );
		add_submenu_page( self::INBOX, __( 'Conversations', 'dastyar' ), __( 'Conversations', 'dastyar' ), Rest::capability(), self::INBOX, array( $this, 'inbox' ) );
		add_submenu_page( self::INBOX, __( 'Dastyar settings', 'dastyar' ), __( 'Settings', 'dastyar' ), 'manage_options', self::SETTINGS, array( $this, 'settings' ) );
	}

	public function enqueue( string $hook ): void {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- routing only.
		if ( self::INBOX !== $page && self::SETTINGS !== $page ) {
			return; // Load admin assets only on Dastyar's own screens.
		}
		[ $css, $cv ] = Frontend::asset( 'css/admin.css' );
		wp_enqueue_style( 'dastyar-admin', $css, array(), $cv );

		$common = array(
			'api'   => esc_url_raw( rest_url( Rest::NS . '/' ) ),
			'nonce' => wp_create_nonce( 'wp_rest' ),
		);

		if ( self::INBOX === $page ) {
			[ $js, $jv ] = Frontend::asset( 'js/admin-inbox.js' );
			wp_enqueue_script( 'dastyar-inbox', $js, array(), $jv, array( 'in_footer' => true, 'strategy' => 'defer' ) );
			$common['open'] = isset( $_GET['chat'] ) ? absint( $_GET['chat'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$common['i18n'] = array(
				'empty'     => __( 'No conversations yet.', 'dastyar' ),
				'all'       => __( 'All', 'dastyar' ),
				'pick'      => __( 'Choose a conversation.', 'dastyar' ),
				'reply'     => __( 'Write your reply…', 'dastyar' ),
				'send'      => __( 'Send', 'dastyar' ),
				'close'     => __( 'Close conversation', 'dastyar' ),
				'delete'    => __( 'Delete', 'dastyar' ),
				'confirm'   => __( 'Delete this conversation permanently?', 'dastyar' ),
				'closed'    => __( 'Closed', 'dastyar' ),
				'open'      => __( 'Open', 'dastyar' ),
				'visitor'   => __( 'Visitor', 'dastyar' ),
				'bot'       => __( 'Assistant', 'dastyar' ),
				'you'       => __( 'You', 'dastyar' ),
				'page'      => __( 'Started on', 'dastyar' ),
				'error'     => __( 'Something went wrong. Please try again.', 'dastyar' ),
				'whatsapp'  => __( 'WhatsApp', 'dastyar' ),
				'call'      => __( 'Call', 'dastyar' ),
			);
		} else {
			wp_enqueue_media();
			[ $js, $jv ] = Frontend::asset( 'js/admin-settings.js' );
			wp_enqueue_script( 'dastyar-settings', $js, array(), $jv, array( 'in_footer' => true, 'strategy' => 'defer' ) );
			$common['i18n'] = array(
				'building' => __( 'Reading your content… %1$s of %2$s', 'dastyar' ),
				'done'     => __( 'Done. %s items are ready.', 'dastyar' ),
				'error'    => __( 'Something went wrong. Please try again.', 'dastyar' ),
				'score'    => __( 'score', 'dastyar' ),
				'noMatch'  => __( 'No matching content.', 'dastyar' ),
				'faqHit'   => __( 'Matched FAQ:', 'dastyar' ),
				'choose'   => __( 'Choose image', 'dastyar' ),
			);
		}
		wp_add_inline_script( self::INBOX === $page ? 'dastyar-inbox' : 'dastyar-settings', 'window.dastyarAdmin=' . wp_json_encode( $common ) . ';', 'before' );
	}

	/* ------------------------------------------------------------------
	 * Inbox
	 * --------------------------------------------------------------- */

	public function inbox(): void {
		if ( ! current_user_can( Rest::capability() ) ) {
			return;
		}
		?>
		<div class="wrap dastyar-wrap">
			<h1 class="wp-heading-inline"><?php esc_html_e( 'Conversations', 'dastyar' ); ?></h1>
			<?php if ( ! Settings::get( 'live' ) ) : ?>
				<div class="notice notice-info inline"><p><?php esc_html_e( 'Live chat is off. Visitors are shown your contact links instead.', 'dastyar' ); ?></p></div>
			<?php endif; ?>
			<div class="dastyar-inbox" id="dastyar-inbox">
				<aside class="dastyar-inbox__list" aria-label="<?php esc_attr_e( 'Conversations', 'dastyar' ); ?>"><ul id="dastyar-chats" role="list"></ul></aside>
				<section class="dastyar-inbox__thread" id="dastyar-thread" aria-live="polite"></section>
			</div>
		</div>
		<?php
	}

	/* ------------------------------------------------------------------
	 * Settings
	 * --------------------------------------------------------------- */

	private static function tabs(): array {
		return array(
			'general'    => __( 'General', 'dastyar' ),
			'appearance' => __( 'Appearance', 'dastyar' ),
			'knowledge'  => __( 'Knowledge', 'dastyar' ),
			'faq'        => __( 'Ready answers', 'dastyar' ),
			'handoff'    => __( 'Support team', 'dastyar' ),
			'ai'         => __( 'AI (optional)', 'dastyar' ),
			'advanced'   => __( 'Advanced', 'dastyar' ),
		);
	}

	private static function name( string $key ): string {
		return Settings::OPTION . '[' . $key . ']';
	}

	private static function field( string $type, string $key, string $label, string $help = '', array $extra = array() ): void {
		$value = Settings::get( $key );
		$id    = 'dastyar-' . str_replace( '_', '-', $key );
		echo '<tr><th scope="row"><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label></th><td>';
		switch ( $type ) {
			case 'checkbox':
				echo '<label><input type="checkbox" id="' . esc_attr( $id ) . '" name="' . esc_attr( self::name( $key ) ) . '" value="1" ' . checked( (bool) $value, true, false ) . '> ' . esc_html( $extra['text'] ?? '' ) . '</label>';
				break;
			case 'textarea':
				echo '<textarea class="large-text" rows="' . (int) ( $extra['rows'] ?? 4 ) . '" id="' . esc_attr( $id ) . '" name="' . esc_attr( self::name( $key ) ) . '" dir="' . esc_attr( $extra['dir'] ?? 'auto' ) . '">' . esc_textarea( (string) $value ) . '</textarea>';
				break;
			case 'select':
				echo '<select id="' . esc_attr( $id ) . '" name="' . esc_attr( self::name( $key ) ) . '">';
				foreach ( $extra['options'] as $v => $l ) {
					echo '<option value="' . esc_attr( $v ) . '" ' . selected( (string) $value, (string) $v, false ) . '>' . esc_html( $l ) . '</option>';
				}
				echo '</select>';
				break;
			case 'color':
				echo '<input type="color" id="' . esc_attr( $id ) . '" name="' . esc_attr( self::name( $key ) ) . '" value="' . esc_attr( (string) $value ) . '">';
				break;
			case 'number':
				echo '<input type="number" class="small-text" id="' . esc_attr( $id ) . '" name="' . esc_attr( self::name( $key ) ) . '" value="' . esc_attr( (string) $value ) . '" min="' . (int) ( $extra['min'] ?? 0 ) . '" max="' . (int) ( $extra['max'] ?? 999 ) . '">';
				break;
			case 'image':
				echo '<div class="dastyar-image"><input type="url" class="regular-text" id="' . esc_attr( $id ) . '" name="' . esc_attr( self::name( $key ) ) . '" value="' . esc_attr( (string) $value ) . '"> <button type="button" class="button" data-dastyar-media="#' . esc_attr( $id ) . '">' . esc_html__( 'Choose image', 'dastyar' ) . '</button></div>';
				break;
			default:
				echo '<input type="' . esc_attr( $type ) . '" class="regular-text" id="' . esc_attr( $id ) . '" name="' . esc_attr( self::name( $key ) ) . '" value="' . esc_attr( (string) $value ) . '"' . ( isset( $extra['placeholder'] ) ? ' placeholder="' . esc_attr( $extra['placeholder'] ) . '"' : '' ) . ' dir="' . esc_attr( $extra['dir'] ?? 'auto' ) . '">';
		}
		if ( '' !== $help ) {
			echo '<p class="description">' . wp_kses( $help, array( 'code' => array(), 'strong' => array(), 'br' => array() ) ) . '</p>';
		}
		echo '</td></tr>';
	}

	/**
	 * A secret field: the value is never printed back; a mask shows that one is set.
	 */
	private static function secret( string $name, string $label, string $help ): void {
		$source = Secrets::source( $name );
		$id     = 'dastyar-secret-' . $name;
		echo '<tr><th scope="row"><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label></th><td>';
		if ( 'env' === $source || 'constant' === $source ) {
			/* translators: %s: constant name. */
			echo '<p><span class="dastyar-badge is-ok">' . esc_html__( 'Set', 'dastyar' ) . '</span> ' . sprintf( esc_html__( 'Loaded from %s (recommended).', 'dastyar' ), '<code>' . esc_html( Secrets::NAMES[ $name ] ) . '</code>' ) . '</p>';
		} else {
			echo '<input type="password" class="regular-text" id="' . esc_attr( $id ) . '" name="' . esc_attr( self::name( 'secret_' . $name ) ) . '" value="" autocomplete="new-password" dir="ltr" placeholder="' . esc_attr( 'option' === $source ? Secrets::mask( $name ) : 'YOUR_API_KEY_HERE' ) . '">';
			if ( 'option' === $source ) {
				echo ' <label><input type="checkbox" name="' . esc_attr( self::name( 'secret_' . $name . '_clear' ) ) . '" value="1"> ' . esc_html__( 'Remove', 'dastyar' ) . '</label>';
				echo '<p class="description">' . esc_html__( 'Saved encrypted. Leave empty to keep the current value.', 'dastyar' ) . '</p>';
			}
		}
		/* translators: %s: constant name. */
		echo '<p class="description">' . wp_kses( $help, array( 'code' => array() ) ) . ' ' . sprintf( esc_html__( 'Safest: add %s to wp-config.php.', 'dastyar' ), '<code>define( \'' . esc_html( Secrets::NAMES[ $name ] ) . '\', \'…\' );</code>' ) . '</p>';
		echo '</td></tr>';
	}

	public function settings(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$tabs  = self::tabs();
		$stats = Indexer::stats();
		?>
		<div class="wrap dastyar-wrap">
			<h1><?php esc_html_e( 'Dastyar settings', 'dastyar' ); ?></h1>
			<?php settings_errors(); ?>
			<nav class="nav-tab-wrapper dastyar-tabs" role="tablist">
				<?php foreach ( $tabs as $slug => $label ) : ?>
					<a href="#<?php echo esc_attr( $slug ); ?>" class="nav-tab" role="tab" id="dastyar-tab-<?php echo esc_attr( $slug ); ?>" aria-controls="dastyar-panel-<?php echo esc_attr( $slug ); ?>"><?php echo esc_html( $label ); ?></a>
				<?php endforeach; ?>
			</nav>

			<form method="post" action="options.php" class="dastyar-form">
				<?php settings_fields( 'dastyar' ); ?>

				<section class="dastyar-panel" id="dastyar-panel-general" role="tabpanel" aria-labelledby="dastyar-tab-general">
					<table class="form-table" role="presentation">
						<?php
						self::field( 'checkbox', 'enabled', __( 'Status', 'dastyar' ), __( 'Turns the assistant off everywhere, including shortcodes.', 'dastyar' ), array( 'text' => __( 'Assistant is active', 'dastyar' ) ) );
						self::field( 'checkbox', 'auto_show', __( 'On every page', 'dastyar' ), __( 'Adds the chat button to the site code, so it appears on all pages. Turn it off to show the assistant only where you place the shortcode.', 'dastyar' ), array( 'text' => __( 'Show the chat button on all pages automatically', 'dastyar' ) ) );
						self::field( 'text', 'title', __( 'Title', 'dastyar' ) );
						self::field( 'text', 'subtitle', __( 'Subtitle', 'dastyar' ) );
						self::field( 'textarea', 'welcome', __( 'Welcome message', 'dastyar' ), '', array( 'rows' => 3 ) );
						self::field( 'text', 'hint', __( 'Teaser bubble', 'dastyar' ), __( 'Shown once next to the button. Leave empty to disable.', 'dastyar' ) );
						self::field( 'textarea', 'quick', __( 'Quick questions', 'dastyar' ), __( 'One per line. Shown as buttons under the welcome message.', 'dastyar' ), array( 'rows' => 4 ) );
						?>
					</table>
					<div class="dastyar-card">
						<h2><?php esc_html_e( 'Shortcode', 'dastyar' ); ?></h2>
						<p><?php esc_html_e( 'Copy a code into any page, post or page-builder text block:', 'dastyar' ); ?></p>
						<table class="widefat striped dastyar-codes">
							<tbody>
								<tr>
									<td><code>[dastyar]</code></td>
									<td><?php esc_html_e( 'A chat box inside the page, e.g. on your contact page.', 'dastyar' ); ?></td>
								</tr>
								<tr>
									<td><code>[dastyar_button]</code></td>
									<td><?php esc_html_e( 'The floating chat button, on this page only.', 'dastyar' ); ?></td>
								</tr>
							</tbody>
						</table>
					</div>
				</section>

				<section class="dastyar-panel" id="dastyar-panel-appearance" role="tabpanel" aria-labelledby="dastyar-tab-appearance" hidden>
					<table class="form-table" role="presentation">
						<?php
						self::field(
							'select',
							'position',
							__( 'Position', 'dastyar' ),
							'',
							array(
								'options' => array(
									'right' => __( 'Bottom right', 'dastyar' ),
									'left'  => __( 'Bottom left', 'dastyar' ),
								),
							)
						);
						self::field( 'color', 'color_primary', __( 'Main color', 'dastyar' ) );
						self::field( 'color', 'color_accent', __( 'Accent color', 'dastyar' ) );
						self::field( 'color', 'color_button', __( 'Chat button color', 'dastyar' ), __( 'Pick a color that stands out on your site. The icon turns black or white automatically for contrast.', 'dastyar' ) );
						self::field( 'image', 'avatar', __( 'Avatar', 'dastyar' ), __( 'Square image, at least 96×96 px. Leave empty for the default icon.', 'dastyar' ) );
						?>
					</table>
				</section>

				<section class="dastyar-panel" id="dastyar-panel-knowledge" role="tabpanel" aria-labelledby="dastyar-tab-knowledge" hidden>
					<div class="dastyar-card">
						<h2><?php esc_html_e( 'What the assistant knows', 'dastyar' ); ?></h2>
						<p id="dastyar-index-status">
							<?php
							/* translators: 1: number of pages, 2: number of text parts. */
							printf( esc_html__( '%1$s pages and products have been read (%2$s text parts).', 'dastyar' ), '<strong>' . esc_html( number_format_i18n( $stats['posts'] ) ) . '</strong>', esc_html( number_format_i18n( $stats['chunks'] ) ) );
							if ( $stats['rebuilding'] ) {
								echo ' <span class="dastyar-badge">' . esc_html__( 'Updating in the background…', 'dastyar' ) . '</span>';
							}
							?>
						</p>
						<p><button type="button" class="button button-secondary" id="dastyar-rebuild"><?php esc_html_e( 'Read all content again now', 'dastyar' ); ?></button></p>
						<progress id="dastyar-progress" max="100" value="0" hidden></progress>
						<p class="description"><?php esc_html_e( 'New and edited content is read automatically when you save it.', 'dastyar' ); ?></p>
					</div>
					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><?php esc_html_e( 'Content to read', 'dastyar' ); ?></th>
							<td>
								<fieldset>
									<?php
									$chosen = (array) Settings::get( 'post_types' );
									foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $pt ) {
										if ( 'attachment' === $pt->name ) {
											continue;
										}
										echo '<label class="dastyar-check"><input type="checkbox" name="' . esc_attr( self::name( 'post_types' ) ) . '[]" value="' . esc_attr( $pt->name ) . '" ' . checked( in_array( $pt->name, $chosen, true ), true, false ) . '> ' . esc_html( $pt->labels->name ) . ' <code>' . esc_html( $pt->name ) . '</code></label>';
									}
									?>
									<p class="description"><?php esc_html_e( 'Nothing selected = everything public (posts, pages, products, portfolios…).', 'dastyar' ); ?></p>
								</fieldset>
							</td>
						</tr>
						<?php
						self::field( 'checkbox', 'include_meta', __( 'Custom fields', 'dastyar' ), __( 'Only public fields (names not starting with “_”) with short text values are read.', 'dastyar' ), array( 'text' => __( 'Also read custom fields', 'dastyar' ) ) );
						self::field( 'textarea', 'extra_fields', __( 'Extra fields', 'dastyar' ), __( 'Fields your theme or plugins keep (even private ones starting with “_”). One per line: <code>meta_key | Label</code>, e.g. <code>_price | Price</code>. Use the label “Price” (in your site language) to show the value next to answers and links.', 'dastyar' ), array( 'rows' => 4, 'dir' => 'ltr' ) );
						self::field( 'text', 'exclude_ids', __( 'Never read these IDs', 'dastyar' ), __( 'Comma separated post / page IDs.', 'dastyar' ), array( 'dir' => 'ltr' ) );
						self::field( 'textarea', 'business_info', __( 'Business information', 'dastyar' ), __( 'Address, opening hours, phone, delivery, guarantees… Used in answers and by the AI.', 'dastyar' ), array( 'rows' => 6 ) );
						self::field( 'number', 'max_links', __( 'Links per answer', 'dastyar' ), '', array( 'min' => 0, 'max' => 6 ) );
						?>
					</table>
					<div class="dastyar-card">
						<h2><?php esc_html_e( 'Try it', 'dastyar' ); ?></h2>
						<p class="dastyar-test">
							<label class="screen-reader-text" for="dastyar-test-q"><?php esc_html_e( 'Test question', 'dastyar' ); ?></label>
							<input type="text" id="dastyar-test-q" class="regular-text" placeholder="<?php esc_attr_e( 'Ask a question like a customer…', 'dastyar' ); ?>">
							<button type="button" class="button" id="dastyar-test"><?php esc_html_e( 'Test', 'dastyar' ); ?></button>
						</p>
						<div id="dastyar-test-result" aria-live="polite"></div>
					</div>
				</section>

				<section class="dastyar-panel" id="dastyar-panel-faq" role="tabpanel" aria-labelledby="dastyar-tab-faq" hidden>
					<p class="description"><?php echo wp_kses( __( 'Ready answers are used first when the question contains one of the keywords. Placeholders: <code>{site_name}</code> <code>{phone}</code> <code>{whatsapp}</code> <code>{contact_url}</code> <code>{business_info}</code>', 'dastyar' ), array( 'code' => array() ) ); ?></p>
					<input type="hidden" name="<?php echo esc_attr( self::name( 'faq_present' ) ); ?>" value="1">
					<div id="dastyar-faq" class="dastyar-faq dastyar-rows" data-dastyar-rows="faq">
						<?php
						$faq = Settings::faq();
						foreach ( $faq as $i => $row ) {
							self::faq_row( (string) $i, $row );
						}
						?>
					</div>
					<template id="dastyar-faq-tpl"><?php self::faq_row( '__i__', array( 'q' => '', 'keys' => '', 'a' => '' ) ); ?></template>
					<p><button type="button" class="button" data-dastyar-add="faq"><?php esc_html_e( 'Add answer', 'dastyar' ); ?></button></p>
				</section>

				<section class="dastyar-panel" id="dastyar-panel-handoff" role="tabpanel" aria-labelledby="dastyar-tab-handoff" hidden>
					<h2><?php esc_html_e( 'Operators', 'dastyar' ); ?></h2>
					<p class="description"><?php esc_html_e( 'The people who answer visitors. Link an operator to a WordPress account so their name and photo appear on the replies they send from Conversations, and they get the e-mail alerts. Their messengers are offered to the visitor when no one answers in time, or when live chat is off.', 'dastyar' ); ?></p>
					<div class="dastyar-rows" data-dastyar-rows="operators">
						<?php
						foreach ( Settings::operators() as $i => $op ) {
							self::operator_row( (string) $i, $op );
						}
						?>
					</div>
					<template id="dastyar-operators-tpl"><?php self::operator_row( '__i__', array() ); ?></template>
					<p><button type="button" class="button" data-dastyar-add="operators"><?php esc_html_e( 'Add operator', 'dastyar' ); ?></button></p>

					<h2><?php esc_html_e( 'Live chat', 'dastyar' ); ?></h2>
					<table class="form-table" role="presentation">
						<?php
						self::field( 'checkbox', 'live', __( 'Live chat', 'dastyar' ), __( 'Visitors leave their name and phone and you answer them from the Conversations page.', 'dastyar' ), array( 'text' => __( 'Let visitors chat with you on the site', 'dastyar' ) ) );
						self::field( 'text', 'human_label', __( 'Button text', 'dastyar' ) );
						self::field( 'textarea', 'human_phrases', __( 'Phrases that mean “I want a person”', 'dastyar' ), __( 'One per line.', 'dastyar' ), array( 'rows' => 4 ) );
						self::field( 'number', 'wait_minutes', __( 'Wait before showing other ways (minutes)', 'dastyar' ), '', array( 'min' => 1, 'max' => 60 ) );
						self::field( 'email', 'notify_email', __( 'Notification e-mail', 'dastyar' ), __( 'Empty = site admin e-mail.', 'dastyar' ), array( 'dir' => 'ltr' ) );
						self::field( 'text', 'telegram_chat_id', __( 'Telegram chat ID for alerts', 'dastyar' ), __( 'Optional. Your numeric chat ID; needs a bot token below.', 'dastyar' ), array( 'dir' => 'ltr' ) );
						self::secret( 'telegram', __( 'Telegram bot token', 'dastyar' ), __( 'Optional. From @BotFather.', 'dastyar' ) );
						?>
					</table>

					<h2><?php esc_html_e( 'Business messengers', 'dastyar' ); ?></h2>
					<p class="description"><?php esc_html_e( 'Shown next to (or instead of) the operators. Leave empty what you don\'t use.', 'dastyar' ); ?></p>
					<table class="form-table" role="presentation">
						<?php self::channel_fields( Settings::OPTION . '[channels]', Settings::channels() ); ?>
						<?php self::field( 'url', 'contact_url', __( 'Contact page', 'dastyar' ), '', array( 'dir' => 'ltr' ) ); ?>
					</table>
				</section>

				<section class="dastyar-panel" id="dastyar-panel-ai" role="tabpanel" aria-labelledby="dastyar-tab-ai" hidden>
					<p class="description"><?php esc_html_e( 'Without AI the assistant answers from your ready answers and the most relevant part of your pages. With AI it writes natural answers — but only from your site content. The key stays on your server and is never sent to the browser.', 'dastyar' ); ?></p>
					<table class="form-table" role="presentation">
						<?php
						self::field( 'checkbox', 'ai_enabled', __( 'AI answers', 'dastyar' ), '', array( 'text' => __( 'Use AI to write answers', 'dastyar' ) ) );
						self::secret( 'ai', __( 'API key', 'dastyar' ), __( 'Any OpenAI-compatible service.', 'dastyar' ) );
						self::field( 'url', 'ai_endpoint', __( 'Endpoint', 'dastyar' ), __( 'Chat-completions URL (HTTPS). OpenAI, OpenRouter, Groq, a self-hosted gateway…', 'dastyar' ), array( 'dir' => 'ltr' ) );
						self::field( 'text', 'ai_model', __( 'Model', 'dastyar' ), '', array( 'dir' => 'ltr' ) );
						self::field( 'number', 'ai_daily_cap', __( 'Daily limit', 'dastyar' ), __( 'Maximum AI answers per day. Protects your bill. 0 = off.', 'dastyar' ), array( 'min' => 0, 'max' => 100000 ) );
						self::field( 'textarea', 'ai_instructions', __( 'Extra instructions', 'dastyar' ), __( 'Tone, things to always mention, things to never say…', 'dastyar' ), array( 'rows' => 4 ) );
						?>
					</table>
				</section>

				<section class="dastyar-panel" id="dastyar-panel-advanced" role="tabpanel" aria-labelledby="dastyar-tab-advanced" hidden>
					<table class="form-table" role="presentation">
						<?php
						self::field( 'checkbox', 'hide_shop_pages', __( 'Shop pages', 'dastyar' ), __( 'WooCommerce and Easy Digital Downloads pages where the visitor is paying.', 'dastyar' ), array( 'text' => __( 'Hide on cart, checkout and account pages', 'dastyar' ) ) );
						self::field( 'text', 'exclude_pages', __( 'Hide on pages', 'dastyar' ), __( 'Comma separated page IDs (e.g. checkout).', 'dastyar' ), array( 'dir' => 'ltr' ) );
						self::field( 'checkbox', 'keep_data', __( 'On uninstall', 'dastyar' ), '', array( 'text' => __( 'Keep settings and conversations when the plugin is deleted', 'dastyar' ) ) );
						?>
					</table>
				</section>

				<?php submit_button(); ?>
			</form>
		</div>
		<?php
	}

	private static function channel_fields( string $base, array $values, bool $compact = false ): void {
		foreach ( Channels::labels() as $key => $label ) {
			$id    = 'dastyar-' . md5( $base ) . '-' . $key;
			$input = '<input type="text" class="regular-text" dir="ltr" id="' . esc_attr( $id ) . '" name="' . esc_attr( $base . '[' . $key . ']' ) . '" value="' . esc_attr( (string) ( $values[ $key ] ?? '' ) ) . '" placeholder="' . esc_attr( Channels::hint( $key ) ) . '">';
			if ( $compact ) {
				echo '<label class="dastyar-ch"><span>' . esc_html( $label ) . '</span>' . $input . '</label>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $input escaped above.
			} else {
				echo '<tr><th scope="row"><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label></th><td>' . $input . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}
		}
	}

	private static function operator_row( string $i, array $op ): void {
		$base  = Settings::OPTION . '[operators][' . $i . ']';
		$users = get_users(
			array(
				'capability' => \Dastyar\Rest::capability(),
				'fields'     => array( 'ID', 'display_name' ),
				'number'     => 200,
			)
		);
		?>
		<div class="dastyar-row dastyar-op-row">
			<div class="dastyar-op-row__main">
				<label><?php esc_html_e( 'Name', 'dastyar' ); ?><input type="text" name="<?php echo esc_attr( $base . '[name]' ); ?>" value="<?php echo esc_attr( $op['name'] ?? '' ); ?>"></label>
				<label><?php esc_html_e( 'Role', 'dastyar' ); ?><input type="text" name="<?php echo esc_attr( $base . '[title]' ); ?>" value="<?php echo esc_attr( $op['title'] ?? '' ); ?>" placeholder="<?php esc_attr_e( 'e.g. Sales', 'dastyar' ); ?>"></label>
				<label><?php esc_html_e( 'Photo', 'dastyar' ); ?><span class="dastyar-image"><input type="url" dir="ltr" name="<?php echo esc_attr( $base . '[photo]' ); ?>" value="<?php echo esc_attr( $op['photo'] ?? '' ); ?>"><button type="button" class="button" data-dastyar-media><?php esc_html_e( 'Choose image', 'dastyar' ); ?></button></span></label>
				<label><?php esc_html_e( 'WordPress account', 'dastyar' ); ?>
					<select name="<?php echo esc_attr( $base . '[user_id]' ); ?>">
						<option value="0"><?php esc_html_e( '— None —', 'dastyar' ); ?></option>
						<?php foreach ( $users as $u ) : ?>
							<option value="<?php echo (int) $u->ID; ?>" <?php selected( (int) ( $op['user_id'] ?? 0 ), (int) $u->ID ); ?>><?php echo esc_html( $u->display_name ); ?></option>
						<?php endforeach; ?>
					</select>
				</label>
			</div>
			<div class="dastyar-op-row__channels"><?php self::channel_fields( $base . '[channels]', (array) ( $op['channels'] ?? array() ), true ); ?></div>
			<button type="button" class="button-link button-link-delete" data-dastyar-remove><?php esc_html_e( 'Remove', 'dastyar' ); ?></button>
		</div>
		<?php
	}

	private static function faq_row( string $i, array $row ): void {
		$base = Settings::OPTION . '[faq][' . $i . ']';
		?>
		<div class="dastyar-row dastyar-faq__row">
			<p>
				<label><?php esc_html_e( 'Topic', 'dastyar' ); ?><input type="text" name="<?php echo esc_attr( $base . '[q]' ); ?>" value="<?php echo esc_attr( $row['q'] ); ?>"></label>
				<label><?php esc_html_e( 'Keywords (comma separated)', 'dastyar' ); ?><input type="text" name="<?php echo esc_attr( $base . '[keys]' ); ?>" value="<?php echo esc_attr( $row['keys'] ); ?>"></label>
			</p>
			<label><?php esc_html_e( 'Answer', 'dastyar' ); ?><textarea rows="3" name="<?php echo esc_attr( $base . '[a]' ); ?>"><?php echo esc_textarea( $row['a'] ); ?></textarea></label>
			<button type="button" class="button-link button-link-delete" data-dastyar-remove><?php esc_html_e( 'Remove', 'dastyar' ); ?></button>
		</div>
		<?php
	}
}
