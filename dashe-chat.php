<?php
/**
 * Plugin Name: Dashe Chat
 * Plugin URI: https://www.getdashe.com/install
 * Description: Add Dashe live chat, AI assistance and appointment booking to your website using your existing Dashe workspace.
 * Version: 1.1.0
 * Requires at least: 6.5
 * Requires PHP: 7.4
 * Author: Dashe
 * Author URI: https://www.getdashe.com/
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: dashe-chat
 *
 * @package DasheChat
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'DASHE_CHAT_VERSION', '1.1.0' );

/** Read per-site options without creating records or contacting Dashe. */
function dashe_chat_options() {
	return wp_parse_args(
		(array) get_option( 'dashe_chat_settings', array() ),
		array(
			'public_key'       => '',
			'enabled'          => 0,
			'remember'         => 0,
			'consent_required' => 0,
			'exclude_commerce' => 1,
			'excluded_paths'   => '',
		)
	);
}

/** Only public installation identifiers are accepted; never arbitrary markup. */
function dashe_chat_valid_key( $key ) {
	return is_string( $key ) && 1 === preg_match( '/\Apk_live_[A-Za-z0-9]{16,64}\z/', $key );
}

/** Validate the Settings API submission; its options.php handler enforces capability and nonce. */
function dashe_chat_sanitize( $input ) {
	$old   = dashe_chat_options();
	$input = is_array( $input ) ? $input : array();
	$key   = isset( $input['public_key'] ) && is_string( $input['public_key'] ) ? trim( $input['public_key'] ) : '';
	if ( ( isset( $input['public_key'] ) && ! is_string( $input['public_key'] ) ) || ( '' !== $key && ! dashe_chat_valid_key( $key ) ) ) {
		add_settings_error( 'dashe_chat_settings', 'dashe_chat_key', __( 'Use only the public widget key beginning with pk_live_. Do not paste a script, password or API secret. Your previous settings were kept.', 'dashe-chat' ) );
		return $old;
	}
	$raw_paths = isset( $input['excluded_paths'] ) && is_string( $input['excluded_paths'] ) ? $input['excluded_paths'] : '';
	$paths     = array();
	foreach ( preg_split( '/\r\n|\r|\n/', $raw_paths ) as $line ) {
		$line = trim( $line );
		if ( '' === $line ) {
			continue;
		}
		// A literal URL path, optionally ending in /*. No query strings or remote URLs.
		if ( strlen( $line ) > 300 || ! preg_match( '~\A/(?!/)[A-Za-z0-9/_%.\-]*(?:\*)?\z~', $line ) || ( false !== strpos( $line, '*' ) && '/*' !== substr( $line, -2 ) ) || false !== strpos( $line, '..' ) ) {
			add_settings_error( 'dashe_chat_settings', 'dashe_chat_paths', __( 'Enter one path per line, such as /private or /members/*. Use paths without a domain, query string or fragment. Your previous settings were kept.', 'dashe-chat' ) );
			return $old;
		}
		$paths[] = $line;
	}
	if ( count( $paths ) > 100 ) {
		add_settings_error( 'dashe_chat_settings', 'dashe_chat_path_limit', __( 'Use no more than 100 excluded paths. Your previous settings were kept.', 'dashe-chat' ) );
		return $old;
	}
	if ( ! empty( $input['enabled'] ) && '' === $key ) {
		add_settings_error( 'dashe_chat_settings', 'dashe_chat_missing_key', __( 'Add your public widget key before enabling Dashe.', 'dashe-chat' ) );
	}
	return array(
		'public_key'       => $key,
		'enabled'          => ! empty( $input['enabled'] ) && '' !== $key ? 1 : 0,
		'remember'         => ! empty( $input['remember'] ) ? 1 : 0,
		'consent_required' => ! empty( $input['consent_required'] ) ? 1 : 0,
		'exclude_commerce' => ! empty( $input['exclude_commerce'] ) ? 1 : 0,
		'excluded_paths'   => implode( "\n", array_unique( $paths ) ),
	);
}

