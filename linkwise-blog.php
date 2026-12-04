<?php
/**
 * Plugin Name:       Linkwise Bookmarks
 * Plugin URI:        https://github.com/torresburriel-estudio/linkwise-bookmarks
 * Description:       Show your public Linkwise bookmarks on your WordPress site: a full list with the [linkwise] shortcode and a widget with the latest ones. Reads your Linkwise RSS feed or receives updates pushed from Linkwise.
 * Version:           2.2.0
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Author:            Daniel Torres Burriel
 * Author URI:        https://dani.torresburriel.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       linkwise-blog
 * Domain Path:       /languages
 *
 * @package Linkwise_Bookmarks
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'LINKWISE_VERSION', '2.2.0' );
define( 'LINKWISE_FILE', __FILE__ );
define( 'LINKWISE_OPT_SETTINGS', 'linkwise_settings' );
define( 'LINKWISE_OPT_DATA', 'linkwise_blog_copia' );   // Kept from 1.x so existing data survives the update.
define( 'LINKWISE_OPT_KEY', 'linkwise_blog_clave' );    // Kept from 1.x so existing push connections keep working.
define( 'LINKWISE_CRON', 'linkwise_blog_actualizar' );
define( 'LINKWISE_DEFAULT_INSTANCE', 'https://linkwise.torresburriel.com' );

/* =========================================================================
 * Settings
 * ====================================================================== */

/**
 * Settings with defaults.
 *
 * @return array{instance:string,username:string,mode:string}
 */
function linkwise_settings() {
	$s = get_option( LINKWISE_OPT_SETTINGS, null );

	// Migration from 1.x: the profile URL held instance and username.
	if ( null === $s ) {
		$old = get_option( 'linkwise_blog', array() );
		$s   = array();
		if ( ! empty( $old['perfil'] ) && preg_match( '~^(https?://[^/]+)/u/([^/?#]+)~', $old['perfil'], $m ) ) {
			$s = array(
				'instance' => $m[1],
				'username' => $m[2],
			);
		}
		$s['mode'] = 'rss';
		update_option( LINKWISE_OPT_SETTINGS, $s, false );
		delete_option( 'linkwise_blog' );
	}

	return wp_parse_args(
		(array) $s,
		array(
			'instance' => LINKWISE_DEFAULT_INSTANCE,
			'username' => '',
			'mode'     => 'rss', // rss | push.
		)
	);
}

/**
 * Public profile URL.
 *
 * @return string
 */
function linkwise_profile_url() {
	$s = linkwise_settings();
	return $s['username'] ? untrailingslashit( $s['instance'] ) . '/u/' . rawurlencode( $s['username'] ) : '';
}

/**
 * RSS URL.
 *
 * @return string
 */
function linkwise_feed_url() {
	$p = linkwise_profile_url();
	return $p ? $p . '/rss' : '';
}

/**
 * Secret key Linkwise uses to push bookmarks to this site.
 *
 * @param bool $regenerate Create a new one.
 * @return string
 */
function linkwise_key( $regenerate = false ) {
	$k = get_option( LINKWISE_OPT_KEY );
	if ( ! $k || $regenerate ) {
		$k = wp_generate_password( 40, false, false );
		update_option( LINKWISE_OPT_KEY, $k, false );
	}
	return $k;
}

/* =========================================================================
 * Data
 * ====================================================================== */

/**
 * Stored bookmarks, newest first. Never calls Linkwise.
 *
 * @param int    $limit 0 = all.
 * @param string $tag   Only this tag.
 * @return array<int,array{url:string,titulo:string,descripcion:string,fecha:int,etiquetas:array}>
 */
function linkwise_get_bookmarks( $limit = 0, $tag = '' ) {
	$d     = get_option( LINKWISE_OPT_DATA, array() );
	$items = isset( $d['enlaces'] ) && is_array( $d['enlaces'] ) ? $d['enlaces'] : array();
	if ( '' !== $tag ) {
		$items = array_values(
			array_filter(
				$items,
				function ( $b ) use ( $tag ) {
					return in_array( $tag, $b['etiquetas'], true );
				}
			)
		);
	}
	return $limit > 0 ? array_slice( $items, 0, $limit ) : $items;
}

/**
 * Backwards-compatible alias used by themes built for 1.x.
 *
 * @param int $limit 0 = all.
 * @return array
 */
function linkwise_enlaces( $limit = 0 ) {
	return linkwise_get_bookmarks( $limit );
}

/**
 * Readable domain of a URL.
 *
 * @param string $url URL.
 * @return string
 */
