<?php
/**
 * Plugin Name: CF Stream Block
 * Plugin URI:  https://github.com/saltadmindev/wp-cf-stream
 * Description: Gutenberg block to browse and embed Cloudflare Stream videos.
 * Version:     1.0.0
 * Author:      Salt Media
 * License:     GPL-2.0-or-later
 * Text Domain: cf-stream
 */

defined( 'ABSPATH' ) || exit;

// ---------------------------------------------------------------------------
// Settings page
// ---------------------------------------------------------------------------

add_action( 'admin_menu', function () {
	add_options_page(
		'CF Stream Settings',
		'CF Stream',
		'manage_options',
		'cf-stream-settings',
		'cf_stream_settings_page'
	);
} );

add_action( 'admin_init', function () {
	register_setting( 'cf_stream', 'cf_stream_account_id',    [ 'sanitize_callback' => 'sanitize_text_field' ] );
	register_setting( 'cf_stream', 'cf_stream_api_token',     [ 'sanitize_callback' => 'sanitize_text_field' ] );
	register_setting( 'cf_stream', 'cf_stream_customer_code', [ 'sanitize_callback' => 'sanitize_text_field' ] );
} );

function cf_stream_settings_page() {
	?>
	<div class="wrap">
		<h1>Cloudflare Stream Settings</h1>
		<form method="post" action="options.php">
			<?php settings_fields( 'cf_stream' ); ?>
			<table class="form-table">
				<tr>
					<th scope="row">Account ID</th>
					<td>
						<input type="text" name="cf_stream_account_id"
							value="<?php echo esc_attr( get_option( 'cf_stream_account_id' ) ); ?>"
							class="regular-text" />
						<p class="description">Found in the Cloudflare dashboard sidebar.</p>
					</td>
				</tr>
				<tr>
					<th scope="row">API Token</th>
					<td>
						<input type="password" name="cf_stream_api_token"
							value="<?php echo esc_attr( get_option( 'cf_stream_api_token' ) ); ?>"
							class="regular-text" />
						<p class="description">Needs <strong>Stream:Read</strong> permission.</p>
					</td>
				</tr>
				<tr>
					<th scope="row">Customer Code</th>
					<td>
						<input type="text" name="cf_stream_customer_code"
							value="<?php echo esc_attr( get_option( 'cf_stream_customer_code', 'srned4fml3cl8zf1' ) ); ?>"
							class="regular-text" />
						<p class="description">
							The <code>customer-<strong>XXXX</strong></code> part of your Stream embed URL.
						</p>
					</td>
				</tr>
			</table>
			<?php submit_button(); ?>
		</form>
	</div>
	<?php
}

// ---------------------------------------------------------------------------
// REST endpoint — proxy to CF API (keeps token server-side)
// ---------------------------------------------------------------------------

add_action( 'rest_api_init', function () {
	register_rest_route( 'cf-stream/v1', '/videos', [
		'methods'             => 'GET',
		'callback'            => 'cf_stream_get_videos',
		'permission_callback' => function () {
			return current_user_can( 'edit_posts' );
		},
	] );
} );

function cf_stream_get_videos() {
	$account_id    = get_option( 'cf_stream_account_id' );
	$api_token     = get_option( 'cf_stream_api_token' );
	$customer_code = get_option( 'cf_stream_customer_code', 'srned4fml3cl8zf1' );

	if ( ! $account_id || ! $api_token ) {
		return new WP_Error(
			'missing_config',
			'CF Stream is not configured. Go to Settings → CF Stream.',
			[ 'status' => 503 ]
		);
	}

	$response = wp_remote_get(
		"https://api.cloudflare.com/client/v4/accounts/{$account_id}/stream",
		[
			'headers' => [
				'Authorization' => "Bearer {$api_token}",
				'Content-Type'  => 'application/json',
			],
			'timeout' => 20,
		]
	);

	if ( is_wp_error( $response ) ) {
		return new WP_Error( 'fetch_failed', $response->get_error_message(), [ 'status' => 502 ] );
	}

	$body = json_decode( wp_remote_retrieve_body( $response ), true );

	if ( empty( $body['success'] ) ) {
		$msg = $body['errors'][0]['message'] ?? 'Unknown Cloudflare API error';
		return new WP_Error( 'cf_api_error', $msg, [ 'status' => 502 ] );
	}

	$videos = array_map( function ( $v ) use ( $customer_code ) {
		return [
			'uid'       => $v['uid'],
			'name'      => $v['meta']['name'] ?? $v['uid'],
			'thumbnail' => "https://customer-{$customer_code}.cloudflarestream.com/{$v['uid']}/thumbnails/thumbnail.jpg",
			'duration'  => $v['duration'] ?? null,
			'created'   => $v['created'] ?? null,
		];
	}, $body['result'] ?? [] );

	// Only return videos that are ready to stream
	$videos = array_values( array_filter( $videos, fn( $v ) => ! empty( $body['result'][ array_search( $v, $videos ) ]['readyToStream'] ) ) );

	// Re-map cleanly after filter
	$ready = [];
	foreach ( $body['result'] ?? [] as $v ) {
		if ( empty( $v['readyToStream'] ) ) {
			continue;
		}
		$ready[] = [
			'uid'       => $v['uid'],
			'name'      => $v['meta']['name'] ?? $v['uid'],
			'thumbnail' => "https://customer-{$customer_code}.cloudflarestream.com/{$v['uid']}/thumbnails/thumbnail.jpg",
			'duration'  => $v['duration'] ?? null,
			'created'   => $v['created'] ?? null,
		];
	}

	return [
		'videos'       => $ready,
		'customerCode' => $customer_code,
	];
}