/** Register only our own settings. */
function dashe_chat_register_settings() {
	register_setting( 'dashe_chat', 'dashe_chat_settings', array( 'type' => 'array', 'sanitize_callback' => 'dashe_chat_sanitize', 'show_in_rest' => false ) );
	if ( function_exists( 'wp_add_privacy_policy_content' ) ) {
		wp_add_privacy_policy_content(
			'Dashe Chat',
			'<p>' . esc_html__( 'Suggested text — adapt to your configuration: We use Dashe to provide website chat and, when enabled, appointment booking. When the widget loads, your browser connects to Dashe and sends connection information, page context and chat activity. Information you submit in chat or booking is processed by Dashe for our business. The widget uses browser session storage to resume a chat. If we enable returning-browser recognition, it also stores a random identifier in local storage. Optional calls require your separate microphone or camera permission. Ask us about the settings, retention and service providers that apply to this website.', 'dashe-chat' ) . '</p>'
		);
	}
}
add_action( 'admin_init', 'dashe_chat_register_settings' );

/** Add a conventional, narrowly scoped settings screen. */
function dashe_chat_admin_menu() {
	add_options_page( __( 'Dashe Chat', 'dashe-chat' ), __( 'Dashe Chat', 'dashe-chat' ), 'manage_options', 'dashe-chat', 'dashe_chat_settings_page' );
}
add_action( 'admin_menu', 'dashe_chat_admin_menu' );

/** Link directly from the plugin list. */
function dashe_chat_action_links( $links ) {
	array_unshift( $links, '<a href="' . esc_url( admin_url( 'options-general.php?page=dashe-chat' ) ) . '">' . esc_html__( 'Settings', 'dashe-chat' ) . '</a>' );
	return $links;
}
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), 'dashe_chat_action_links' );

