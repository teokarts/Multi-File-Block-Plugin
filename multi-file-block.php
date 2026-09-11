<?php
/**
 * Plugin Name: Multi File Block
 * Description: Multiple files block with custom titles, file sizes, Greek live download counter, and ordering controls in Gutenberg.
 * Version: 1.7.0
 * Author: You
 * License: GPL-2.0-or-later
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Register block assets and block type.
 */
function mfb_register_block() {
	$js_path  = plugin_dir_path( __FILE__ ) . 'multi-file-block.js';
	$css_path = plugin_dir_path( __FILE__ ) . 'multi-file-block.css';

	wp_register_script(
		'mfb-block',
		plugins_url( 'multi-file-block.js', __FILE__ ),
		array(
			'wp-blocks',
			'wp-element',
			'wp-components',
			'wp-block-editor',
			'wp-i18n',
			'wp-icons',
		),
		file_exists( $js_path ) ? filemtime( $js_path ) : '1.7.0',
		true
	);

	wp_register_style(
		'mfb-style',
		plugins_url( 'multi-file-block.css', __FILE__ ),
		array(),
		file_exists( $css_path ) ? filemtime( $css_path ) : '1.7.0'
	);

	register_block_type(
		'mfb/multi-file',
		array(
			'editor_script'   => 'mfb-block',
			'style'           => 'mfb-style',
			'render_callback' => 'mfb_render_callback',
			'attributes'      => array(
				'files' => array(
					'type'    => 'array',
					'default' => array(),
					'items'   => array(
						'type' => 'object',
					),
				),
				'showIcons' => array(
					'type'    => 'boolean',
					'default' => true,
				),
				'showSize' => array(
					'type'    => 'boolean',
					'default' => true,
				),
				'showCount' => array(
					'type'    => 'boolean',
					'default' => true,
				),
			),
			'supports'        => array(
				'align'   => true,
				'spacing' => array(
					'margin'  => true,
					'padding' => true,
				),
			),
		)
	);
}
add_action( 'init', 'mfb_register_block' );

/**
 * Return a normalized extension for styling.
 */
function mfb_get_extension( $file ) {
	$filename = isset( $file['filename'] ) ? (string) $file['filename'] : '';
	$url      = isset( $file['url'] ) ? (string) $file['url'] : '';

	if ( $filename ) {
		$source = $filename;
	} else {
		$path   = wp_parse_url( $url, PHP_URL_PATH );
		$source = $path ? wp_basename( $path ) : '';
	}

	$extension = strtolower( pathinfo( $source, PATHINFO_EXTENSION ) );

	$extension_map = array(
		'docx' => 'doc',
		'xlsx' => 'xls',
		'pptx' => 'ppt',
		'jpeg' => 'jpg',
	);

	if ( isset( $extension_map[ $extension ] ) ) {
		$extension = $extension_map[ $extension ];
	}

	return $extension ? $extension : 'file';
}

/**
 * Render the extension badge.
 */
function mfb_get_icon_html( $extension ) {
	$allowed_extension = sanitize_html_class( $extension, 'file' );
	$label             = strtoupper( $allowed_extension );

	return sprintf(
		'<span class="mfb-icon mfb-ext-%1$s" aria-hidden="true">%2$s</span>',
		esc_attr( $allowed_extension ),
		esc_html( $label )
	);
}

/**
 * Convert an uploads URL to a local filesystem path.
 */
function mfb_get_local_path_from_url( $url ) {
	$uploads = wp_upload_dir();

	if (
		empty( $uploads['baseurl'] ) ||
		empty( $uploads['basedir'] )
	) {
		return '';
	}

	$base_url = trailingslashit( $uploads['baseurl'] );

	if ( strpos( $url, $base_url ) !== 0 ) {
		return '';
	}

	$relative_path = substr( $url, strlen( $base_url ) );

	if ( false === $relative_path || '' === $relative_path ) {
		return '';
	}

	return wp_normalize_path(
		trailingslashit( $uploads['basedir'] ) . ltrim( $relative_path, '/' )
	);
}

/**
 * Get the readable file size.
 */