// ---------------------------------------------------------------------------
// Block registration
// ---------------------------------------------------------------------------

add_action( 'init', function () {
	$asset = file_exists( __DIR__ . '/build/index.asset.php' )
		? include __DIR__ . '/build/index.asset.php'
		: [ 'dependencies' => [], 'version' => '1.0.0' ];

	wp_register_script(
		'saltmedia-cf-stream-editor',
		plugins_url( 'build/index.js', __FILE__ ),
		$asset['dependencies'],
		$asset['version']
	);

	wp_localize_script( 'saltmedia-cf-stream-editor', 'cfStreamSettings', [
		'customerCode' => get_option( 'cf_stream_customer_code', 'srned4fml3cl8zf1' ),
		'configured'   => ! empty( get_option( 'cf_stream_account_id' ) ) && ! empty( get_option( 'cf_stream_api_token' ) ),
	] );

	wp_register_style(
		'saltmedia-cf-stream-editor-style',
		plugins_url( 'build/index.css', __FILE__ ),
		[],
		$asset['version']
	);

	wp_register_style(
		'saltmedia-cf-stream-style',
		plugins_url( 'build/style-index.css', __FILE__ ),
		[],
		$asset['version']
	);

	register_block_type( __DIR__ . '/block.json', [
		'render_callback' => 'cf_stream_render_block',
		'editor_script'   => 'saltmedia-cf-stream-editor',
		'editor_style'    => 'saltmedia-cf-stream-editor-style',
		'style'           => 'saltmedia-cf-stream-style',
	] );
} );

// ---------------------------------------------------------------------------
// Frontend render (server-side so settings changes take effect immediately)
// ---------------------------------------------------------------------------

function cf_stream_render_block( $attributes ) {
	$uid           = sanitize_text_field( $attributes['videoUid'] ?? '' );
	$title         = sanitize_text_field( $attributes['videoTitle'] ?? '' );
	$customer_code = get_option( 'cf_stream_customer_code', 'srned4fml3cl8zf1' );
	$aspect        = $attributes['aspectRatio'] ?? '16:9';

	if ( ! $uid ) {
		return '';
	}

	// Build wrapper style per aspect ratio.
	// Portrait/square: cap width so height never exceeds the viewport.
	// Landscape: width fills container and height follows.
	$css_aspect = str_replace( ':', '/', $aspect ); // e.g. "16:9" → "16/9"
	if ( $aspect === '9:16' ) {
		$wrapper_style = "position:relative;width:min(100%,calc(100svh * 9 / 16));aspect-ratio:9/16;margin:0 auto;background:#000;";
	} elseif ( $aspect === '1:1' ) {
		$wrapper_style = "position:relative;width:min(100%,100svh);aspect-ratio:1/1;margin:0 auto;background:#000;";
	} else {
		// 16:9 and 4:3 — landscape
		$wrapper_style = "position:relative;width:100%;aspect-ratio:{$css_aspect};background:#000;";
	}

	// Build iframe src query string
	$params = [];
	if ( ! empty( $attributes['controls'] ) )  $params['controls']  = 'true';
	if ( ! empty( $attributes['autoplay'] ) )  $params['autoplay']  = 'true';
	if ( ! empty( $attributes['loop'] ) )      $params['loop']      = 'true';
	if ( ! empty( $attributes['muted'] ) )     $params['muted']     = 'true';
	if ( ! empty( $attributes['preload'] ) )   $params['preload']   = 'true';

	// Poster thumbnail
	$poster = "https://customer-{$customer_code}.cloudflarestream.com/{$uid}/thumbnails/thumbnail.jpg?height=600";
	$params['poster'] = $poster;

	$src     = esc_url( "https://customer-{$customer_code}.cloudflarestream.com/{$uid}/iframe?" . http_build_query( $params ) );
	$loading = ! empty( $attributes['lazy'] ) ? ' loading="lazy"' : '';

	return sprintf(
		'<div class="wp-block-saltmedia-cf-stream"><div class="cf-stream-wrapper" style="%s"><iframe src="%s" style="border:none;position:absolute;top:0;left:0;height:100%%;width:100%%;" allow="accelerometer; gyroscope; autoplay; encrypted-media; picture-in-picture;" allowfullscreen="true" title="%s"%s></iframe></div></div>',
		esc_attr( $wrapper_style ),
		$src,
		esc_attr( $title ),
		$loading
	);
}