function linkwise_dominio( $url ) {
	$h = wp_parse_url( $url, PHP_URL_HOST );
	return $h ? preg_replace( '/^www\./', '', $h ) : '';
}

/**
 * Cleans, sorts and stores a full list of bookmarks.
 *
 * @param array  $raw    Items with url, title, description, created_at, tags.
 * @param string $source rss | push.
 * @return int Number stored.
 */
function linkwise_store( array $raw, $source ) {
	$clean = array();
	$seen  = array();
	foreach ( $raw as $b ) {
		if ( ! is_array( $b ) || empty( $b['url'] ) || ! wp_http_validate_url( $b['url'] ) ) {
			continue;
		}
		$url = esc_url_raw( $b['url'] );
		if ( isset( $seen[ $url ] ) ) {
			continue;
		}
		$seen[ $url ] = true;
		$tags         = isset( $b['tags'] ) && is_array( $b['tags'] ) ? $b['tags'] : array();
		$clean[]      = array(
			'url'         => $url,
			'titulo'      => wp_strip_all_tags( isset( $b['title'] ) && '' !== $b['title'] ? (string) $b['title'] : $url ),
			'descripcion' => wp_strip_all_tags( isset( $b['description'] ) ? (string) $b['description'] : '' ),
			'fecha'       => ( isset( $b['created_at'] ) && strtotime( (string) $b['created_at'] ) ) ? strtotime( (string) $b['created_at'] ) : time(),
			'etiquetas'   => array_values( array_filter( array_map( 'sanitize_text_field', $tags ) ) ),
		);
	}
	usort(
		$clean,
		function ( $x, $y ) {
			return $y['fecha'] <=> $x['fecha'];
		}
	);

	$before = get_option( LINKWISE_OPT_DATA, array() );
	update_option(
		LINKWISE_OPT_DATA,
		array(
			'enlaces'     => $clean,
			'actualizado' => time(),
			'via'         => $source,
			'error'       => '',
		),
		false
	);
	if ( empty( $before['enlaces'] ) || wp_json_encode( $before['enlaces'] ) !== wp_json_encode( $clean ) ) {
		/**
		 * Fires when the stored bookmarks change. Use it to purge page caches.
		 */
		do_action( 'linkwise_bookmarks_changed' );
		do_action( 'linkwise_blog_cambio' ); // 1.x name.
	}
	return count( $clean );
}

/**
 * Records an error without losing the last good copy.
 *
 * @param string $message Message.
 */
function linkwise_record_error( $message ) {
	$d          = get_option( LINKWISE_OPT_DATA, array() );
	$d['error'] = $message;
	$d['fallo'] = time();
	update_option( LINKWISE_OPT_DATA, $d, false );
}

/* =========================================================================
 * Source 1: RSS (pull)
 * ====================================================================== */

/**
 * Reads the user's Linkwise RSS feed and stores it.
 *
 * @return int|WP_Error Number of bookmarks.
 */
function linkwise_fetch_feed() {
	$url = linkwise_feed_url();
	if ( ! $url ) {
		return new WP_Error( 'linkwise_no_user', __( 'Set your Linkwise username first.', 'linkwise-blog' ) );
	}
	include_once ABSPATH . WPINC . '/feed.php';
	$short = function () {
		return 10 * MINUTE_IN_SECONDS;
	};
	add_filter( 'wp_feed_cache_transient_lifetime', $short );
	$feed = fetch_feed( $url );
	remove_filter( 'wp_feed_cache_transient_lifetime', $short );

	if ( is_wp_error( $feed ) ) {
		linkwise_record_error( $feed->get_error_message() );
		return $feed;
	}
	$raw = array();
	foreach ( $feed->get_items( 0, 1000 ) as $item ) {
		$tags = array();
		foreach ( (array) $item->get_categories() as $cat ) {
			$tags[] = $cat->get_label();
		}
		$raw[] = array(
			'url'         => $item->get_permalink(),
			'title'       => html_entity_decode( (string) $item->get_title(), ENT_QUOTES, 'UTF-8' ),
			'description' => html_entity_decode( wp_strip_all_tags( (string) $item->get_description() ), ENT_QUOTES, 'UTF-8' ),
			'created_at'  => $item->get_date( 'c' ),
			'tags'        => $tags,
		);
	}
	return linkwise_store( $raw, 'rss' );
}

/**
 * Scheduled update. Skips the feed while pushes keep arriving.
 *
 * @param bool $force Read the feed anyway.
 * @return int|WP_Error|true
 */
