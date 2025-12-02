<?php
/**
 * Plugin Name: Multi File Block
 * Description: Upload/select and display multiple files with type badges, file sizes, and live download counting (Greek labels).
 * Version: 1.4.0
 * Author: You
 * License: GPL-2.0-or-later
 */

if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Register block and assets
 */
function mfb_register_block() {
    wp_register_script(
        'mfb-block',
        plugins_url( 'multi-file-block.js', __FILE__ ),
        array( 'wp-blocks', 'wp-element', 'wp-components', 'wp-block-editor', 'wp-i18n', 'wp-data' ),
        filemtime( plugin_dir_path( __FILE__ ) . 'multi-file-block.js' )
    );

    wp_register_style(
        'mfb-style',
        plugins_url( 'multi-file-block.css', __FILE__ ),
        array(),
        filemtime( plugin_dir_path( __FILE__ ) . 'multi-file-block.css' )
    );

    register_block_type( 'mfb/multi-file', array(
        'editor_script'   => 'mfb-block',
        'style'           => 'mfb-style',
        'render_callback' => 'mfb_render_callback',
        'attributes'      => array(
            'files' => array(
                'type'    => 'array',
                'default' => array(),
                'items'   => array( 'type' => 'object' ),
            ),
            'showIcons' => array( 'type' => 'boolean', 'default' => true ),
            'showSize'  => array( 'type' => 'boolean', 'default' => true ),
            'showCount' => array( 'type' => 'boolean', 'default' => true ),
            'listStyle' => array( 'type' => 'string',  'default' => 'ul' ),
        ),
        'supports' => array(
            'align'   => true,
            'spacing' => array( 'margin' => true, 'padding' => true ),
        ),
    ) );
}
add_action( 'init', 'mfb_register_block' );

/**
 * -------- Download counting + redirect handler --------
 * Link points to /?mfb_download=1&id=ATTACHMENT_ID or /?mfb_download=1&u=BASE64_URL
 */
function mfb_handle_download_redirect() {
    if ( ! isset( $_GET['mfb_download'] ) ) return;

    nocache_headers();

    $target_url = '';
    if ( isset( $_GET['id'] ) && is_numeric( $_GET['id'] ) ) {
        $id  = (int) $_GET['id'];
        $url = wp_get_attachment_url( $id );
        if ( $url ) {
            $target_url = $url;
            $count = (int) get_post_meta( $id, 'mfb_downloads', true );
            update_post_meta( $id, 'mfb_downloads', $count + 1 );
        }
    } elseif ( isset( $_GET['u'] ) ) {
        $raw = base64_decode( sanitize_text_field( wp_unslash( $_GET['u'] ) ) );
        if ( $raw ) {
            $target_url = esc_url_raw( $raw );
            $map = get_option( 'mfb_url_download_counts', array() );
            if ( ! is_array( $map ) ) $map = array();
            $key = md5( $target_url );
            $map[ $key ] = isset( $map[ $key ] ) ? ( (int) $map[ $key ] + 1 ) : 1;
            update_option( 'mfb_url_download_counts', $map, false );
        }
    }

    if ( $target_url ) {
        wp_safe_redirect( $target_url, 302 );
        exit;
    }

    status_header( 404 );
    wp_die( esc_html__( 'File not found.', 'mfb' ) );
}
add_action( 'init', 'mfb_handle_download_redirect' );

/**
 * -------- REST API: live counts --------
 * GET /wp-json/mfb/v1/counts?ids=1,2,3&keys=ab12,cd34
 */
