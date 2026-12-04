<?php
/**
 * Plugin Name: Webmasters Podcast Migration
 * Description: Preserves the Webmasters back catalog's podcast identity and assets while Jetpack supplies the feed and player.
 * Version: 1.4.1
 * License: GPL-2.0-or-later
 */
namespace Webmasters\FeedCovers;

defined( 'ABSPATH' ) || exit;

const CATEGORY = 'episodes';
const ORIGINAL_FEED = 'feed/podcast/webmasters-fm';
const LEGACY_BLOCK = 'seriously-simple-podcasting/castos-html-player';
const NATIVE_BLOCK = 'jetpack/podcast-episode';

function legacy( $post ) {
	static $index;
	if ( null === $index ) {
		$index = json_decode( file_get_contents( __DIR__ . '/legacy-episodes.json' ), true ) ?: array();
	}
	$row = $post instanceof \WP_Post && 'post' === $post->post_type && isset( $index[ $post->ID ] ) ? $index[ $post->ID ] : array();
	return $row && $row['slug'] === $post->post_name ? $row : array();
}

function podcast_post( $post ) {
	return $post instanceof \WP_Post && 'post' === $post->post_type &&
		'publish' === $post->post_status && '' === $post->post_password &&
		has_category( CATEGORY, $post );
}

function chapters( $post ) {
	if ( ! podcast_post( $post ) || ! function_exists( '\WMFunctionality\PodcastChapters\parse_chapters' ) ) {
		return array();
	}
	return \WMFunctionality\PodcastChapters\parse_chapters( get_post_meta( $post->ID, 'wm_podcast_chapters', true ) ) ?: array();
}

