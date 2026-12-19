<?php
/**
 * Optional site-specific lazy gate for YukiCat Slider 1.0.15.
 *
 * Require immediately after inc/yukicat-image-performance.php.
 * Supported frontend route events are documented in js/yukicat-slider-gate.js.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Check whether this request is a normal frontend page on the target site.
 *
 * @return bool
 */
function yukicat_slider_gate_is_eligible_request() {
	if ( ! function_exists( 'yukicat_is_target_site' ) || ! yukicat_is_target_site() ) {
		return false;
	}
	if ( is_admin() ) {
		return false;
	}
	if ( function_exists( 'wp_is_json_request' ) && wp_is_json_request() ) {
		return false;
	}
	if ( function_exists( 'is_feed' ) && is_feed() ) {
		return false;
	}
	if ( function_exists( 'is_embed' ) && is_embed() ) {
		return false;
	}
	if ( function_exists( 'is_customize_preview' ) && is_customize_preview() ) {
		return false;
	}
	return true;
}

/**
 * Parse a URL using WordPress helper when available.
 *
 * @param string $url URL to parse.
 * @return array|false
 */
function yukicat_slider_gate_parse_url( $url ) {
	if ( function_exists( 'wp_parse_url' ) ) {
		return wp_parse_url( $url );
	}
	return parse_url( $url ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url
}

/**
 * Validate a registered plugin script URL matches the exact same-origin path
 * with no pre-added query string or fragment.
 *
 * @param mixed  $src      Script src.
 * @param string $filename Expected filename under assets/js/.
 * @return bool
 */
function yukicat_slider_gate_is_valid_plugin_src( $src, $filename ) {
	if ( ! is_string( $src ) || $src === '' ) {
		return false;
	}
	if ( strpos( $src, '?' ) !== false || strpos( $src, '#' ) !== false || strpos( $src, '\\' ) !== false ) {
		return false;
	}
	if ( strpos( $src, '..' ) !== false ) {
		return false;
	}

	$parts = yukicat_slider_gate_parse_url( $src );
	if ( ! is_array( $parts ) || empty( $parts['path'] ) ) {
		return false;
	}
	if ( isset( $parts['query'] ) || isset( $parts['fragment'] ) || isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
		return false;
	}

	$home       = home_url( '/' );
	$home_parts = yukicat_slider_gate_parse_url( $home );
	if ( ! is_array( $home_parts ) || empty( $home_parts['scheme'] ) || empty( $home_parts['host'] ) ) {
		return false;
	}

	$has_scheme = isset( $parts['scheme'] );
	$has_host   = isset( $parts['host'] );

	if ( $has_scheme || $has_host ) {
		if ( ! $has_scheme || ! $has_host ) {
			return false;
		}
		if ( strtolower( (string) $parts['scheme'] ) !== strtolower( (string) $home_parts['scheme'] ) ) {
			return false;
		}
		if ( strtolower( (string) $parts['host'] ) !== strtolower( (string) $home_parts['host'] ) ) {
			return false;
		}
		$src_port  = isset( $parts['port'] ) ? (int) $parts['port'] : null;
		$home_port = isset( $home_parts['port'] ) ? (int) $home_parts['port'] : null;
		if ( $src_port !== $home_port ) {
			return false;
		}
	} else {
		if ( strpos( $src, '//' ) === 0 || strpos( $src, '/' ) !== 0 ) {
			return false;
		}
	}

	$home_path     = isset( $home_parts['path'] ) ? rtrim( (string) $home_parts['path'], '/' ) : '';
	$expected_path = $home_path . '/wp-content/plugins/yukicatslider/assets/js/' . $filename;
	return (string) $parts['path'] === $expected_path;
}

/**
 * Verify a dependency entry has no inline data or unusual metadata.
 *
 * @param object $item WP_Dependency script item.
 * @return bool
 */
function yukicat_slider_gate_has_safe_metadata( $item ) {
	if ( ! is_object( $item ) ) {
		return false;
	}
	if ( ! empty( $item->textdomain ) ) {
		return false;
	}
	if ( empty( $item->extra ) ) {
		return true;
	}
	if ( ! is_array( $item->extra ) ) {
		return false;
	}
	foreach ( $item->extra as $key => $value ) {
		if ( $key === 'group' ) {
			if ( $value !== 0 && $value !== 1 ) {
				return false;
			}
			continue;
		}
		return false;
	}
	return true;
}

/**
 * Check that no other registered script depends on either slider handle.
 *
 * @param WP_Scripts $wp_scripts Scripts registry.
 * @param array      $targets    Slider handles.
 * @return bool
 */
function yukicat_slider_gate_has_external_dependents( $wp_scripts, $targets ) {
	if ( empty( $wp_scripts->registered ) || ! is_array( $wp_scripts->registered ) ) {
		return false;
	}
	foreach ( $wp_scripts->registered as $handle => $item ) {
		if ( in_array( $handle, $targets, true ) ) {
			continue;
		}
		if ( is_object( $item ) && isset( $item->deps ) && is_array( $item->deps ) ) {
			foreach ( $targets as $target ) {
				if ( in_array( $target, $item->deps, true ) ) {
					return true;
				}
			}
		}
	}
	return false;
}

/**
 * Conditionally gate YukiCat Slider 1.0.15 behind the local loader script.
 *
 * Fails open on any unexpected version, URL, dependency, metadata, or conflict.
 */
function yukicat_slider_gate_maybe_enqueue() {
	if ( ! yukicat_slider_gate_is_eligible_request() ) {
		return;
	}

	$wp_scripts = wp_scripts();
	if ( ! is_object( $wp_scripts ) || ! isset( $wp_scripts->registered, $wp_scripts->queue ) ) {
		return;
	}

	$front_handle  = 'yukicat-bas-frontend';
	$init_handle   = 'yukicat-bas-init';
	$loader_handle = 'yukicat-slider-gate';
	$expected_ver  = '1.0.15';
	$targets       = array( $front_handle, $init_handle );

	if ( isset( $wp_scripts->registered[ $loader_handle ] ) ) {
		return;
	}

	$loader_rel  = 'js/yukicat-slider-gate.js';
	$loader_path = get_theme_file_path( $loader_rel );
	if ( ! is_string( $loader_path ) || $loader_path === '' || ! is_file( $loader_path ) || ! is_readable( $loader_path ) ) {
		return;
	}

	foreach ( $targets as $handle ) {
		if ( ! isset( $wp_scripts->registered[ $handle ] ) ) {
			return;
		}
		if ( ! in_array( $handle, $wp_scripts->queue, true ) ) {
			return;
		}
		if ( isset( $wp_scripts->done ) && is_array( $wp_scripts->done ) && in_array( $handle, $wp_scripts->done, true ) ) {
			return;
		}
		if ( isset( $wp_scripts->printed ) && is_array( $wp_scripts->printed ) && in_array( $handle, $wp_scripts->printed, true ) ) {
			return;
		}
	}

	$front_item = $wp_scripts->registered[ $front_handle ];
	$init_item  = $wp_scripts->registered[ $init_handle ];

	if ( ! is_object( $front_item ) || ! is_object( $init_item ) ) {
		return;
	}
	if ( $front_item->ver !== $expected_ver || $init_item->ver !== $expected_ver ) {
		return;
	}
	if ( ! yukicat_slider_gate_is_valid_plugin_src( $front_item->src, 'frontend.js' ) ) {
		return;
	}
	if ( ! yukicat_slider_gate_is_valid_plugin_src( $init_item->src, 'init.js' ) ) {
		return;
	}

	$front_deps = isset( $front_item->deps ) && is_array( $front_item->deps ) ? array_values( $front_item->deps ) : null;
	$init_deps  = isset( $init_item->deps ) && is_array( $init_item->deps ) ? array_values( $init_item->deps ) : null;

	if ( $front_deps !== array() ) {
		return;
	}
	if ( $init_deps !== array() && $init_deps !== array( $front_handle ) ) {
		return;
	}

	if ( ! yukicat_slider_gate_has_safe_metadata( $front_item ) || ! yukicat_slider_gate_has_safe_metadata( $init_item ) ) {
		return;
	}
	if ( yukicat_slider_gate_has_external_dependents( $wp_scripts, $targets ) ) {
		return;
	}

	$loader_uri = get_theme_file_uri( $loader_rel );
	if ( ! is_string( $loader_uri ) || $loader_uri === '' ) {
		return;
	}
	$loader_origin = yukicat_slider_gate_parse_url( $loader_uri );
	$home_origin = yukicat_slider_gate_parse_url( home_url( '/' ) );
	if ( ! is_array( $loader_origin ) || ! is_array( $home_origin )
		|| ( $loader_origin['scheme'] ?? null ) !== ( $home_origin['scheme'] ?? null )
		|| strtolower( $loader_origin['host'] ?? '' ) !== strtolower( $home_origin['host'] ?? '' )
		|| ( $loader_origin['port'] ?? null ) !== ( $home_origin['port'] ?? null )
		|| isset( $loader_origin['user'] ) || isset( $loader_origin['pass'] )
		|| isset( $loader_origin['query'] ) || isset( $loader_origin['fragment'] ) ) {
		return;
	}
	$mtime      = filemtime( $loader_path );
	$loader_ver = ( $mtime !== false ) ? (string) $mtime : '1.0.0';

	$frontend_url = add_query_arg( 'ver', $expected_ver, $front_item->src );
	$init_url     = add_query_arg( 'ver', $expected_ver, $init_item->src );

	$config = array(
		'version'  => $expected_ver,
		'selector' => 'yukicat-slider,.yukicat-bas-container',
		'frontend' => array(
			'id'  => $front_handle . '-js',
			'src' => $frontend_url,
		),
		'init'     => array(
			'id'  => $init_handle . '-js',
			'src' => $init_url,
		),
		'events'   => array( 'pjax:complete', 'pjax:end', 'post-load' ),
	);

	$encoded = wp_json_encode( $config, JSON_HEX_TAG );
	if ( ! is_string( $encoded ) || $encoded === '' ) {
		return;
	}

	$inline = '(function(w){if(!w.yukicatSliderGateConfig){var c=' . $encoded . ';if(Object.freeze){Object.freeze(c.frontend);Object.freeze(c.init);Object.freeze(c.events);Object.freeze(c);}Object.defineProperty(w,"yukicatSliderGateConfig",{value:c,writable:false,configurable:false,enumerable:false});}})(window);';

	wp_register_script( $loader_handle, $loader_uri, array(), $loader_ver, true );
	if ( ! isset( $wp_scripts->registered[ $loader_handle ] ) ) {
		return;
	}
	if ( ! wp_add_inline_script( $loader_handle, $inline, 'before' ) ) {
		return;
	}

	wp_enqueue_script( $loader_handle );
	if ( ! wp_script_is( $loader_handle, 'enqueued' ) ) {
		return;
	}

	wp_dequeue_script( $init_handle );
	wp_dequeue_script( $front_handle );
}

add_action( 'wp_enqueue_scripts', 'yukicat_slider_gate_maybe_enqueue', 9999 );