function mfb_get_file_size( $file ) {
	$attachment_id = ! empty( $file['id'] ) ? absint( $file['id'] ) : 0;

	if ( $attachment_id ) {
		$path = get_attached_file( $attachment_id );

		if ( $path && is_file( $path ) && is_readable( $path ) ) {
			$bytes = filesize( $path );

			if ( false !== $bytes ) {
				return size_format( $bytes );
			}
		}
	}

	$url = isset( $file['url'] ) ? esc_url_raw( $file['url'] ) : '';

	if ( $url ) {
		$local_path = mfb_get_local_path_from_url( $url );

		if (
			$local_path &&
			is_file( $local_path ) &&
			is_readable( $local_path )
		) {
			$bytes = filesize( $local_path );

			if ( false !== $bytes ) {
				return size_format( $bytes );
			}
		}
	}

	return '';
}

/**
 * Get the stored download count.
 */
function mfb_get_download_count( $file ) {
	$attachment_id = ! empty( $file['id'] ) ? absint( $file['id'] ) : 0;

	if ( $attachment_id ) {
		return max(
			0,
			(int) get_post_meta(
				$attachment_id,
				'mfb_downloads',
				true
			)
		);
	}

	$url = isset( $file['url'] ) ? esc_url_raw( $file['url'] ) : '';

	if ( ! $url ) {
		return 0;
	}

	$counts = get_option( 'mfb_url_download_counts', array() );

	if ( ! is_array( $counts ) ) {
		return 0;
	}

	$key = md5( $url );

	return isset( $counts[ $key ] ) ? max( 0, (int) $counts[ $key ] ) : 0;
}

/**
 * Greek singular/plural download label.
 */
function mfb_get_download_label( $count ) {
	$count = max( 0, (int) $count );

	return sprintf(
		'%1$d %2$s',
		$count,
		1 === $count ? 'λήψη' : 'λήψεις'
	);
}

/**
 * Build a counted download URL.
 */
function mfb_get_counted_url( $file ) {
	$attachment_id = ! empty( $file['id'] ) ? absint( $file['id'] ) : 0;
	$file_url      = isset( $file['url'] ) ? esc_url_raw( $file['url'] ) : '';

	if ( $attachment_id ) {
		return add_query_arg(
			array(
				'mfb_download' => 1,
				'id'           => $attachment_id,
			),
			home_url( '/' )
		);
	}

	if ( ! $file_url ) {
		return '';
	}

	return add_query_arg(
		array(
			'mfb_download' => 1,
			'key'          => rawurlencode( base64_encode( $file_url ) ),
		),
		home_url( '/' )
	);
}

/**
 * Process counted download requests.
 */
function mfb_handle_download() {
	if ( empty( $_GET['mfb_download'] ) ) {
		return;
	}

	nocache_headers();

	$target_url = '';

	if ( isset( $_GET['id'] ) ) {
		$attachment_id = absint( $_GET['id'] );

		if ( $attachment_id ) {
			$target_url = wp_get_attachment_url( $attachment_id );

			if ( $target_url ) {
				$current_count = (int) get_post_meta(
					$attachment_id,
					'mfb_downloads',
					true
				);

				update_post_meta(
					$attachment_id,
					'mfb_downloads',
					max( 0, $current_count ) + 1
				);
			}
		}
	} elseif ( isset( $_GET['key'] ) ) {
		$encoded_url = sanitize_text_field(
			wp_unslash( $_GET['key'] )
		);

		$decoded_url = base64_decode(
			rawurldecode( $encoded_url ),
			true
		);

		if ( $decoded_url ) {
			$target_url = esc_url_raw( $decoded_url );

			if ( $target_url ) {
				$counts = get_option(
					'mfb_url_download_counts',
					array()
				);

				if ( ! is_array( $counts ) ) {
					$counts = array();
				}

				$url_key = md5( $target_url );

				$counts[ $url_key ] = isset( $counts[ $url_key ] )
					? max( 0, (int) $counts[ $url_key ] ) + 1
					: 1;

				update_option(
					'mfb_url_download_counts',
					$counts,
					false
				);
			}
		}
	}

	if ( $target_url ) {
		wp_safe_redirect( $target_url, 302 );
		exit;
	}

	status_header( 404 );

	wp_die(
		esc_html__( 'Το αρχείο δεν βρέθηκε.', 'mfb' ),
		esc_html__( 'Το αρχείο δεν βρέθηκε', 'mfb' ),
		array(
			'response' => 404,
		)
	);
}
add_action( 'template_redirect', 'mfb_handle_download' );