function linkwise_update( $force = false ) {
	$s = linkwise_settings();
	$d = get_option( LINKWISE_OPT_DATA, array() );
	if ( ! $force && 'push' === $s['mode'] && ! empty( $d['actualizado'] ) && time() - (int) $d['actualizado'] < DAY_IN_SECONDS ) {
		return true;
	}
	return linkwise_fetch_feed();
}
add_action( LINKWISE_CRON, 'linkwise_update' );

/* =========================================================================
 * Source 2: push from Linkwise
 *   POST /wp-json/linkwise/v1/bookmarks  {"test":true} → connection test (stores nothing)
 *   GET  /wp-json/linkwise/v1/ping       → connection test (some firewalls block this path)
 *   POST /wp-json/linkwise/v1/bookmarks  → {"bookmarks":[...]} full list
 *   Header: Authorization: Bearer <key>  (or X-Linkwise-Key)
 * ====================================================================== */

/**
 * Checks the key sent by Linkwise.
 *
 * @param WP_REST_Request $req Request.
 * @return bool
 */
function linkwise_check_key( WP_REST_Request $req ) {
	$given = preg_replace( '/^Bearer\s+/i', '', (string) $req->get_header( 'authorization' ) );
	if ( '' === $given ) {
		$given = (string) $req->get_header( 'x_linkwise_key' );
	}
	return '' !== $given && hash_equals( linkwise_key(), $given );
}

/**
 * Connection status for Linkwise.
 *
 * @return array
 */
function linkwise_status() {
	return array(
		'ok'     => true,
		'site'   => get_bloginfo( 'name' ),
		'plugin' => LINKWISE_VERSION,
		'stored' => count( linkwise_get_bookmarks() ),
	);
}

/**
 * Receives the full list.
 *
 * @param WP_REST_Request $req Request.
 * @return array|WP_Error
 */
function linkwise_receive( WP_REST_Request $req ) {
	$data = $req->get_json_params();
	// Connection test through the same address as the deliveries: {"test":true}. Stores nothing.
	if ( ! empty( $data['test'] ) ) {
		return linkwise_status();
	}
	$list = isset( $data['bookmarks'] ) && is_array( $data['bookmarks'] ) ? $data['bookmarks'] : null;
	if ( null === $list || count( $list ) > 5000 ) {
		return new WP_Error( 'linkwise_bad_body', 'Missing "bookmarks" list.', array( 'status' => 400 ) );
	}
	$s = linkwise_settings();
	if ( 'push' !== $s['mode'] ) {
		$s['mode'] = 'push';
		update_option( LINKWISE_OPT_SETTINGS, $s, false );
	}
	return array(
		'ok'        => true,
		'bookmarks' => linkwise_store( $list, 'push' ),
	);
}

add_action(
	'rest_api_init',
	function () {
		$args = array(
			'methods'             => 'POST',
			'permission_callback' => 'linkwise_check_key',
			'callback'            => 'linkwise_receive',
		);
		register_rest_route( 'linkwise/v1', '/bookmarks', $args );
		register_rest_route( 'linkwise/v1', '/enlaces', $args ); // 1.x path.
		register_rest_route(
			'linkwise/v1',
			'/ping',
			array(
				'methods'             => array( 'GET', 'POST' ), // POST too: some hosting firewalls reject server-to-server GET requests.
				'permission_callback' => 'linkwise_check_key',
				'callback'            => 'linkwise_status',
			)
		);
	}
);

/* =========================================================================
 * Output: shortcode and widget
 * ====================================================================== */

/**
 * Current filters from the URL: lw_mes=YYYY-MM, lw_tag=tag, lw_pag=N.
 *
 * @return array{mes:string,tag:string,pag:int}
 */
function linkwise_request() {
	// phpcs:disable WordPress.Security.NonceVerification.Recommended
	$mes = isset( $_GET['lw_mes'] ) ? sanitize_text_field( wp_unslash( $_GET['lw_mes'] ) ) : '';
	$tag = isset( $_GET['lw_tag'] ) ? sanitize_text_field( wp_unslash( $_GET['lw_tag'] ) ) : '';
	$pag = isset( $_GET['lw_pag'] ) ? max( 1, (int) $_GET['lw_pag'] ) : 1;
	// phpcs:enable
	return array(
		'mes' => preg_match( '/^\d{4}-\d{2}$/', $mes ) ? $mes : '',
		'tag' => $tag,
		'pag' => $pag,
	);
}

/**
 * URL of the current page with other filters.
 *
 * @param array $args lw_mes, lw_tag, lw_pag (null removes).
 * @return string
 */