function chapter_document() {
	if ( ! isset( $_GET['wm_podcast_chapters'] ) || ! is_string( $_GET['wm_podcast_chapters'] ) ) {
		return;
	}
	$raw = wp_unslash( $_GET['wm_podcast_chapters'] );
	if ( ! preg_match( '/^[1-9][0-9]*$/D', $raw ) ) {
		status_header( 404 );
		exit;
	}
	if ( '-1' === (string) get_option( 'blog_public' ) ) {
		nocache_headers();
		if ( ! is_user_logged_in() || ! current_user_can( 'read' ) ) {
			status_header( 404 );
			exit;
		}
	}
	$list = chapters( get_post( (int) $raw ) );
	if ( ! $list ) {
		status_header( 404 );
		exit;
	}
	status_header( 200 );
	header( 'Content-Type: application/json; charset=UTF-8' );
	header( 'X-Content-Type-Options: nosniff' );
	echo wp_json_encode( array( 'version' => '1.2.1', 'chapters' => $list ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
	exit;
}
add_action( 'template_redirect', __NAMESPACE__ . '\chapter_document', 0 );

function chapters_url( $post ) {
	return add_query_arg( 'wm_podcast_chapters', $post->ID, home_url( '/' ) );
}

function transcript_url( $row ) {
	$relative = $row['transcript'] ?? '';
	if ( ! preg_match( '~^[0-9]{4}/[0-9]{2}/[^/]+\.txt$~Di', $relative ) ) {
		return '';
	}
	// Generate from the current uploads base so the URL follows a domain move.
	return trailingslashit( wp_get_upload_dir()['baseurl'] ) . implode( '/', array_map( 'rawurlencode', explode( '/', $relative ) ) );
}

function restore_legacy_enclosure( $post ) {
	if ( ! podcast_post( $post ) || ! legacy( $post ) ||
		array_filter( get_post_meta( $post->ID, 'enclosure', false ) ) ) {
		return;
	}
	$url  = (string) get_post_meta( $post->ID, 'audio_file', true );
	if ( has_block( NATIVE_BLOCK, $post ) ) {
		$reader = array( \Automattic\Jetpack\Podcast\Feed\Episode_Block_Tags::class, 'get_block_attrs' );
		$attributes = is_callable( $reader ) ? call_user_func( $reader, $post ) : array();
		// Never replace new or attached audio with the old Cloudflare source.
		if ( ! empty( $attributes['mediaId'] ) || $url !== ( $attributes['mediaUrl'] ?? '' ) ) {
			return;
		}
	}
	$size = absint( get_post_meta( $post->ID, 'filesize_raw', true ) );
	$parsed = wp_parse_url( $url );
	if ( $size > 0 && is_array( $parsed ) && 'https' === ( $parsed['scheme'] ?? '' ) &&
		'media.webmasters.fm' === ( $parsed['host'] ?? '' ) && preg_match( '~^/[a-z0-9._-]+\.mp3$~Di', $parsed['path'] ?? '' ) ) {
		update_post_meta( $post->ID, 'enclosure', $url . "\n" . $size . "\naudio/mpeg\n" );
	}
}
add_action( 'wp_after_insert_post', static function ( $id, $post ) { restore_legacy_enclosure( $post ); }, 99, 2 );
// Core's enclosure ping can remove a URL not present in post_content. Legacy
// episodes store audio in post meta instead, so preserve their source on edits.
add_action( 'deleted_post_meta', static function ( $meta_ids, $post_id, $key ) {
	if ( 'enclosure' === $key ) {
		restore_legacy_enclosure( get_post( (int) $post_id ) );
	}
}, 99, 3 );
add_action(
	'admin_init',
	static function () {
		if ( ! current_user_can( 'manage_options' ) || get_option( 'wm_podcast_migration_enclosures_v2' ) ) {
			return;
		}
		// Only the rehearsal episode had its old enclosure removed by block editing.
		restore_legacy_enclosure( get_post( 15109 ) );
		update_option( 'wm_podcast_migration_enclosures_v2', 1, false );
	}
);


function allow_media_request() {
	return '-1' !== (string) get_option( 'blog_public' ) ||
		( is_user_logged_in() && current_user_can( 'read' ) );
}

// This is also the route used by older versions of the published RSS.
add_action(
	'rest_api_init',
	static function () {
		register_rest_route(
			'webmasters/v1',
			'/chapters/(?P<id>[1-9][0-9]*)',
			array(
				'methods' => \WP_REST_Server::READABLE,
				'permission_callback' => __NAMESPACE__ . '\allow_media_request',
				'callback' => static function ( $request ) {
					$list = chapters( get_post( (int) $request['id'] ) );
					if ( ! $list ) {
						return new \WP_Error( 'wm_chapters_not_found', 'Chapters not found.', array( 'status' => 404 ) );
					}
					return new \WP_REST_Response( array( 'version' => '1.2.1', 'chapters' => $list ) );
				},
			),
			true
		);
	},
	99
);

function is_original_feed_request() {
	global $wp;
	return isset( $wp->request ) && ORIGINAL_FEED === trim( $wp->request, '/' );
}

add_filter(
	'request',
	static function ( $vars ) {
		if ( is_original_feed_request() ) {
			return array( 'category_name' => CATEGORY, 'feed' => 'rss2' );
		}
		return $vars;
	},
	20
);
add_filter( 'redirect_canonical', static function ( $url ) { return is_original_feed_request() ? false : $url; } );

function cover_attachment_for_rss( $thumbnail_id, $post ) {
	if ( ! $post instanceof \WP_Post || 'post' !== $post->post_type ) {
		return $thumbnail_id;
	}
	$id = absint( get_post_meta( $post->ID, 'cover_image_id', true ) );
	return $id && wp_attachment_is_image( $id ) ? $id : $thumbnail_id;
}

function xml_text( $tag, $value ) {
	if ( '' !== (string) $value ) {
		echo '<' . $tag . '>' . esc_xml( (string) $value ) . '</' . $tag . ">\n";
	}
}


/**
 * RSS show notes are the copy above the More marker, or the text blocks
 * before the transcript on older posts. Never embed players or transcripts
 * in the item description, and leave the editor's excerpt unchanged.
 */
function collect_show_notes( $blocks, &$stop ) {
	$html = '';
	foreach ( $blocks as $block ) {
		$name = $block['blockName'] ?? '';
		if ( 'core/more' === $name ||
			( 'core/heading' === $name && preg_match( '/\btranscript\b/i', wp_strip_all_tags( $block['innerHTML'] ) ) ) ) {
			$stop = true;
			break;
		}
		if ( in_array( $name, array( 'core/group', 'core/columns', 'core/column' ), true ) ) {
			$html .= collect_show_notes( $block['innerBlocks'] ?? array(), $stop );
			if ( $stop ) {
				break;
			}
		} elseif ( in_array( $name, array( 'core/paragraph', 'core/heading', 'core/list', 'core/quote', 'core/pullquote', 'core/preformatted', 'core/code' ), true ) ) {
			$html .= render_block( $block ) . "\n";
		}
	}
	return $html;
}

function podcast_feed_description( $excerpt ) {
	$post = get_post();
	if ( ! is_feed( 'rss2' ) || ! is_category( CATEGORY ) || ! podcast_post( $post ) ) {
		return $excerpt;
	}
	$stop = false;
	$notes = trim( wp_kses_post( collect_show_notes( parse_blocks( $post->post_content ), $stop ) ) );
	// Core writes the description inside a CDATA section.
	return '' !== $notes ? str_replace( ']]>', ']]&gt;', $notes ) : $excerpt;
}
add_filter( 'the_excerpt_rss', __NAMESPACE__ . '\\podcast_feed_description', 1000 );

/** Some podcast apps prefer content:encoded over the item description. */
function podcast_feed_content( $content, $feed_type ) {
	if ( 'rss2' !== $feed_type || ! is_category( CATEGORY ) || ! podcast_post( get_post() ) ) {
		return $content;
	}

	// Pass the excerpt as the fallback, never the full website post.
	$excerpt = str_replace( ']]>', ']]&gt;', wp_kses_post( (string) get_the_excerpt() ) );
	return podcast_feed_description( $excerpt );
}
add_filter( 'the_content_feed', __NAMESPACE__ . '\\podcast_feed_content', PHP_INT_MAX, 2 );

/**
 * Use Media Library metadata, not the enclosure URL's HTTP response size.
 * Core may have recorded a privacy page's size when the episode was saved.
 */
function hosted_enclosure_size( $tag ) {
	if ( ! is_feed( 'rss2' ) || ! is_category( CATEGORY ) || ! podcast_post( get_post() ) ||
		! preg_match( '~^<enclosure\s+url="([^"]+)"[^>]*>~', $tag, $match ) ) {
		return $tag;
	}
	$post = get_post();
	$reader = array( \Automattic\Jetpack\Podcast\Feed\Episode_Block_Tags::class, 'get_block_attrs' );
	$attrs = is_callable( $reader ) ? call_user_func( $reader, $post ) : array();
	$media_id = absint( $attrs['mediaId'] ?? 0 );
	if ( ! $media_id || 0 !== strpos( (string) get_post_mime_type( $media_id ), 'audio/' ) ) {
		return $tag;
	}
	$url = html_entity_decode( $match[1], ENT_QUOTES, 'UTF-8' );
	$tracking_path = sprintf( '~^/wpcom/v2/sites/[0-9]+/podcast-play/%d\.[a-z0-9]+$~i', $post->ID );
	$is_tracking_url = 'public-api.wordpress.com' === wp_parse_url( $url, PHP_URL_HOST ) &&
		preg_match( $tracking_path, wp_parse_url( $url, PHP_URL_PATH ) ?: '' );
	if ( ! $is_tracking_url && wp_get_attachment_url( $media_id ) !== $url ) {
		return $tag;
	}
	$metadata = wp_get_attachment_metadata( $media_id );
	$bytes = is_array( $metadata ) ? absint( $metadata['filesize'] ?? 0 ) : 0;
	return $bytes > 0 ? preg_replace( '/\blength="[0-9]+"/', 'length="' . $bytes . '"', $tag, 1 ) : $tag;
}
add_filter( 'rss_enclosure', __NAMESPACE__ . '\\hosted_enclosure_size', 99 );

function wrap_jetpack_items() {
	if ( ! is_feed( 'rss2' ) || ! is_category( CATEGORY ) ) {
		return;
	}

	$jetpack_callback = array( \Automattic\Jetpack\Podcast\Feed\Customize_Feed::class, 'output_item_tags' );
	$priority = has_action( 'rss2_item', $jetpack_callback );
	if ( false === $priority || ! is_callable( $jetpack_callback ) ) {
		return;
	}

	add_filter(
		'the_guid',
		static function ( $guid, $post_id ) {
			$row = legacy( get_post( (int) $post_id ) );
			return isset( $row['guid'] ) ? esc_xml( $row['guid'] ) : $guid;
		},
		99,
		2
	);


	remove_action( 'rss2_item', $jetpack_callback, $priority );
	add_action(
		'rss2_item',
		static function () use ( $jetpack_callback ) {
			$post = get_post();
			$row = legacy( $post );
			$cover_filter = __NAMESPACE__ . '\cover_attachment_for_rss';
			$author_filter = static function ( $name ) use ( $row ) { return $row['author'] ?? $name; };
			add_filter( 'post_thumbnail_id', $cover_filter, 99, 2 );
			if ( $row ) {
				add_filter( 'the_author', $author_filter, 99 );
			}
			try {
				call_user_func( $jetpack_callback );
			} finally {
				remove_filter( 'post_thumbnail_id', $cover_filter, 99 );
				remove_filter( 'the_author', $author_filter, 99 );
			}
			if ( ! podcast_post( $post ) ) {
				return;
			}
			$attrs = \Automattic\Jetpack\Podcast\Feed\Episode_Block_Tags::get_block_attrs( $post );
			$duration = get_post_meta( $post->ID, 'duration', true );
			$external_archive_audio = empty( $attrs['mediaId'] ) &&
				'media.webmasters.fm' === wp_parse_url( $attrs['mediaUrl'] ?? '', PHP_URL_HOST );
			if ( $row && ( ! $attrs || $external_archive_audio ) ) {
				// Jetpack emits a duration from attachment metadata only.
				xml_text( 'itunes:duration', ( $attrs['duration'] ?? '' ) ?: ( $duration ?: $row['duration'] ) );
			}
			if ( $row && ! array_key_exists( 'explicit', $attrs ) ) {
				xml_text( 'itunes:explicit', $row['explicit'] );
			}
			if ( $row ) {
				xml_text( 'itunes:block', $row['blocked'] );
			}
			if ( empty( $attrs['chaptersUrl'] ) && chapters( $post ) ) {
				echo '<podcast:chapters url="' . esc_url( chapters_url( $post ) ) . '" type="application/json+chapters" />' . "\n";
			}
			$transcript = transcript_url( $row );
			if ( $transcript && empty( $attrs['transcriptUrl'] ) ) {
				echo '<podcast:transcript url="' . esc_url( $transcript ) . '" type="text/plain" />' . "\n";
			}
		},
		$priority
	);
}
add_action( 'rss2_head', __NAMESPACE__ . '\wrap_jetpack_items', 99 );

function is_player_group( $block ) {
	if ( 'core/group' !== ( $block['blockName'] ?? '' ) ) {
		return false;
	}
	foreach ( $block['innerBlocks'] ?? array() as $child ) {
		if ( 'core/group' !== ( $child['blockName'] ?? '' ) ) {
			continue;
		}
		foreach ( $child['innerBlocks'] ?? array() as $grandchild ) {
			if ( LEGACY_BLOCK === ( $grandchild['blockName'] ?? '' ) ) {
				return true;
			}
		}
	}
	return false;
}

function render_in_template_slot( $before, $block ) {
	if ( null !== $before || ! is_singular( 'post' ) || is_feed() ) {
		return $before;
	}
	if ( 'core/audio' === ( $block['blockName'] ?? '' ) && 'wm-feed-source' === ( $block['attrs']['className'] ?? '' ) ) {
		return '';
	}
	if ( ! is_player_group( $block ) ) {
		return $before;
	}
	$post = get_queried_object();
	if ( ! podcast_post( $post ) || has_block( NATIVE_BLOCK, $post ) ) {
		// A new post with its own Episode block renders that block in content.
		return '';
	}
	$url = (string) get_post_meta( $post->ID, 'audio_file', true );
	if ( ! wp_http_validate_url( $url ) ) {
		return '';
	}

	$attrs = array(
		'mediaUrl'      => $url,
		'mediaType'     => 'audio',
		'mediaMimeType' => 'audio/mpeg',
		'duration'      => (string) get_post_meta( $post->ID, 'duration', true ),
		'showAuthor'    => false,
		'transcriptUrl' => transcript_url( legacy( $post ) ),
	);
	$cover_id = absint( get_post_meta( $post->ID, 'cover_image_id', true ) );
	$cover_url = $cover_id ? wp_get_attachment_image_url( $cover_id, 'full' ) : '';
	if ( $cover_url ) {
		$attrs['coverArt'] = array( 'id' => $cover_id, 'url' => $cover_url );
	}
	$player = render_block(
		array(
			'blockName' => NATIVE_BLOCK,
			'attrs' => $attrs,
			'innerBlocks' => array(),
			'innerHTML' => '',
			'innerContent' => array(),
		)
	);
	if ( '' === trim( $player ) ) {
		// Also works in Studio when the managed Jetpack block is unavailable.
		$player = '<audio controls preload="metadata" aria-label="Podcast episode" src="' . esc_url( $url ) . '"></audio>';
	}
	return '<section class="wm-podcast-template-player alignwide" aria-label="Now playing">' . $player . '</section>';
}
add_filter( 'pre_render_block', __NAMESPACE__ . '\render_in_template_slot', 20, 2 );

add_action(
	'wp_enqueue_scripts',
	static function () {
		if ( is_singular( 'post' ) ) {
			wp_enqueue_style( 'webmasters-dark-podcast-player', plugins_url( 'player.css', __FILE__ ), array(), '1.3.1' );
		}
	}
);