/**
 * Register REST endpoint for live counters.
 */
function mfb_register_rest_routes() {
	register_rest_route(
		'mfb/v1',
		'/counts',
		array(
			'methods'             => WP_REST_Server::READABLE,
			'permission_callback' => '__return_true',
			'callback'            => 'mfb_rest_get_counts',
			'args'                => array(
				'ids' => array(
					'type'              => 'string',
					'sanitize_callback' => 'sanitize_text_field',
					'required'          => false,
				),
				'keys' => array(
					'type'              => 'string',
					'sanitize_callback' => 'sanitize_text_field',
					'required'          => false,
				),
			),
		)
	);
}
add_action( 'rest_api_init', 'mfb_register_rest_routes' );

/**
 * REST response callback.
 */
function mfb_rest_get_counts( WP_REST_Request $request ) {
	$response = array(
		'ids'  => array(),
		'keys' => array(),
	);

	$ids_parameter = (string) $request->get_param( 'ids' );

	if ( $ids_parameter ) {
		$ids = array_unique(
			array_filter(
				array_map(
					'absint',
					explode( ',', $ids_parameter )
				)
			)
		);

		foreach ( array_slice( $ids, 0, 100 ) as $attachment_id ) {
			$response['ids'][ (string) $attachment_id ] = max(
				0,
				(int) get_post_meta(
					$attachment_id,
					'mfb_downloads',
					true
				)
			);
		}
	}

	$keys_parameter = (string) $request->get_param( 'keys' );

	if ( $keys_parameter ) {
		$keys = array_unique(
			array_filter(
				array_map(
					'sanitize_text_field',
					explode( ',', $keys_parameter )
				)
			)
		);

		$counts = get_option(
			'mfb_url_download_counts',
			array()
		);

		if ( ! is_array( $counts ) ) {
			$counts = array();
		}

		foreach ( array_slice( $keys, 0, 100 ) as $key ) {
			$response['keys'][ $key ] = isset( $counts[ $key ] )
				? max( 0, (int) $counts[ $key ] )
				: 0;
		}
	}

	$rest_response = rest_ensure_response( $response );

	$rest_response->header(
		'Cache-Control',
		'no-store, no-cache, must-revalidate, max-age=0'
	);

	return $rest_response;
}

/**
 * Print the live-count JavaScript once in the footer.
 */
function mfb_enqueue_live_counter_script_once() {
	static $scheduled = false;

	if ( $scheduled ) {
		return;
	}

	$scheduled = true;

	add_action(
		'wp_footer',
		function () {
			$endpoint = rest_url( 'mfb/v1/counts' );
			?>
			<script>
			(function () {
				'use strict';

				function updateMfbCounters() {
					var nodes = document.querySelectorAll(
						'.mfb-count[data-mfb-id], .mfb-count[data-mfb-key]'
					);

					if (!nodes.length) {
						return;
					}

					var ids = [];
					var keys = [];

					nodes.forEach(function (node) {
						var id = node.getAttribute('data-mfb-id');
						var key = node.getAttribute('data-mfb-key');

						if (id && ids.indexOf(id) === -1) {
							ids.push(id);
						}

						if (key && keys.indexOf(key) === -1) {
							keys.push(key);
						}
					});

					var endpoint = new URL(
						<?php echo wp_json_encode( esc_url_raw( $endpoint ) ); ?>
					);

					if (ids.length) {
						endpoint.searchParams.set('ids', ids.join(','));
					}

					if (keys.length) {
						endpoint.searchParams.set('keys', keys.join(','));
					}

					endpoint.searchParams.set('_mfb', Date.now().toString());

					fetch(endpoint.toString(), {
						credentials: 'same-origin',
						cache: 'no-store',
						headers: {
							'Accept': 'application/json'
						}
					})
					.then(function (response) {
						if (!response.ok) {
							throw new Error('Counter request failed.');
						}

						return response.json();
					})
					.then(function (data) {
						nodes.forEach(function (node) {
							var id = node.getAttribute('data-mfb-id');
							var key = node.getAttribute('data-mfb-key');
							var count = 0;

							if (
								id &&
								data.ids &&
								Object.prototype.hasOwnProperty.call(data.ids, id)
							) {
								count = parseInt(data.ids[id], 10) || 0;
							} else if (
								key &&
								data.keys &&
								Object.prototype.hasOwnProperty.call(data.keys, key)
							) {
								count = parseInt(data.keys[key], 10) || 0;
							}

							node.textContent =
								count === 1
									? '1 λήψη'
									: count + ' λήψεις';
						});
					})
					.catch(function () {
						// Keep the server-rendered value if REST is unavailable.
					});
				}

				if (document.readyState === 'loading') {
					document.addEventListener(
						'DOMContentLoaded',
						updateMfbCounters
					);
				} else {
					updateMfbCounters();
				}
			}());
			</script>
			<?php
		},
		20
	);
}

