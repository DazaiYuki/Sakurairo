<?php
/**
 * Strip lossless WebP suffix on eligible YukiCat article JPEG images.
 *
 * Site-specific optimization for https://www.yukicat.net and https://yukicat.net
 * only. Tested pairs showed !/format/webp/lossless/true yields identical
 * 1920x1080 RGB pixels with larger payloads (4.12 MB original vs 8.33 MB).
 *
 * Note: Later output-buffer CDN transforms may still alter public DOM HTML
 * after the_content; staging validation is required. Not deployed.
 *
 * @package Sakurairo
 */

defined( 'ABSPATH' ) || exit;

/**
 * Guard: run only when home_url() is https://www.yukicat.net or https://yukicat.net.
 */
function yukicat_is_target_site(): bool {
	$home = wp_parse_url( home_url() );
	if ( ! is_array( $home ) ) {
		return false;
	}

	$scheme = isset( $home['scheme'] ) ? strtolower( $home['scheme'] ) : '';
	$host   = isset( $home['host'] ) ? strtolower( $home['host'] ) : '';

	if ( 'https' !== $scheme || ! in_array( $host, array( 'www.yukicat.net', 'yukicat.net' ), true ) ) {
		return false;
	}

	if ( isset( $home['port'] ) || isset( $home['user'] ) || isset( $home['pass'] ) ||
			isset( $home['query'] ) || isset( $home['fragment'] ) ||
			! in_array( $home['path'] ?? '', array( '', '/' ), true ) ) {
		return false;
	}

	return true;
}

/**
 * Remove the exact suffix from an eligible image.yukicat.net JPEG URL.
 *
 * @param string $url Attribute value decoded by WP_HTML_Tag_Processor.
 * @return string Clean original URL, or unchanged input if ineligible.
 */
function yukicat_strip_lossless_webp_suffix( string $url ): string {
	$suffix = '!/format/webp/lossless/true';
	if ( '' === $url || false === strpos( $url, $suffix ) ) {
		return $url;
	}

	// Strictly match ordinary YYYY/MM WP media JPEG filenames (optional wp-content/uploads/)
	// on https://image.yukicat.net/ followed by the exact suffix. Rejects traversal,
	// percent-encoding, query strings, fragments, auth, ports, and non-JPEG extensions.
	$pattern = '#^https://image\.yukicat\.net/((?:wp-content/uploads/)?[0-9]{4}/(?:0[1-9]|1[0-2])/(?!.*\.\.)[A-Za-z0-9_-][A-Za-z0-9._-]*\.(?i:jpe?g))!/format/webp/lossless/true$#D';

	if ( 1 !== preg_match( $pattern, $url, $matches ) ) {
		return $url;
	}

	return 'https://image.yukicat.net/' . $matches[1];
}

/**
 * Filter the_content to strip the suffix from img src and img data-src only.
 *
 * @param mixed $content Post content HTML.
 * @return mixed Filtered HTML or untouched input.
 */
function yukicat_filter_content_image_suffix( $content ) {
	if ( ! is_string( $content ) || '' === $content ) {
		return $content;
	}

	if ( ! yukicat_is_target_site() ) {
		return $content;
	}

	if ( is_admin() || is_feed() || ! is_singular( 'post' ) || ! is_main_query() || ! in_the_loop() ) {
		return $content;
	}

	$post_id = (int) get_the_ID();
	if ( $post_id < 1 || $post_id !== (int) get_queried_object_id() ) {
		return $content;
	}

	if ( false === strpos( $content, '!/format/webp/lossless/true' ) ) {
		return $content;
	}

	if ( ! class_exists( 'WP_HTML_Tag_Processor' ) ) {
		return $content;
	}

	$processor = new WP_HTML_Tag_Processor( $content );
	$updated   = false;

	while ( $processor->next_tag( 'IMG' ) ) {
		foreach ( array( 'src', 'data-src' ) as $attr ) {
			$value = $processor->get_attribute( $attr );
			if ( ! is_string( $value ) ) {
				continue;
			}

			$clean = yukicat_strip_lossless_webp_suffix( $value );
			if ( $clean !== $value ) {
				$processor->set_attribute( $attr, $clean );
				$updated = true;
			}
		}
	}

	return $updated ? $processor->get_updated_html() : $content;
}

add_filter( 'the_content', 'yukicat_filter_content_image_suffix', 20 );