function linkwise_url( array $args ) {
	$base = remove_query_arg( array( 'lw_mes', 'lw_tag', 'lw_pag' ) );
	$args = array_filter(
		$args,
		function ( $v ) {
			return null !== $v && '' !== $v && 1 !== $v;
		}
	);
	return esc_url( add_query_arg( array_map( 'rawurlencode', $args ), $base ) . '#linkwise' );
}

/**
 * Filtered and paged pages are not indexed: they repeat the main list.
 */
add_filter(
	'wp_robots',
	function ( $robots ) {
		$r = linkwise_request();
		if ( $r['mes'] || $r['tag'] || $r['pag'] > 1 ) {
			$robots['noindex'] = true;
			$robots['follow']  = true;
		}
		return $robots;
	}
);

/**
 * [linkwise] Full list grouped by month, paged, with a month archive and tag filters.
 *
 * Attributes:
 *   per_page="30"  bookmarks per page.
 *   archive="1"    show the month archive (0 to hide).
 *   limit="0"      show only the latest N, without archive or pages.
 *   tag=""         fixed tag filter.
 *
 * @param array $atts Attributes.
 * @return string
 */
function linkwise_shortcode( $atts ) {
	$atts = shortcode_atts(
		array(
			'limit'    => 0,
			'numero'   => 0, // 1.x name.
			'tag'      => '',
			'per_page' => 30,
			'archive'  => 1,
		),
		$atts,
		'linkwise'
	);
	linkwise_maybe_enqueue_style();

	$limit    = (int) ( $atts['limit'] ? $atts['limit'] : $atts['numero'] );
	if ( ! $limit ) {
		wp_enqueue_script( 'linkwise', plugins_url( 'assets/linkwise.js', __FILE__ ), array(), LINKWISE_VERSION, array( 'in_footer' => true, 'strategy' => 'defer' ) );
	}
	$fixedtag = sanitize_text_field( $atts['tag'] );
	$req      = $limit ? array( 'mes' => '', 'tag' => '', 'pag' => 1 ) : linkwise_request();
	$tag      = $fixedtag ? $fixedtag : $req['tag'];
	$all      = linkwise_get_bookmarks( 0, $tag );

	if ( $limit ) {
		return linkwise_render_list( array_slice( $all, 0, $limit ), false );
	}

	// Month archive, from the whole list (or the tag).
	$months = array();
	foreach ( $all as $b ) {
		$key            = wp_date( 'Y-m', $b['fecha'] );
		$months[ $key ] = isset( $months[ $key ] ) ? $months[ $key ] + 1 : 1;
	}

	$items = $all;
	if ( $req['mes'] ) {
		$items = array_values(
			array_filter(
				$items,
				function ( $b ) use ( $req ) {
					return wp_date( 'Y-m', $b['fecha'] ) === $req['mes'];
				}
			)
		);
	}

	$per   = max( 5, min( 200, (int) $atts['per_page'] ) );
	$total = count( $items );
	$pages = max( 1, (int) ceil( $total / $per ) );
	$page  = min( $req['pag'], $pages );
	$shown = array_slice( $items, ( $page - 1 ) * $per, $per );

	$out = '<div class="linkwise" id="linkwise">';

	// Archive.
	if ( (int) $atts['archive'] && count( $months ) > 1 ) {
		$out  .= '<nav class="linkwise-archivo" aria-label="' . esc_attr__( 'Bookmarks archive', 'linkwise-blog' ) . '">';
		$out  .= '<p class="linkwise-archivo__titulo">' . esc_html__( 'Archive', 'linkwise-blog' ) . '</p>';
		$years = array();
		foreach ( $months as $ym => $n ) {
			$years[ substr( $ym, 0, 4 ) ][ $ym ] = $n;
		}
		foreach ( $years as $y => $list ) {
			$out .= '<div class="linkwise-archivo__ano"><span class="linkwise-archivo__y">' . esc_html( $y ) . '</span><ul>';
			foreach ( $list as $ym => $n ) {
				$ts      = strtotime( $ym . '-15 12:00:00' );
				$current = $ym === $req['mes'];
				/* translators: month name for the archive, see https://www.php.net/date */
				$label = wp_date( __( 'F', 'linkwise-blog' ), $ts );
				$out  .= '<li><a href="' . linkwise_url( array( 'lw_mes' => $current ? null : $ym, 'lw_tag' => $fixedtag ? null : $req['tag'] ) ) . '"' . ( $current ? ' aria-current="page"' : '' ) . '>' . esc_html( $label ) . ' <span class="linkwise-archivo__n">' . (int) $n . '</span></a></li>';
			}
			$out .= '</ul></div>';
		}
		$out .= '</nav>';
	}

	// Active filters.
	if ( $req['mes'] || ( $req['tag'] && ! $fixedtag ) ) {
		$parts = array();
		if ( $req['mes'] ) {
			/* translators: date format for the month headings, see https://www.php.net/date */
			$parts[] = wp_date( __( 'F Y', 'linkwise-blog' ), strtotime( $req['mes'] . '-15 12:00:00' ) );
		}
		if ( $req['tag'] && ! $fixedtag ) {
			/* translators: %s: tag */
			$parts[] = sprintf( __( 'tagged «%s»', 'linkwise-blog' ), $req['tag'] );
		}
		$out .= '<p class="linkwise-filtro">';
		/* translators: 1: number of bookmarks, 2: filters */
		$out .= esc_html( sprintf( _n( '%1$d bookmark · %2$s', '%1$d bookmarks · %2$s', $total, 'linkwise-blog' ), $total, implode( ', ', $parts ) ) );
		$out .= ' <a href="' . linkwise_url( array() ) . '">' . esc_html__( 'Show all', 'linkwise-blog' ) . '</a></p>';
	}

	$out .= linkwise_render_list( $shown, ! $fixedtag, $req );

	// Pagination.
	if ( $pages > 1 ) {
		$keep = array(
			'lw_mes' => $req['mes'] ? $req['mes'] : null,
			'lw_tag' => ( $req['tag'] && ! $fixedtag ) ? $req['tag'] : null,
		);
		$out .= '<nav class="linkwise-paginas" aria-label="' . esc_attr__( 'Bookmarks pages', 'linkwise-blog' ) . '">';
		$out .= $page > 1 ? '<a class="linkwise-paginas__ant" rel="prev" href="' . linkwise_url( $keep + array( 'lw_pag' => $page - 1 ) ) . '">← ' . esc_html__( 'Newer', 'linkwise-blog' ) . '</a>' : '<span></span>';
		/* translators: 1: current page, 2: total pages */
		$out .= '<span class="linkwise-paginas__actual">' . esc_html( sprintf( __( 'Page %1$d of %2$d', 'linkwise-blog' ), $page, $pages ) ) . '</span>';
		$out .= $page < $pages ? '<a class="linkwise-paginas__sig" rel="next" href="' . linkwise_url( $keep + array( 'lw_pag' => $page + 1 ) ) . '">' . esc_html__( 'Older', 'linkwise-blog' ) . ' →</a>' : '<span></span>';
		$out .= '</nav>';
	}

	return $out . '</div>';
}