/**
 * Render the block on the front end.
 */
function mfb_render_callback( $attributes ) {
	$files = isset( $attributes['files'] ) && is_array( $attributes['files'] )
		? $attributes['files']
		: array();

	if ( empty( $files ) ) {
		return '';
	}

	$show_icons = array_key_exists( 'showIcons', $attributes )
		? (bool) $attributes['showIcons']
		: true;

	$show_size = array_key_exists( 'showSize', $attributes )
		? (bool) $attributes['showSize']
		: true;

	$show_count = array_key_exists( 'showCount', $attributes )
		? (bool) $attributes['showCount']
		: true;

	if ( $show_count ) {
		mfb_enqueue_live_counter_script_once();
	}

	$output = '<div class="mfb-wrapper">';
	$output .= '<ul class="mfb-list">';

	foreach ( $files as $file ) {
		if ( ! is_array( $file ) ) {
			continue;
		}

		$file_url = isset( $file['url'] )
			? esc_url_raw( $file['url'] )
			: '';

		if ( ! $file_url ) {
			continue;
		}

		$attachment_id = ! empty( $file['id'] )
			? absint( $file['id'] )
			: 0;

		$filename = isset( $file['filename'] )
			? sanitize_text_field( $file['filename'] )
			: '';

		/*
		 * The custom block title is used first.
		 * If it is empty, fall back to filename.
		 */
		$title = isset( $file['title'] )
			? sanitize_text_field( $file['title'] )
			: '';

		if ( '' === trim( $title ) ) {
			$title = $filename;
		}

		if ( '' === trim( $title ) ) {
			$url_path = wp_parse_url(
				$file_url,
				PHP_URL_PATH
			);

			$title = $url_path
				? wp_basename( $url_path )
				: 'Αρχείο';
		}

		$download_url = mfb_get_counted_url( $file );

		if ( ! $download_url ) {
			continue;
		}

		$output .= '<li class="mfb-item">';

		if ( $show_icons ) {
			$output .= mfb_get_icon_html(
				mfb_get_extension( $file )
			);
		}

		$output .= '<div class="mfb-text">';

		$output .= sprintf(
			'<a class="mfb-title mfb-link" href="%1$s" download>%2$s</a>',
			esc_url( $download_url ),
			esc_html( $title )
		);

		$meta_parts = array();

		if ( $show_size ) {
			$file_size = mfb_get_file_size( $file );

			if ( $file_size ) {
				$meta_parts[] = esc_html( $file_size );
			}
		}

		if ( $show_count ) {
			$download_count = mfb_get_download_count( $file );
			$count_label     = mfb_get_download_label( $download_count );

			if ( $attachment_id ) {
				$meta_parts[] = sprintf(
					'<span class="mfb-count" data-mfb-id="%1$d">%2$s</span>',
					$attachment_id,
					esc_html( $count_label )
				);
			} else {
				$url_key = md5( $file_url );

				$meta_parts[] = sprintf(
					'<span class="mfb-count" data-mfb-key="%1$s">%2$s</span>',
					esc_attr( $url_key ),
					esc_html( $count_label )
				);
			}
		}

		if ( ! empty( $meta_parts ) ) {
			$output .= '<div class="mfb-size">';
			$output .= '(' . implode( ' &middot; ', $meta_parts ) . ')';
			$output .= '</div>';
		}

		$output .= '</div>';
		$output .= '</li>';
	}

	$output .= '</ul>';
	$output .= '</div>';

	return $output;
}