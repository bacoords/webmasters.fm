<?php
/**
 * Author and publish Webmasters.fm podcast chapters.
 *
 * @package WM_Functionality
 */

namespace WMFunctionality\PodcastChapters;

const META_KEY = 'wm_podcast_chapters';
const SERIES = 'webmasters-fm';
const REST_NAMESPACE = 'webmasters/v1';
const MIME_TYPE = 'application/json+chapters';
const XML_NAMESPACE = 'https://podcastindex.org/namespace/1.0';

/**
 * Convert an editor/REST value into chapters. Null means invalid; [] clears it.
 */
function parse_chapters( $value ) {
	if ( ! is_string( $value ) || strlen( $value ) > 64000 ) {
		return null;
	}

	$chapters = array();
	$previous = -1;

	foreach ( preg_split( '/\r\n|\r|\n/', $value ) as $line ) {
		$line = trim( $line );
		if ( '' === $line ) {
			continue;
		}

		if ( ! preg_match( '/^(?:(\d{1,3}):)?(\d{1,2}):([0-5]\d)[ \t]+(.+)$/u', $line, $parts ) ) {
			return null;
		}

		$hours   = (int) $parts[1];
		$minutes = (int) $parts[2];
		$start   = $hours * HOUR_IN_SECONDS + $minutes * MINUTE_IN_SECONDS + (int) $parts[3];
		$title   = trim( wp_strip_all_tags( $parts[4], true ) );

		if ( ( '' !== $parts[1] && $minutes > 59 ) || '' === $title || $start <= $previous || ( $previous < 0 && 0 !== $start ) ) {
			return null;
		}

		$chapters[] = array(
			'startTime' => $start,
			'title'     => $title,
		);
		$previous = $start;
	}

	return $chapters;
}

function register_meta() {
	register_post_meta(
		'post',
		META_KEY,
		array(
			'type'         => 'string',
			'single'       => true,
			'default'      => '',
			'description'  => 'Podcast chapters, one MM:SS Title or H:MM:SS Title per line.',
			'show_in_rest' => array(
				'schema' => array(
					'context'   => array( 'edit' ),
					'maxLength' => 64000,
				),
			),
			'auth_callback' => static function ( $allowed, $key, $id, $user_id ) {
				return user_can( $user_id, 'edit_post', $id );
			},
		)
	);
}
add_action( 'init', __NAMESPACE__ . '\register_meta' );

function validate_rest_meta( $prepared_post, $request ) {
	$meta = $request['meta'];
	if ( is_array( $meta ) && isset( $meta[ META_KEY ] ) && null === parse_chapters( $meta[ META_KEY ] ) ) {
		return new \WP_Error(
			'wm_invalid_podcast_chapters',
			__( 'Start chapters at 00:00 and enter one timestamp and title per line in strictly increasing order.', 'wm-functionality' ),
			array( 'status' => 400 )
		);
	}

	return $prepared_post;
}
add_filter( 'rest_pre_insert_post', __NAMESPACE__ . '\validate_rest_meta', 10, 2 );

function enqueue_editor() {
	$screen = get_current_screen();
	$asset_file = WM_FUNCTIONALITY_PATH . 'build/podcast-chapters/index.asset.php';
	if ( ! $screen || 'post' !== $screen->post_type || ! is_readable( $asset_file ) ) {
		return;
	}

	$asset = require $asset_file;
	wp_enqueue_script(
		'wm-podcast-chapters',
		WM_FUNCTIONALITY_URL . 'build/podcast-chapters/index.js',
		$asset['dependencies'],
		$asset['version'],
		true
	);
}
add_action( 'enqueue_block_editor_assets', __NAMESPACE__ . '\enqueue_editor' );

/**
 * Chapters are anonymously readable only if Castos serves the series publicly.
 */
function is_public_series() {
	$term = get_term_by( 'slug', SERIES, 'series' );

	return $term && function_exists( 'ssp_get_option' ) &&
		'on' !== get_option( 'ss_podcasting_protect', '' ) &&
		'yes' !== ssp_get_option( 'is_podcast_private', '', $term->term_id ) &&
		apply_filters( 'ssp_feed_access', true, $term->term_id );
}

function public_chapters( $post ) {
	if ( ! $post instanceof \WP_Post || 'post' !== $post->post_type ||
		'publish' !== $post->post_status || '' !== $post->post_password ||
		! has_term( SERIES, 'series', $post ) ) {
		return array();
	}

	return parse_chapters( get_post_meta( $post->ID, META_KEY, true ) ) ?? array();
}

function register_route() {
	register_rest_route(
		REST_NAMESPACE,
		'/chapters/(?P<id>[1-9][0-9]*)',
		array(
			'methods'             => \WP_REST_Server::READABLE,
			'permission_callback' => '__return_true',
			'callback'            => static function ( $request ) {
				$chapters = is_public_series() ? public_chapters( get_post( (int) $request['id'] ) ) : array();
				if ( ! $chapters ) {
					return new \WP_Error( 'wm_chapters_not_found', __( 'Chapters not found.', 'wm-functionality' ), array( 'status' => 404 ) );
				}

				return new \WP_REST_Response(
					array(
						'version'  => '1.2.0',
						'chapters' => $chapters,
					),
					200,
					array( 'Content-Type' => MIME_TYPE . '; charset=UTF-8' )
				);
			},
		)
	);
}
add_action( 'rest_api_init', __NAMESPACE__ . '\register_route' );

/**
 * Add chapters without replacing Castos's feed template.
 */
function add_feed_chapters( $feed, $data ) {
	$query = $data['qry'] ?? null;
	if ( SERIES !== ( $data['series_slug'] ?? '' ) || ! $query instanceof \WP_Query ||
		! function_exists( 'ssp_episode_guid' ) || ! class_exists( '\DOMDocument' ) || ! is_public_series() ) {
		return $feed;
	}

	$links = array();
	foreach ( $query->posts as $post ) {
		if ( public_chapters( $post ) ) {
			$links[ ssp_episode_guid( $post->ID ) ] = rest_url( REST_NAMESPACE . '/chapters/' . $post->ID );
		}
	}

	if ( ! $links || '' === trim( $feed ) || false !== stripos( $feed, '<!DOCTYPE' ) ) {
		return $feed;
	}

	$document = new \DOMDocument();
	// Fail open on malformed XML; never expand entities or load external resources.
	if ( ! $document->loadXML( $feed, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING ) ) {
		return $feed;
	}

	$changed = false;
	$xpath = new \DOMXPath( $document );
	$xpath->registerNamespace( 'podcast', XML_NAMESPACE );
	foreach ( $xpath->query( '/rss/channel/item' ) as $item ) {
		$guid = $xpath->evaluate( 'string(guid)', $item );
		if ( ! isset( $links[ $guid ] ) || $xpath->query( './podcast:chapters', $item )->length ) {
			continue;
		}

		$tag = $document->createElementNS( XML_NAMESPACE, 'podcast:chapters' );
		$tag->setAttribute( 'url', $links[ $guid ] );
		$tag->setAttribute( 'type', MIME_TYPE );
		$item->appendChild( $tag );
		$changed = true;
	}

	return $changed ? ( $document->saveXML() ?: $feed ) : $feed;
}
add_filter( 'ssp_podcast_feed', __NAMESPACE__ . '\add_feed_chapters', 10, 2 );