/** Render fields with WordPress styles; no remote assets or iframe-based sign-in. */
function dashe_chat_settings_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$options = dashe_chat_options();
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Dashe Chat', 'dashe-chat' ); ?></h1>
		<p><?php esc_html_e( 'Connect your website to your Dashe workspace. Your inbox, team, appearance, availability and plan stay in Dashe.', 'dashe-chat' ); ?></p>
		<ol>
			<li><a href="https://www.getdashe.com/app#install" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Open Dashe → Install', 'dashe-chat' ); ?></a> — <?php esc_html_e( 'sign in and select the correct workspace.', 'dashe-chat' ); ?></li>
			<li><?php esc_html_e( 'Register this website hostname in Dashe:', 'dashe-chat' ); ?> <code><?php echo esc_html( wp_parse_url( home_url(), PHP_URL_HOST ) ); ?></code></li>
			<li><?php esc_html_e( 'Copy the public key under Advanced: widget key, paste it below, then enable the widget and save.', 'dashe-chat' ); ?></li>
		</ol>
		<p><?php esc_html_e( 'An active Dashe workspace is required. Your administrator can arrange access through the Dashe console. Installing this plugin does not purchase or change a subscription.', 'dashe-chat' ); ?></p>
		<?php settings_errors( 'dashe_chat_settings' ); ?>
		<form method="post" action="options.php">
			<?php settings_fields( 'dashe_chat' ); ?>
			<table class="form-table" role="presentation">
				<tr><th scope="row"><label for="dashe-public-key"><?php esc_html_e( 'Public widget key', 'dashe-chat' ); ?></label></th><td>
					<input type="text" class="regular-text code" id="dashe-public-key" name="dashe_chat_settings[public_key]" value="<?php echo esc_attr( $options['public_key'] ); ?>" placeholder="pk_live_…" autocomplete="off" spellcheck="false" aria-describedby="dashe-key-help">
					<p class="description" id="dashe-key-help"><?php esc_html_e( 'This public identifier is visible in your website source. Never enter a password, private API token or full script here.', 'dashe-chat' ); ?></p>
				</td></tr>
				<tr><th scope="row"><?php esc_html_e( 'Widget', 'dashe-chat' ); ?></th><td><label><input type="checkbox" name="dashe_chat_settings[enabled]" value="1" <?php checked( $options['enabled'], 1 ); ?>> <?php esc_html_e( 'Enable Dashe and allow the widget to connect to the Dashe service on eligible pages.', 'dashe-chat' ); ?></label></td></tr>
				<tr><th scope="row"><?php esc_html_e( 'Visitor recognition', 'dashe-chat' ); ?></th><td><label><input type="checkbox" name="dashe_chat_settings[remember]" value="1" <?php checked( $options['remember'], 1 ); ?>> <?php esc_html_e( 'Remember returning browsers using a random local-storage identifier.', 'dashe-chat' ); ?></label><p class="description"><?php esc_html_e( 'Off by default. Session storage still supports the current chat. Turning this off does not delete previously stored customer profiles in Dashe.', 'dashe-chat' ); ?></p></td></tr>
				<tr><th scope="row"><?php esc_html_e( 'Consent manager', 'dashe-chat' ); ?></th><td><label><input type="checkbox" name="dashe_chat_settings[consent_required]" value="1" <?php checked( $options['consent_required'], 1 ); ?>> <?php esc_html_e( 'Wait for my consent manager before loading Dashe.', 'dashe-chat' ); ?></label><p class="description"><?php esc_html_e( 'Requires configuration by your website administrator. See the consent instructions below. The widget stays hidden until consent is supplied on this page.', 'dashe-chat' ); ?></p></td></tr>
				<tr><th scope="row"><?php esc_html_e( 'WooCommerce', 'dashe-chat' ); ?></th><td><label><input type="checkbox" name="dashe_chat_settings[exclude_commerce]" value="1" <?php checked( $options['exclude_commerce'], 1 ); ?>> <?php esc_html_e( 'Exclude cart, checkout and customer-account pages.', 'dashe-chat' ); ?></label><p class="description"><?php esc_html_e( 'Product and shop pages remain eligible. This plugin does not read orders, customer accounts or payment details.', 'dashe-chat' ); ?></p></td></tr>
				<tr><th scope="row"><label for="dashe-paths"><?php esc_html_e( 'Other excluded paths', 'dashe-chat' ); ?></label></th><td><textarea class="large-text code" rows="5" id="dashe-paths" name="dashe_chat_settings[excluded_paths]" aria-describedby="dashe-path-help"><?php echo esc_textarea( $options['excluded_paths'] ); ?></textarea><p class="description" id="dashe-path-help"><?php esc_html_e( 'One URL path per line: /private matches that page; /members/* matches that page and its descendants. Include any subdirectory in your website URL. Exclusions run before the widget loads. Admin, previews, feeds, search results and password-protected pages are always excluded.', 'dashe-chat' ); ?></p></td></tr>
			</table>
			<?php submit_button(); ?>
		</form>
		<h2><?php esc_html_e( 'Check your installation', 'dashe-chat' ); ?></h2>
		<p><?php esc_html_e( 'After saving, clear your WordPress, hosting and CDN page caches. Open a public page, then use Check installation in Dashe. A saved key alone does not confirm that the widget is running: the domain must be allowed and the workspace must have access.', 'dashe-chat' ); ?></p>
		<p><a class="button" href="<?php echo esc_url( home_url( '/' ) ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Open website', 'dashe-chat' ); ?></a> <a class="button" href="https://www.getdashe.com/app#install" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Check in Dashe', 'dashe-chat' ); ?></a></p>
		<p><?php esc_html_e( 'Remove an older Dashe snippet or tag-manager installation before enabling this plugin. Deactivate the plugin to stop adding the widget; clear page caches afterward. This does not cancel your Dashe subscription or delete conversations.', 'dashe-chat' ); ?></p>
		<details><summary><?php esc_html_e( 'Consent-manager instructions', 'dashe-chat' ); ?></summary>
			<p><?php esc_html_e( 'After your consent manager records the required permission, set the following flag and dispatch this event. Repeat on each allowed page; this plugin does not store consent.', 'dashe-chat' ); ?></p>
			<pre>window.dasheChatConsent = true;