/**
 * List of bookmarks grouped by month.
 *
 * @param array $items     Bookmarks.
 * @param bool  $tag_links Make tags links that filter the list.
 * @param array $req       Current filters.
 * @return string
 */
function linkwise_render_list( array $items, $tag_links, array $req = array() ) {
	if ( ! $items ) {
		return '<p class="linkwise linkwise--vacio">' . esc_html__( 'No bookmarks to show yet.', 'linkwise-blog' ) . '</p>';
	}
	$out   = '';
	$month = '';
	foreach ( $items as $b ) {
		/* translators: date format for the month headings, see https://www.php.net/date */
		$this_month = wp_date( __( 'F Y', 'linkwise-blog' ), $b['fecha'] );
		if ( $this_month !== $month ) {
			$out  .= ( $month ? '</ul>' : '' ) . '<h2 class="linkwise__mes">' . esc_html( $this_month ) . '</h2><ul class="linkwise__lista">';
			$month = $this_month;
		}
		$out .= '<li class="linkwise__enlace">';
		$out .= '<a class="linkwise__titulo" href="' . esc_url( $b['url'] ) . '">' . esc_html( $b['titulo'] ) . '</a>';
		/* translators: short date format, see https://www.php.net/date */
		$out .= '<span class="linkwise__meta">' . esc_html( linkwise_dominio( $b['url'] ) ) . ' · ' . esc_html( wp_date( __( 'M j', 'linkwise-blog' ), $b['fecha'] ) ) . '</span>';
		if ( $b['descripcion'] ) {
			$out .= '<p class="linkwise__descripcion">' . esc_html( $b['descripcion'] ) . '</p>';
		}
		if ( $b['etiquetas'] ) {
			$tags = array();
			foreach ( $b['etiquetas'] as $t ) {
				$tags[] = $tag_links ? '<a rel="nofollow" href="' . linkwise_url( array( 'lw_tag' => $t ) ) . '">' . esc_html( $t ) . '</a>' : esc_html( $t );
			}
			$out .= '<p class="linkwise__etiquetas">' . implode( ' · ', $tags ) . '</p>';
		}
		$out .= '</li>';
	}
	return $out . '</ul>';
}
add_shortcode( 'linkwise', 'linkwise_shortcode' );