function mfb_register_rest_routes() {
    register_rest_route( 'mfb/v1', '/counts', array(
        'methods'  => 'GET',
        'callback' => function( WP_REST_Request $req ) {
            $ids  = array_filter( array_map( 'intval', array_filter( explode( ',', (string) $req->get_param( 'ids' ) ) ) ) );
            $keys = array_filter( array_map( 'sanitize_text_field', array_filter( explode( ',', (string) $req->get_param( 'keys' ) ) ) ) );

            $resp = array( 'ids' => array(), 'keys' => array() );

            foreach ( $ids as $id ) {
                $resp['ids'][ $id ] = (int) get_post_meta( $id, 'mfb_downloads', true );
            }

            if ( $keys ) {
                $map = get_option( 'mfb_url_download_counts', array() );
                if ( ! is_array( $map ) ) $map = array();
                foreach ( $keys as $k ) {
                    $resp['keys'][ $k ] = isset( $map[ $k ] ) ? (int) $map[ $k ] : 0;
                }
            }

            return rest_ensure_response( $resp );
        },
        'permission_callback' => '__return_true',
    ) );
}
add_action( 'rest_api_init', 'mfb_register_rest_routes' );

/**
 * Helpers
 */
function mfb_ext_from( $file ){
    $name = $file['filename'] ?? '';
    $url  = $file['url'] ?? '';
    $src  = $name ?: ( $url ? wp_basename( parse_url( $url, PHP_URL_PATH ) ) : '' );
    $ext  = strtolower( pathinfo( $src, PATHINFO_EXTENSION ) );
    $map = array( 'docx' => 'doc', 'xlsx' => 'xls', 'pptx' => 'ppt', 'jpeg' => 'jpg' );
    return $map[$ext] ?? ( $ext ?: 'file' );
}

function mfb_icon_badge_html( $ext ){
    $label = strtoupper( $ext ?: 'file' );
    return '<span class="mfb-icon mfb-ext-' . esc_attr( $ext ) . '" aria-hidden="true">' . esc_html( $label ) . '</span>';
}

function mfb_local_path_from_url( $url ){
    $uploads = wp_upload_dir();
    if ( empty( $uploads['baseurl'] ) || empty( $uploads['basedir'] ) ) return '';
    $baseurl = rtrim( $uploads['baseurl'], '/' );
    if ( strpos( $url, $baseurl . '/' ) === 0 ) {
        $relative = substr( $url, strlen( $baseurl ) );
        return wp_normalize_path( $uploads['basedir'] . $relative );
    }
    return '';
}

function mfb_get_file_size( $file ){
    if ( ! empty( $file['id'] ) ) {
        $path = get_attached_file( (int) $file['id'] );
        if ( $path && file_exists( $path ) ) {
            $bytes = @filesize( $path );
            if ( is_numeric( $bytes ) ) return size_format( $bytes );
        }
    }
    $url = isset( $file['url'] ) ? $file['url'] : '';
    if ( $url ) {
        $local = mfb_local_path_from_url( $url );
        if ( $local && file_exists( $local ) ) {
            $bytes = @filesize( $local );
            if ( is_numeric( $bytes ) ) return size_format( $bytes );
        }
        $site_host = parse_url( home_url(), PHP_URL_HOST );
        $url_host  = parse_url( $url, PHP_URL_HOST );
        if ( $site_host && $url_host && $site_host === $url_host ) {
            $resp = wp_remote_head( $url, array( 'timeout' => 2, 'redirection' => 2, 'reject_unsafe_urls' => true ) );
            if ( ! is_wp_error( $resp ) ) {
                $len = wp_remote_retrieve_header( $resp, 'content-length' );
                if ( $len && is_numeric( $len ) ) return size_format( (int) $len );
            }
        }
    }
    return '';
}

function mfb_counted_link( $file_url, $attachment_id = 0 ){
    if ( $attachment_id ) {
        return esc_url( add_query_arg( array( 'mfb_download' => 1, 'id' => (int) $attachment_id ), home_url( '/' ) ) );
    }
    $u = base64_encode( $file_url );
    return esc_url( add_query_arg( array( 'mfb_download' => 1, 'u' => $u ), home_url( '/' ) ) );
}

function mfb_get_download_count( $file ){
    if ( ! empty( $file['id'] ) ) {
        return (int) get_post_meta( (int) $file['id'], 'mfb_downloads', true );
    }
    $url = isset( $file['url'] ) ? $file['url'] : '';
    if ( $url ) {
        $map = get_option( 'mfb_url_download_counts', array() );
        if ( is_array( $map ) ) {
            $key = md5( $url );
            return isset( $map[ $key ] ) ? (int) $map[ $key ] : 0;
        }
    }
    return 0;
}