document.dispatchEvent(new Event('dashe:consent'));</pre>
			<p><?php esc_html_e( 'On withdrawal, clear the flag and reload the page with consent denied. An already loaded chat session cannot be undone by merely removing its script tag. Do not load another Dashe snippet outside this gate.', 'dashe-chat' ); ?></p>
		</details>
		<h2><?php esc_html_e( 'Data and service', 'dashe-chat' ); ?></h2>
		<p><?php esc_html_e( 'When enabled and any configured consent gate is satisfied, the visitor browser downloads the widget from www.getdashe.com and connects to Dashe. The service receives network information, page context (including URL/referrer context), chat activity, submitted contact details and any booking information. Optional media calls and configured third-party media may contact additional providers. Review your service agreement and update your website privacy notice for the features you enable.', 'dashe-chat' ); ?></p>
		<p><a href="https://www.getdashe.com/" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'About Dashe', 'dashe-chat' ); ?></a> · <a href="https://www.getdashe.com/privacy" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Privacy policy', 'dashe-chat' ); ?></a> · <a href="https://www.getdashe.com/terms" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Terms of service', 'dashe-chat' ); ?></a> · <a href="mailto:support@getdashe.com"><?php esc_html_e( 'Contact Dashe support', 'dashe-chat' ); ?></a></p>
	</div>
	<?php
}

/** Match exact paths or a trailing /* prefix, ignoring trailing slashes. */
function dashe_chat_path_excluded( $path, $rules ) {
	$path = rtrim( rawurldecode( $path ), '/' );
	foreach ( explode( "\n", $rules ) as $rule ) {
		$rule = trim( $rule );
		if ( '' === $rule ) {
			continue;
		}
		$prefix = '/*' === substr( $rule, -2 );
		$rule   = rtrim( rawurldecode( $prefix ? substr( $rule, 0, -2 ) : $rule ), '/' );
		if ( $path === $rule || ( $prefix && 0 === strpos( $path, $rule . '/' ) ) ) {
			return true;
		}
	}
	return false;
}

/** Decide on the server, before even the local loader is enqueued. */
function dashe_chat_should_load() {
	$options = dashe_chat_options();
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only suppress output on preview requests; never mutate state.
	$preview = isset( $_GET['preview'] ) || is_preview() || is_customize_preview();
	if ( empty( $options['enabled'] ) || ! dashe_chat_valid_key( $options['public_key'] ) || is_admin() || is_feed() || $preview || is_search() || is_404() || ( is_singular() && post_password_required() ) ) {
		return false;
	}
	if ( ! empty( $options['exclude_commerce'] ) && ( ( function_exists( 'is_cart' ) && is_cart() ) || ( function_exists( 'is_checkout' ) && is_checkout() ) || ( function_exists( 'is_account_page' ) && is_account_page() ) ) ) {
		return false;
	}
	// REQUEST_URI preserves the displayed path, including subdirectory installs and plain permalinks.
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only public-page routing, no action or settings mutation.
	$uri  = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/';
	$path = wp_parse_url( $uri, PHP_URL_PATH );
	return ! dashe_chat_path_excluded( is_string( $path ) ? $path : '/', $options['excluded_paths'] );
}

/** Enqueue a bundled loader. No server-side HTTP requests or private credentials. */
function dashe_chat_enqueue() {
	if ( dashe_chat_should_load() ) {
		wp_enqueue_script( 'dashe-chat-loader', plugins_url( 'assets/loader.js', __FILE__ ), array(), DASHE_CHAT_VERSION, array( 'strategy' => 'defer', 'in_footer' => true ) );
	}
}
add_action( 'wp_enqueue_scripts', 'dashe_chat_enqueue' );

/** Pass escaped configuration without inline script or arbitrary remote script URLs. */
function dashe_chat_script_tag( $tag, $handle ) {
	if ( 'dashe-chat-loader' !== $handle ) {
		return $tag;
	}
	$options = dashe_chat_options();
	$html    = new WP_HTML_Tag_Processor( $tag );
	if ( $html->next_tag( 'SCRIPT' ) ) {
		$html->set_attribute( 'data-dashe-wp-key', $options['public_key'] );
		$html->set_attribute( 'data-dashe-wp-remember', empty( $options['remember'] ) ? 'false' : 'true' );
		$html->set_attribute( 'data-dashe-wp-consent', empty( $options['consent_required'] ) ? 'false' : 'true' );
	}
	return $html->get_updated_html();
}
add_filter( 'script_loader_tag', 'dashe_chat_script_tag', 10, 2 );

require_once __DIR__ . '/includes/seo.php';