/**
 * Minimal styles, unless the theme declares add_theme_support( 'linkwise' ).
 */
function linkwise_maybe_enqueue_style() {
	if ( current_theme_supports( 'linkwise' ) || wp_style_is( 'linkwise', 'enqueued' ) ) {
		return;
	}
	wp_register_style( 'linkwise', false, array(), LINKWISE_VERSION );
	wp_enqueue_style( 'linkwise' );
	wp_add_inline_style(
		'linkwise',
		'.linkwise__lista,.linkwise-widget ul{list-style:none;margin:0;padding:0}.linkwise__enlace{padding:1em 0;border-bottom:1px solid rgba(0,0,0,.1)}.linkwise__titulo{font-weight:700}.linkwise__meta,.linkwise__etiquetas,.linkwise-widget small{display:block;font-size:.85em;opacity:.7}.linkwise__descripcion{margin:.4em 0 0}.linkwise-widget li{margin:0 0 .8em}.linkwise-archivo{margin:0 0 2em}.linkwise-archivo__ano{display:flex;gap:.8em;align-items:baseline;flex-wrap:wrap;margin:.3em 0}.linkwise-archivo__y{font-weight:700}.linkwise-archivo ul{list-style:none;margin:0;padding:0;display:flex;flex-wrap:wrap;gap:.3em .9em}.linkwise-archivo [aria-current]{font-weight:700}.linkwise-archivo__n{opacity:.6;font-size:.85em}.linkwise-filtro{padding:.6em .9em;background:rgba(0,0,0,.05)}.linkwise-paginas{display:flex;justify-content:space-between;align-items:center;gap:1em;margin:2em 0 0;padding-top:1em;border-top:1px solid rgba(0,0,0,.15)}'
	);
}

/**
 * Widget: latest bookmarks.
 */
class Linkwise_Widget extends WP_Widget {

	/** Constructor. */
	public function __construct() {
		parent::__construct(
			'linkwise_widget',
			__( 'Linkwise: latest bookmarks', 'linkwise-blog' ),
			array( 'description' => __( 'Your latest public Linkwise bookmarks.', 'linkwise-blog' ) )
		);
	}

	/**
	 * Front end.
	 *
	 * @param array $args     Sidebar args.
	 * @param array $instance Settings.
	 */
	public function widget( $args, $instance ) {
		$items = linkwise_get_bookmarks( max( 1, (int) ( $instance['number'] ?? 5 ) ) );
		if ( ! $items ) {
			return;
		}
		linkwise_maybe_enqueue_style();
		$title = ! empty( $instance['title'] ) ? $instance['title'] : __( 'Bookmarks', 'linkwise-blog' );
		echo $args['before_widget']; // phpcs:ignore WordPress.Security.EscapeOutput
		echo $args['before_title'] . esc_html( apply_filters( 'widget_title', $title, $instance, $this->id_base ) ) . $args['after_title']; // phpcs:ignore WordPress.Security.EscapeOutput
		echo '<div class="linkwise-widget"><ul>';
		foreach ( $items as $b ) {
			/* translators: short date format, see https://www.php.net/date */
			printf( '<li><a href="%1$s">%2$s</a><small>%3$s · %4$s</small></li>', esc_url( $b['url'] ), esc_html( $b['titulo'] ), esc_html( linkwise_dominio( $b['url'] ) ), esc_html( wp_date( __( 'M j', 'linkwise-blog' ), $b['fecha'] ) ) );
		}
		echo '</ul>';
		if ( ! empty( $instance['more_url'] ) ) {
			echo '<p><a href="' . esc_url( $instance['more_url'] ) . '">' . esc_html__( 'All bookmarks', 'linkwise-blog' ) . ' →</a></p>';
		}
		echo '</div>' . $args['after_widget']; // phpcs:ignore WordPress.Security.EscapeOutput
	}

	/**
	 * Form.
	 *
	 * @param array $instance Settings.
	 * @return string
	 */
	public function form( $instance ) {
		$fields = array(
			'title'    => array( __( 'Title:', 'linkwise-blog' ), 'text', $instance['title'] ?? __( 'Bookmarks', 'linkwise-blog' ) ),
			'number'   => array( __( 'Number of bookmarks:', 'linkwise-blog' ), 'number', $instance['number'] ?? 5 ),
			'more_url' => array( __( 'Link to the full list (optional):', 'linkwise-blog' ), 'url', $instance['more_url'] ?? '' ),
		);
		foreach ( $fields as $k => $f ) {
			printf(
				'<p><label for="%1$s">%2$s</label><input class="widefat" id="%1$s" name="%3$s" type="%4$s" value="%5$s"></p>',
				esc_attr( $this->get_field_id( $k ) ),
				esc_html( $f[0] ),
				esc_attr( $this->get_field_name( $k ) ),
				esc_attr( $f[1] ),
				esc_attr( $f[2] )
			);
		}
		return '';
	}