function mfb_format_downloads_gr( $count ){
    $count = (int) $count;
    return $count . ' ' . ( $count === 1 ? 'λήψη' : 'λήψεις' );
}

/**
 * Enqueue a once-per-page inline script that refreshes counters via REST.
 */
function mfb_enqueue_live_script_once() {
    if ( defined( 'MFB_LIVE_SCRIPT_PRINTED' ) ) return;
    define( 'MFB_LIVE_SCRIPT_PRINTED', true );

    add_action( 'wp_footer', function () {
        $endpoint = esc_url_raw( rest_url( 'mfb/v1/counts' ) );
        ?>
<script>
document.addEventListener('DOMContentLoaded',function(){
  var nodes = document.querySelectorAll('.mfb-count[data-mfb-id], .mfb-count[data-mfb-key]');
  if(!nodes.length) return;
  var ids=[], keys=[], seenI={}, seenK={};
  nodes.forEach(function(n){
    var i = n.getAttribute('data-mfb-id');
    var k = n.getAttribute('data-mfb-key');
    if(i && !seenI[i]){ ids.push(i); seenI[i]=1; }
    if(k && !seenK[k]){ keys.push(k); seenK[k]=1; }
  });
  var u = new URL('<?php echo $endpoint; ?>');
  if(ids.length) u.searchParams.set('ids', ids.join(','));
  if(keys.length) u.searchParams.set('keys', keys.join(','));
  fetch(u.toString(), { credentials: 'same-origin' })
    .then(function(r){ return r.ok ? r.json() : null; })
    .then(function(data){
      if(!data) return;
      nodes.forEach(function(n){
        var txt = '';
        var i = n.getAttribute('data-mfb-id');
        var k = n.getAttribute('data-mfb-key');
        var c = 0;
        if(i && data.ids && (i in data.ids)) c = parseInt(data.ids[i]||0,10);
        else if(k && data.keys && (k in data.keys)) c = parseInt(data.keys[k]||0,10);
        txt = (c===1 ? '1 λήψη' : (c + ' λήψεις'));
        n.textContent = txt;
      });
    })
    .catch(function(){});
});
</script>
        <?php
    }, 20 );
}

/**
 * Ενιαίο modal προεπισκόπησης PDF (lightbox) και χειριστής κλικ.
 */
function mfb_enqueue_pdf_modal_once() {
    if ( defined( 'MFB_MODAL_PRINTED' ) ) return;
    define( 'MFB_MODAL_PRINTED', true );

    add_action( 'wp_footer', function () {
        ?>
<div class="mfb-modal" data-mfb-modal aria-hidden="true">
  <div class="mfb-modal-overlay"></div>
  <div class="mfb-modal-dialog" role="dialog" aria-modal="true" aria-label="Προεπισκόπηση PDF">
    <button type="button" class="mfb-modal-close" data-mfb-close aria-label="Κλείσιμο">×</button>
    <iframe data-mfb-frame src="" title="Προεπισκόπηση PDF" loading="lazy"></iframe>
  </div>
</div>
<script>
document.addEventListener('DOMContentLoaded',function(){
  var modal = document.querySelector('[data-mfb-modal]');
  if(!modal) return;
  var frame = modal.querySelector('[data-mfb-frame]');
  var overlay = modal.querySelector('.mfb-modal-overlay');
  var closeBtn = modal.querySelector('[data-mfb-close]');
  function closeModal(){
    modal.classList.remove('is-open');
    modal.setAttribute('aria-hidden','true');
    if(frame) frame.setAttribute('src','');
  }
  function openModal(url){
    if(!url) return;
    if(frame) frame.setAttribute('src', url);
    modal.classList.add('is-open');
    modal.removeAttribute('aria-hidden');
  }
  document.addEventListener('click', function(e){
    var btn = e.target.closest('[data-mfb-preview]');
    if(!btn) return;
    e.preventDefault();
    var url = btn.getAttribute('data-mfb-preview');
    openModal(url);
  });
  if(closeBtn) closeBtn.addEventListener('click', function(e){ e.preventDefault(); closeModal(); });
  if(overlay) overlay.addEventListener('click', closeModal);
  document.addEventListener('keydown', function(e){ if(e.key === 'Escape') closeModal(); });
});
</script>
        <?php
    }, 25 );
}