	/**
	 * Save.
	 *
	 * @param array $new New.
	 * @param array $old Old.
	 * @return array
	 */
	public function update( $new, $old ) {
		return array(
			'title'    => sanitize_text_field( $new['title'] ?? '' ),
			'number'   => max( 1, min( 50, (int) ( $new['number'] ?? 5 ) ) ),
			'more_url' => esc_url_raw( $new['more_url'] ?? '' ),
		);
	}
}
add_action(
	'widgets_init',
	function () {
		register_widget( 'Linkwise_Widget' );
	}
);

/* =========================================================================
 * Admin: Settings › Linkwise
 * ====================================================================== */

add_action(
	'admin_menu',
	function () {
		add_options_page( 'Linkwise', 'Linkwise', 'manage_options', 'linkwise-blog', 'linkwise_settings_page' );
	}
);

add_filter(
	'plugin_action_links_' . plugin_basename( __FILE__ ),
	function ( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'options-general.php?page=linkwise-blog' ) ) . '">' . esc_html__( 'Settings', 'linkwise-blog' ) . '</a>' );
		return $links;
	}
);

/**
 * Settings page.
 */
function linkwise_settings_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$notice = '';
	if ( isset( $_POST['linkwise_nonce'] ) && wp_verify_nonce( sanitize_key( $_POST['linkwise_nonce'] ), 'linkwise_save' ) ) {
		$s = linkwise_settings();
		if ( isset( $_POST['regenerate'] ) ) {
			linkwise_key( true );
			$notice = '<div class="notice notice-warning"><p>' . esc_html__( 'New key created. Paste it in Linkwise, the old one no longer works.', 'linkwise-blog' ) . '</p></div>';
		} else {
			$instance      = esc_url_raw( untrailingslashit( wp_unslash( $_POST['instance'] ?? '' ) ) );
			$s['instance'] = $instance ? $instance : LINKWISE_DEFAULT_INSTANCE;
			$s['username'] = sanitize_user( ltrim( wp_unslash( $_POST['username'] ?? '' ), '@' ), true );
			$s['mode']     = ( isset( $_POST['mode'] ) && 'push' === $_POST['mode'] ) ? 'push' : 'rss';
			update_option( LINKWISE_OPT_SETTINGS, $s, false );
			$r = linkwise_fetch_feed();
			if ( is_wp_error( $r ) ) {
				$notice = '<div class="notice notice-' . ( 'push' === $s['mode'] ? 'info' : 'error' ) . '"><p>' . esc_html(
					sprintf(
						/* translators: %s: error message */
						__( 'Saved. The RSS feed could not be read from this server: %s', 'linkwise-blog' ),
						$r->get_error_message()
					)
				) . ( 'push' === $s['mode'] ? ' ' . esc_html__( 'Your site receives updates from Linkwise, so this is not a problem.', 'linkwise-blog' ) : '' ) . '</p></div>';
			} else {
				/* translators: %d: number of bookmarks */
				$notice = '<div class="notice notice-success"><p>' . esc_html( sprintf( _n( 'Saved. %d bookmark read from the RSS feed.', 'Saved. %d bookmarks read from the RSS feed.', $r, 'linkwise-blog' ), $r ) ) . '</p></div>';
			}
		}
	}

	$s       = linkwise_settings();
	$d       = get_option( LINKWISE_OPT_DATA, array() );
	$sources = array(
		'rss'    => __( 'RSS feed', 'linkwise-blog' ),
		'push'   => __( 'Pushed from Linkwise', 'linkwise-blog' ),
		'envio'  => __( 'Pushed from Linkwise', 'linkwise-blog' ),
		'pagina' => __( 'Profile page', 'linkwise-blog' ),
	);
	?>
	<div class="wrap">
		<h1>Linkwise</h1>
		<?php echo $notice; // phpcs:ignore WordPress.Security.EscapeOutput ?>
		<form method="post">
			<?php wp_nonce_field( 'linkwise_save', 'linkwise_nonce' ); ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="username"><?php esc_html_e( 'Linkwise username', 'linkwise-blog' ); ?></label></th>
					<td><input class="regular-text" id="username" name="username" value="<?php echo esc_attr( $s['username'] ); ?>" placeholder="torresburriel">
					<?php if ( linkwise_profile_url() ) : ?>
						<p class="description"><a href="<?php echo esc_url( linkwise_profile_url() ); ?>"><?php echo esc_html( linkwise_profile_url() ); ?></a> · <a href="<?php echo esc_url( linkwise_feed_url() ); ?>">RSS</a></p>
					<?php endif; ?></td>
				</tr>
				<tr>
					<th scope="row"><label for="instance"><?php esc_html_e( 'Linkwise address', 'linkwise-blog' ); ?></label></th>
					<td><input class="regular-text" type="url" id="instance" name="instance" value="<?php echo esc_attr( $s['instance'] ); ?>"></td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'How bookmarks arrive', 'linkwise-blog' ); ?></th>
					<td>
						<label><input type="radio" name="mode" value="rss" <?php checked( 'rss', $s['mode'] ); ?>> <?php esc_html_e( 'Read my RSS feed every hour', 'linkwise-blog' ); ?></label><br>
						<label><input type="radio" name="mode" value="push" <?php checked( 'push', $s['mode'] ); ?>> <?php esc_html_e( 'Linkwise sends them when they change (recommended)', 'linkwise-blog' ); ?></label>
						<p class="description"><?php esc_html_e( 'Pushing is instant and also works when your hosting cannot reach Linkwise. In Linkwise, open Settings › Connect to WordPress and paste the address and the key below.', 'linkwise-blog' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Your site address', 'linkwise-blog' ); ?></th>
					<td><code><?php echo esc_html( home_url( '/' ) ); ?></code></td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Key for Linkwise', 'linkwise-blog' ); ?></th>
					<td><input class="regular-text code" readonly value="<?php echo esc_attr( linkwise_key() ); ?>" onfocus="this.select()">
					<button class="button" name="regenerate" value="1" onclick="return confirm('<?php echo esc_js( __( 'Create a new key? The current one will stop working.', 'linkwise-blog' ) ); ?>')"><?php esc_html_e( 'New key', 'linkwise-blog' ); ?></button></td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Status', 'linkwise-blog' ); ?></th>
					<td>
						<?php
						$n = count( linkwise_get_bookmarks() );
						/* translators: %d: number of bookmarks */
						echo esc_html( sprintf( _n( '%d bookmark stored', '%d bookmarks stored', $n, 'linkwise-blog' ), $n ) );
						if ( ! empty( $d['actualizado'] ) ) {
							/* translators: 1: date, 2: source */
							echo '<br>' . esc_html( sprintf( __( 'Last update: %1$s (%2$s)', 'linkwise-blog' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $d['actualizado'] ), $sources[ $d['via'] ?? '' ] ?? '' ) );
						}
						if ( ! empty( $d['error'] ) ) {
							/* translators: 1: date, 2: error */
							echo '<br>' . esc_html( sprintf( __( 'Last RSS error: %1$s, %2$s. The last good copy is still shown.', 'linkwise-blog' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $d['fallo'] ), $d['error'] ) );
						}
						?>
					</td>
				</tr>
			</table>
			<?php submit_button( __( 'Save and update now', 'linkwise-blog' ) ); ?>
		</form>
		<h2><?php esc_html_e( 'Showing your bookmarks', 'linkwise-blog' ); ?></h2>
		<p><?php esc_html_e( 'Full list grouped by month on any page or post:', 'linkwise-blog' ); ?> <code>[linkwise]</code> · <code>[linkwise limit="20"]</code> · <code>[linkwise tag="ai"]</code></p>
		<p><?php esc_html_e( 'Latest bookmarks in a sidebar: Appearance › Widgets › «Linkwise: latest bookmarks».', 'linkwise-blog' ); ?></p>
	</div>
	<?php
}

/* =========================================================================
 * Lifecycle
 * ====================================================================== */

add_action(
	'plugins_loaded',
	function () {
		load_plugin_textdomain( 'linkwise-blog', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
	}
);

add_action(
	'init',
	function () {
		if ( ! wp_next_scheduled( LINKWISE_CRON ) ) {
			wp_schedule_event( time() + 120, 'hourly', LINKWISE_CRON );
		}
	}
);

register_activation_hook(
	__FILE__,
	function () {
		linkwise_settings();
		linkwise_key();
		if ( ! wp_next_scheduled( LINKWISE_CRON ) ) {
			wp_schedule_event( time() + 120, 'hourly', LINKWISE_CRON );
		}
	}
);

register_deactivation_hook(
	__FILE__,
	function () {
		wp_clear_scheduled_hook( LINKWISE_CRON );
	}
);