/**
 * Front-end render
 */
function mfb_render_callback( $attributes ) {
    $files     = isset( $attributes['files'] ) ? $attributes['files'] : array();
    $listStyle = ( isset( $attributes['listStyle'] ) && $attributes['listStyle'] === 'ol' ) ? 'ol' : 'ul';
    $showIcons = ! empty( $attributes['showIcons'] );
    $showSize  = array_key_exists( 'showSize',  $attributes ) ? (bool) $attributes['showSize']  : true;
    $showCount = array_key_exists( 'showCount', $attributes ) ? (bool) $attributes['showCount'] : true;
    $has_pdf   = false;

    if ( empty( $files ) || ! is_array( $files ) ) return '';

    // ensure live updater script is printed once
    if ( $showCount ) mfb_enqueue_live_script_once();

    $tag = $listStyle === 'ol' ? 'ol' : 'ul';
    $out = '<div class="mfb-wrapper"><' . $tag . ' class="mfb-list">';

    foreach ( $files as $file ) {
        $raw_url = $file['url'] ?? '';
        if ( ! $raw_url ) continue;

        $id     = isset( $file['id'] ) ? (int) $file['id'] : 0;
        $url    = esc_url( $raw_url );
        $title  = esc_html( $file['title'] ?? ( $file['filename'] ?? '' ) );

        // counted link
        $href = mfb_counted_link( $url, $id );

        // icon
        $ext  = mfb_ext_from( $file );
        $icon = '';
        if ( $showIcons ) {
            $icon = mfb_icon_badge_html( $ext );
        }

        // preview eye for PDF
        $preview_btn = '';
        if ( $ext === 'pdf' ) {
            $has_pdf = true;
            $preview_btn = '<button type="button" class="mfb-preview-btn" data-mfb-preview="' . esc_url( $url ) . '" title="Προεπισκόπηση" aria-label="Προεπισκόπηση PDF">👁</button>';
        }

        // meta line: size and count
        $meta_bits = array();

        if ( $showSize ) {
            $sz = mfb_get_file_size( $file );
            if ( $sz ) $meta_bits[] = esc_html( $sz );
        }

        if ( $showCount ) {
            $cnt        = mfb_get_download_count( $file );
            $cnt_label  = mfb_format_downloads_gr( $cnt );
            $count_span = $id
                ? '<span class="mfb-count" data-mfb-id="' . (int) $id . '">' . esc_html( $cnt_label ) . '</span>'
                : '<span class="mfb-count" data-mfb-key="' . esc_attr( md5( $url ) ) . '">' . esc_html( $cnt_label ) . '</span>';
            $meta_bits[] = $count_span;
        }

        $meta_html = '';
        if ( ! empty( $meta_bits ) ) {
            // join size and count with middot, keep count as HTML
            $rendered = array();
            foreach ( $meta_bits as $bit ) {
                $rendered[] = ( strpos( $bit, '<span' ) === 0 ) ? $bit : esc_html( $bit );
            }
            $meta_html = '<div class="mfb-size">(' . implode( ' &middot; ', $rendered ) . ')</div>';
        }

        // stacked text block
        $text  = '<div class="mfb-text">';
        $text .= '<div class="mfb-title-row">';
        $text .= '<a class="mfb-title mfb-link" href="' . $href . '" rel="noopener" download>' . $title . '</a>';
        $text .= $preview_btn;
        $text .= '</div>';
        $text .= $meta_html;
        $text .= '</div>';

        $out .= '<li class="mfb-item">' . $icon . $text . '</li>';
    }

    $out .= '</' . $tag . '></div>';

    if ( $has_pdf ) mfb_enqueue_pdf_modal_once();

    return $out;
}
