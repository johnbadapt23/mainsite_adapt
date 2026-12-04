<?php

// Includes
require('includes/_hooks.php');
require('includes/_setup.php');
require('includes/_head.php');
require('includes/_menu.php');
require('includes/_widgets.php');
require('includes/_shortcodes.php');
require('includes/_functions.php');
require('includes/_customisations.php');
// includes/_instagram.php archived: the Instagram class it defined was never
// instantiated anywhere in the live templates (templates/partials/_instagram.php
// which used it was likewise unused). Both moved to _archive/.


function cc_mime_types($mimes) {
$mimes['json'] = 'text/plain';
$mimes['svg'] = 'image/svg+xml';
return $mimes;
}

function yasglobal_exclude_post_types( $post_type ) {
  if ( $post_type == 'registration' || $post_type == 'resources' ) {
    return '__true';
  }
  return '__false';
}
add_filter( 'permalinks_customizer_exclude_post_type', 'yasglobal_exclude_post_types');

add_filter('upload_mimes', 'cc_mime_types');

// ACF Google Maps API key is set once via custom_acf_init() in includes/_customisations.php
// (this used to be duplicated here as my_acf_init(), registered a second time on acf/init).

// ACF Local JSON: field groups are version-controlled as one file per group
// in acf-json/ (named by group key), instead of living only in the DB. ACF
// reads this folder automatically once load_json points at it, and offers
// a "Sync available" action in Custom Fields whenever a group's DB copy and
// its JSON file differ -- nothing here overwrites the DB on its own.
function adapt_acf_json_save_point( $path ) {
	return get_stylesheet_directory() . '/acf-json';
}
add_filter( 'acf/settings/save_json', 'adapt_acf_json_save_point' );

function adapt_acf_json_load_point( $paths ) {
	unset( $paths[0] );
	$paths[] = get_stylesheet_directory() . '/acf-json';
	return $paths;
}
add_filter( 'acf/settings/load_json', 'adapt_acf_json_load_point' );

function adapt_admin_style() {
  wp_enqueue_style('admin-styles', get_template_directory_uri(). '/assets/css/admin.css');
}
add_action('admin_enqueue_scripts', 'adapt_admin_style');

/**
 * Join posts and postmeta tables
 *
 * Front-end search only. Without the is_admin() guard this LEFT JOIN against
 * the full postmeta table ran on every is_search() query — including the
 * wp-admin post list search box, media library search, and ACF/Select2 AJAX
 * lookups — which is what was making wp-admin search slow. The front-end
 * "search post meta too" behavior is unchanged.
 *
 * http://codex.wordpress.org/Plugin_API/Filter_Reference/posts_join
 */
function cf_search_join( $join, $query ) {
    global $wpdb;

    if ( ! is_admin() && $query->is_search() && $query->is_main_query() ) {
        $join .=' LEFT JOIN '.$wpdb->postmeta. ' ON '. $wpdb->posts . '.ID = ' . $wpdb->postmeta . '.post_id ';
    }

    return $join;
}
add_filter('posts_join', 'cf_search_join', 10, 2 );

/**
 * Modify the search query with posts_where
 *
 * http://codex.wordpress.org/Plugin_API/Filter_Reference/posts_where
 */
function cf_search_where( $where, $query ) {
    global $wpdb;

    if ( ! is_admin() && $query->is_search() && $query->is_main_query() ) {
        $where = preg_replace(
            "/\(\s*".$wpdb->posts.".post_title\s+LIKE\s*(\'[^\']+\')\s*\)/",
            "(".$wpdb->posts.".post_title LIKE $1) OR (".$wpdb->postmeta.".meta_value LIKE $1)", $where );
    }

    return $where;
}
add_filter( 'posts_where', 'cf_search_where', 10, 2 );

/**
 * Prevent duplicates
 *
 * http://codex.wordpress.org/Plugin_API/Filter_Reference/posts_distinct
 */
function cf_search_distinct( $where, $query ) {
    global $wpdb;

    if ( ! is_admin() && $query->is_search() && $query->is_main_query() ) {
        return "DISTINCT";
    }

    return $where;
}
add_filter( 'posts_distinct', 'cf_search_distinct', 10, 2 );

// Don't show duplicate posts in loops
add_filter('post_link', 'track_displayed_posts');
add_action('pre_get_posts','remove_already_displayed_posts');

$displayed_posts = [];

function track_displayed_posts($url) {
  global $displayed_posts;
  $displayed_posts[] = get_the_ID();
  return $url; // don't mess with the url
}

function remove_already_displayed_posts($query) {
 // Only applies to the front-end "avoid duplicate posts in a loop" use case.
 // Without this guard it ran on every WP_Query anywhere, including wp-admin
 // list tables, media queries, and ACF/Select2 AJAX lookups.
 if ( is_admin() || ! $query->is_main_query() ) {
     return;
 }

 global $displayed_posts;
 $query->set('post__not_in', $displayed_posts);
}

/*
 * Set post views count using post meta
 */
function setPostViews($postID) {
    $countKey = 'post_views_count';
    $count = get_post_meta($postID, $countKey, true);
    if($count==''){
        $count = 0;
        delete_post_meta($postID, $countKey);
        add_post_meta($postID, $countKey, '0');
    }else{
        $count++;
        update_post_meta($postID, $countKey, $count);
    }
}

 //To keep the count accurate, lets get rid of prefetching
remove_action( 'wp_head', 'adjacent_posts_rel_link_wp_head', 10, 0);

function wpb_track_post_views ($post_id) {
    if ( !is_single() ) return;
    if ( empty ( $post_id) ) {
        global $post;
        $post_id = $post->ID;
    }
    setPostViews($post_id);
}
add_action( 'wp_head', 'wpb_track_post_views');

// BUGFIX 2026-11-13: expose the post_views_count meta (already tracked
// above via wpb_track_post_views) as a sortable "Views" column on the
// Posts list in wp-admin -- previously the only way to see it was
// opening each post and enabling the Custom Fields panel.
function adapt_add_views_column( $columns ) {
    $columns['post_views_count'] = 'Views';
    return $columns;
}
add_filter( 'manage_post_posts_columns', 'adapt_add_views_column' );

function adapt_render_views_column( $column, $post_id ) {
    if ( $column === 'post_views_count' ) {
        $views = get_post_meta( $post_id, 'post_views_count', true );
        echo esc_html( $views !== '' ? number_format_i18n( (int) $views ) : '0' );
    }
}
add_action( 'manage_post_posts_custom_column', 'adapt_render_views_column', 10, 2 );

function adapt_sortable_views_column( $columns ) {
    $columns['post_views_count'] = 'post_views_count';
    return $columns;
}
add_filter( 'manage_edit-post_sortable_columns', 'adapt_sortable_views_column' );

function adapt_views_column_orderby( $query ) {
    if ( ! is_admin() || ! $query->is_main_query() ) {
        return;
    }
    if ( $query->get( 'orderby' ) === 'post_views_count' ) {
        $query->set( 'meta_key', 'post_views_count' );
        $query->set( 'orderby', 'meta_value_num' );
    }
}
add_action( 'pre_get_posts', 'adapt_views_column_orderby' );

// password protected posts
function gettext_pp( $translation, $text ) {
    if ( $text == 'There is no excerpt because this is a protected post.' ) {
        $post = get_post();
        $translation = $post->post_excerpt;
    }
    return $translation;
}
add_filter( 'gettext', 'gettext_pp', 10, 2 );

function protect_my_privates($text){
  $text="For ADAPT's Research and Advisory Clients Only: %s";
  return $text;
}
add_filter('private_title_format','protect_my_privates');
add_filter('protected_title_format', 'protect_my_privates');

add_action('template_redirect', function() {
    if ( is_singular() ) { // Any single post/page/custom post type
        global $post;

        if ( post_password_required( $post ) ) {
            // Optionally, add a custom message above the form
            echo '<p style="font-weight:bold;">For ADAPT\'s Research and Advisory Clients Only</p>';
            // Show the password form
            echo get_the_password_form();
            exit; // Stop template from rendering until password entered
        }
    }
});


// Lottie player is a ~150-200KB third-party bundle (lottie-player +
// lottie-interactivity, loaded from unpkg) that was previously enqueued on
// every single page regardless of whether that page actually used it -- the
// same waste GSAP/ScrollTrigger had before it was scoped below. Unlike GSAP
// though, every component that renders a <lottie-player> is dispatched
// through an ACF flexible-content field (a different field name and set of
// layouts per template), so a static template whitelist isn't enough on its
// own -- we also need to know whether the *current page's* content actually
// includes one of those layouts.
//
// This only checks whether the layout is present, not whether its own
// animation sub-field is filled in (a couple of these layouts fall back to a
// static image when the animation field is left empty). Loading lottie
// unnecessarily in that rare case is a much smaller cost than risking a
// false negative that silently drops a real animation on a live page.
function adapt_page_needs_lottie() {
    // template-home.php's loading-screen <lottie-player> is NOT handled
    // here: it's gated by its own ADAPT_HOME_LOADING_LOTTIE constant,
    // defined inside the template itself (before get_header()) so it can
    // be flipped there directly -- but this function runs on
    // wp_enqueue_scripts, which fires before the template's own body (and
    // that define()) ever executes, so the constant isn't readable yet at
    // this point. It's enqueued separately instead, on wp_footer, once the
    // constant is actually known -- see adapt_enqueue_home_loading_lottie()
    // below.
    //
    // IMPORTANT: this runs on wp_enqueue_scripts, i.e. BEFORE the page
    // template's own body/loop executes -- and every field below
    // ('content_blocks' or 'content') is the SAME field each of these
    // templates' own body loops later iterate via
    // have_rows($field)/the_row() to actually render the page. This used
    // to call have_rows()/the_row() here too and return early (`return
    // true` mid-loop) the instant it found a matching row, without
    // exhausting or resetting ACF's internal cursor for that field/post --
    // desyncing it before the real render loop ran, which then started
    // mid-way and could silently skip rows (see the near-identical bug
    // this caused in adapt_page_needs_hubspot_forms_embed(), which dropped
    // an entire flexible-content section from a live page). get_field()
    // returns the raw row array and never touches that shared loop state,
    // so it can't have this side effect.
    $field_by_template = array(
        'templates/template-flexible.php'      => array( 'content_blocks', array( 'introduction_with_animation', 'values_full_screen_blocks' ) ),
        'templates/template-home.php'          => array( 'content_blocks', array( 'introduction_with_animation', 'values_full_screen_blocks' ) ),
        'templates/template-gtm.php'           => array( 'content', array( 'stats_card' ) ),
        'templates/template-market-buyer.php'  => array( 'content_blocks', array( 'two_column_animation_and_icons' ) ),
        'templates/template-services.php'      => array( 'content_blocks', array( 'two_column_animation_and_icons' ) ),
        'templates/template-thank-you-new.php' => array( 'content_blocks', array( 'thank_you_introduction' ) ),
    );

    foreach ( $field_by_template as $template => $config ) {
        if ( ! is_page_template( $template ) ) {
            continue;
        }
        [ $field_name, $layouts ] = $config;
        $rows = get_field( $field_name );
        if ( ! is_array( $rows ) ) {
            return false;
        }
        foreach ( $rows as $row ) {
            if ( isset( $row['acf_fc_layout'] ) && in_array( $row['acf_fc_layout'], $layouts, true ) ) {
                return true;
            }
        }
        return false;
    }

    return false;
}

// GSAP/ScrollTrigger are only actually used by main.js's fixed-scroller /
// sticky-slider-cards animations, which only these 8 templates can ever
// render (each get_template_part() call for those ACF flexible-content
// layouts is hardcoded inside these specific templates' dispatch code --
// confirmed no other template references them). Pulled out of
// my_enqueue_scripts() into its own function so header.php's preconnect
// hint (cdnjs.cloudflare.com) can check the same condition instead of
// preconnecting to an origin most pages never actually contact.
function adapt_page_needs_gsap() {
    return is_page_template( array(
        'templates/template-benchmarking.php',
        'templates/template-comparison.php',
        'templates/template-customer-events.php',
        'templates/template-ecosystem-advisors.php',
        'templates/template-ecosystem-consulting.php',
        'templates/template-edge-consulting.php',
        'templates/template-evr.php',
        'templates/template-partnered-research.php',
    ) );
}

// The speaker/advisor "Submit an Enquiry" popups (_speaker-module.php,
// _advisor-module.php, both dispatched from the 'speaker_module' ACF
// layout) embed HubSpot forms via <div class="hs-form-html"> -- see
// adapt_page_needs_hubspot_forms_embed() below for the loader script this
// gates.
//
// IMPORTANT: this runs on wp_enqueue_scripts, i.e. BEFORE the page
// template's own body/loop executes. It deliberately uses get_field()
// (returns the raw array of rows) instead of have_rows()/the_row() --
// those maintain ACF's internal per-field loop cursor, and this function
// used to call them and return early (via `return true` mid-loop) the
// moment it found a matching row, without exhausting or resetting that
// cursor. Since it checks the SAME 'content' field the page templates
// below loop over later via their own have_rows('content')/the_row() to
// actually render the page, that left the cursor desynced by the time the
// real render loop ran -- causing it to start mid-way and skip the
// speaker_module row entirely, silently dropping the whole section from
// the page. get_field() never touches that shared loop state, so it can't
// have this side effect.
function adapt_page_needs_hubspot_forms_embed() {
    $field_by_template = array(
        'templates/template-customer-events.php'    => array( 'content', array( 'speaker_module' ) ),
        'templates/template-ecosystem-advisors.php'  => array( 'content', array( 'speaker_module' ) ),
    );

    foreach ( $field_by_template as $template => $config ) {
        if ( ! is_page_template( $template ) ) {
            continue;
        }
        [ $field_name, $layouts ] = $config;
        $rows = get_field( $field_name );
        if ( ! is_array( $rows ) ) {
            return false;
        }
        foreach ( $rows as $row ) {
            if ( isset( $row['acf_fc_layout'] ) && in_array( $row['acf_fc_layout'], $layouts, true ) ) {
                return true;
            }
        }
        return false;
    }

    return false;
}

function my_enqueue_scripts() {
    // filemtime() needs a filesystem path, not the public URL. Passing
    // get_template_directory_uri() here silently failed (filemtime() can't
    // stat a remote http:// URL), so $ver was always false and WP fell back
    // to the generic WP-core version string as the cache-busting query arg --
    // meaning CSS/JS changes never busted browser/proxy caches after a
    // deploy. get_template_directory() (filesystem path) fixes that; the
    // enqueued src URL is unchanged.
    // Footer CSS split (promoted to default 2026-09-02, was ?dev=true-gated
    // -- see SESSION-HANDOFF.md #70/#9). partials/_footer.scss is
    // structurally guaranteed to never be above-the-fold (the footer is
    // always the last thing WordPress renders), so its compiled CSS is
    // deferred with no visual risk -- verified rule-for-rule against the
    // old single-bundle main.min.css before this was gated, then confirmed
    // on staging under the gate before promoting (main-nofooter.min.css +
    // footer.min.css together resolve to the exact same selector/property/
    // value set the old main.min.css did; see source/scss/main-nofooter.scss
    // and source/scss/footer-only.scss for the build side). main.min.css
    // itself is still built by build:styles (kept for a rollback path) but
    // is no longer enqueued anywhere.
    wp_enqueue_style(
        'main-styles',
        get_template_directory_uri(). '/assets/css/main-nofooter.min.css',
        [],
        filemtime(get_template_directory(). '/assets/css/main-nofooter.min.css')
    );
    wp_enqueue_style(
        'footer-styles',
        get_template_directory_uri(). '/assets/css/footer.min.css',
        [ 'main-styles' ],
        filemtime(get_template_directory(). '/assets/css/footer.min.css')
    );
    // Template CSS split (S103): main-nofooter.min.css used to bundle every
    // page template's CSS into one file, so every page paid for every other
    // page's styles. _services.scss (48KB source) is the first file moved
    // out of that bundle into its own template-scoped stylesheet -- verified
    // via a full selector-set diff (compiled main-nofooter.min.css minus
    // this file, plus this file's own compiled output, produces exactly the
    // same selector set the old single bundle did -- zero dropped, zero
    // added) before this was enqueued.
    // S104 correction: template-market-buyer.php's own ACF flexible-content
    // field reuses the exact same templates/services-components/* partials
    // as template-services.php (_introduction, _two-column-image-text,
    // _three-column-icon-text, _services-cards, _two-column-switcher,
    // _background-stats, _services-accordion, _two-column-animation --
    // confirmed via grep, these are the only two templates that reference
    // that directory at all). No live market-buyer page currently has one
    // of those layout blocks enabled, so nothing was actually broken, but
    // enqueueing on template-services.php alone meant a content editor
    // enabling one of those blocks on the market-buyer page would silently
    // ship unstyled markup with no code change to flag it. Loading this
    // stylesheet on both templates costs the market-buyer page nothing it
    // doesn't already need if it ever uses one of the shared layouts, and
    // costs it nothing extra otherwise beyond one small cached file.
    if ( is_page_template( array( 'template-services.php', 'template-market-buyer.php' ) ) ) {
        wp_enqueue_style(
            'template-services-styles',
            get_template_directory_uri(). '/assets/css/template-services.min.css',
            [ 'main-styles' ],
            filemtime(get_template_directory(). '/assets/css/template-services.min.css')
        );
    }
    // Loading ~2 CDN scripts on the 60+ templates that never touch GSAP was
    // pure waste -- see adapt_page_needs_gsap().
    if ( adapt_page_needs_gsap() ) {
        wp_enqueue_script('gsap-js', 'https://cdnjs.cloudflare.com/ajax/libs/gsap/3.15.0/gsap.min.js', array(), null, true);
        wp_enqueue_script('scrolltrigger-js', 'https://cdnjs.cloudflare.com/ajax/libs/gsap/3.15.0/ScrollTrigger.min.js', array(), null, true);
        // ScrollMagic + its GSAP plugin (main.js's fixed-scroller /
        // sticky-slider-cards animations) -- split out of main.min.js into
        // its own bundle 2026-09-15, same reasoning as the gsap-js/
        // scrolltrigger-js gating just above: it was previously baked into
        // every page's main.min.js unconditionally even though only these
        // 8 templates ever use it, spamming "TweenLite or TweenMax could
        // not be found" to the console on every other page (harmless --
        // main.js's own usage is guarded behind element-presence checks --
        // but pure dead weight). See
        // source/gulp/tasks/build/scripts-scrollmagic.js for the build
        // side. Explicit gsap-js/scrolltrigger-js dependency guarantees
        // load order ahead of main-js's own TweenLite/TimelineMax/
        // ScrollMagic usage below.
        wp_enqueue_script(
            'scrollmagic-js',
            get_template_directory_uri() . '/assets/js/scrollmagic.min.js',
            array( 'gsap-js', 'scrolltrigger-js' ),
            filemtime(get_template_directory(). '/assets/js/scrollmagic.min.js'),
            true
        );
    }

    // Previously loaded as raw <script> tags in header.php ahead of wp_head().
    // Moved into the enqueue system and pinned to the exact version "@latest"
    // was resolving to at time of writing, so behavior today is unchanged but
    // the site no longer silently picks up a new, unreviewed release the next
    // time unpkg's @latest alias moves. Now also scoped to only the pages
    // that actually render a <lottie-player> -- see adapt_page_needs_lottie().
    if ( adapt_page_needs_lottie() ) {
        wp_enqueue_script('lottie-player', 'https://unpkg.com/@lottiefiles/lottie-player@2.0.12/dist/lottie-player.js', array(), '2.0.12', false);
        wp_enqueue_script('lottie-interactivity', 'https://unpkg.com/@lottiefiles/lottie-interactivity@1.6.2/dist/lottie-interactivity.min.js', array(), '1.6.2', false);
    }

    // Was previously duplicated as a raw <script src="js.hsforms.net/...">
    // tag inside each speaker/advisor's ACF embed HTML (once per bio card,
    // so up to 12x per page) -- centralised here so it only loads once.
    // The script itself finds every .hs-form-html div on the page (including
    // ones added later, e.g. when a popup opens) and renders a form into it.
    if ( adapt_page_needs_hubspot_forms_embed() ) {
        wp_enqueue_script('hubspot-forms-embed', 'https://js.hsforms.net/forms/embed/developer/8336221.js', array(), null, true);
    }


    // Prefills hidden UTM fields on embedded HubSpot forms (.hs-form-html)
    // from the current page's query string, and hides the row once filled.
    // No-op on pages without a HubSpot form embed, so safe to load site-wide.
    wp_enqueue_script(
        'utm-form-fields',
        get_template_directory_uri() . '/assets/js/utm-form-fields.js',
        array(),
        filemtime(get_template_directory(). '/assets/js/utm-form-fields.js'),
        true
    );

    // main-js's own ScrollMagic usage is guarded behind element-presence
    // checks at runtime (see source/js/main.js), so it's safe to enqueue
    // main-js on every page regardless -- but on the pages where that code
    // DOES run, it needs scrollmagic-js (and transitively gsap-js/
    // scrolltrigger-js) to already be loaded. Declaring it as a dependency
    // here (rather than relying on enqueue-call order, as before
    // 2026-09-15's ScrollMagic bundle split) guarantees that ordering.
    $main_js_deps = array( 'jquery' );
    if ( adapt_page_needs_gsap() ) {
        $main_js_deps[] = 'scrollmagic-js';
    }
    wp_enqueue_script(
        'main-js',
        get_template_directory_uri() . '/assets/js/main.min.js',
        $main_js_deps,
        filemtime(get_template_directory(). '/assets/js/main.min.js'),
        true
    );

    // Localize the script with AJAX URL. The nonce is checked by the
    // filter_speakers / filter_partners / edge_filter_partners AJAX
    // handlers in functions.php (check_ajax_referer) -- all 3 read-only
    // filter endpoints, but WordPress's own recommended practice for
    // every AJAX handler regardless.
    wp_localize_script('main-js', 'ajaxobject', array(
        'ajaxurl' => admin_url('admin-ajax.php'),
        'nonce'   => wp_create_nonce('adapt_filter_nonce'),
    ));
}
add_action('wp_enqueue_scripts', 'my_enqueue_scripts');

// Companion to the ADAPT_HOME_LOADING_LOTTIE note in adapt_page_needs_lottie()
// above: template-home.php's loading-screen <lottie-player> is gated by that
// constant, which the template only defines right before get_header() --
// too late for wp_enqueue_scripts (my_enqueue_scripts() above), which has
// already run by then. Hooked to wp_footer instead, at a priority ahead of
// core's own wp_print_footer_scripts (priority 20), so by the time this
// runs the whole template body -- including that define() -- has already
// executed, and the scripts (loaded in the footer, hence `true`) still get
// printed before the page finishes. wp_script_is(...,'enqueued') guards
// against double-enqueuing in the (unlikely) case this page also has a
// content_blocks row that already triggered my_enqueue_scripts()'s own
// adapt_page_needs_lottie() check.
function adapt_enqueue_home_loading_lottie() {
    if ( ! defined( 'ADAPT_HOME_LOADING_LOTTIE' ) || ! ADAPT_HOME_LOADING_LOTTIE ) {
        return;
    }
    if ( ! wp_script_is( 'lottie-player', 'enqueued' ) ) {
        wp_enqueue_script('lottie-player', 'https://unpkg.com/@lottiefiles/lottie-player@2.0.12/dist/lottie-player.js', array(), '2.0.12', true);
    }
    if ( ! wp_script_is( 'lottie-interactivity', 'enqueued' ) ) {
        wp_enqueue_script('lottie-interactivity', 'https://unpkg.com/@lottiefiles/lottie-interactivity@1.6.2/dist/lottie-interactivity.min.js', array(), '1.6.2', true);
    }
}
add_action('wp_footer', 'adapt_enqueue_home_loading_lottie', 1);

// WP-PageNavi's stylesheet (registered handle 'wp-pagenavi' -- WP's
// style_loader_tag filter is passed the raw handle, NOT the "{handle}-css"
// id WordPress auto-generates for the <link> tag, which is what actually
// shows up in the DOM/devtools) is enqueued by the plugin itself on every
// page, but pagination only actually renders on a handful of listing
// templates (template-insights.php, template-news.php, etc. -- anywhere
// wp_pagenavi() is called). On every other page (including the homepage)
// it was flagged by Lighthouse as a render-blocking request for a
// stylesheet nothing on the page uses. Rather than track down and dequeue
// it per-template (it's also pulled in by a few shared partials used
// across different top-level templates), this defers it everywhere via
// the standard preload+onload swap -- on the pages that DO use it, the
// pagination controls are below the initial viewport, so a few
// milliseconds of async load has no visible effect; on every other page
// it simply stops blocking render. The <noscript> tag preserves the
// original enqueued tag as a fallback with JS disabled.
function adapt_defer_pagenavi_css( $html, $handle ) {
    if ( 'wp-pagenavi' !== $handle ) {
        return $html;
    }
    // Matches rel="stylesheet" or rel='stylesheet' (WP's own output uses
    // single quotes) without reusing the captured quote character in the
    // replacement -- reusing it would break if $html happens to use single
    // quotes, since the replacement's own onload JS string also needs a
    // quote character.
    $preload = preg_replace(
        '/rel=([\'"])stylesheet\1/',
        'rel="preload" as="style" nonce="' . esc_attr( adapt_csp_nonce() ) . '"',
        $html,
        1
    );
    if ( null === $preload || $preload === $html ) {
        return $html;
    }
    return $preload . '<noscript>' . $html . '</noscript>';
}
add_filter( 'style_loader_tag', 'adapt_defer_pagenavi_css', 10, 2 );

// Same preload+onload deferred-load technique as adapt_defer_pagenavi_css()
// above, applied to the 'footer-styles' handle registered in
// my_enqueue_scripts() -- see the comment there and SESSION-HANDOFF.md
// #70/#9.
function adapt_defer_footer_css( $html, $handle ) {
    if ( 'footer-styles' !== $handle ) {
        return $html;
    }
    $preload = preg_replace(
        '/rel=([\'"])stylesheet\1/',
        'rel="preload" as="style" nonce="' . esc_attr( adapt_csp_nonce() ) . '"',
        $html,
        1
    );
    if ( null === $preload || $preload === $html ) {
        return $html;
    }
    return $preload . '<noscript>' . $html . '</noscript>';
}
add_filter( 'style_loader_tag', 'adapt_defer_footer_css', 10, 2 );

// Same preload+onload deferred-load technique again (S107), applied to the
// Cookie Notice plugin's stylesheet (registered handle
// 'cookie-notice-front' -- confirmed live via the rendered <link
// id="cookie-notice-front-css">). This one wasn't caught by Lighthouse the
// way wp-pagenavi was; found it during a general render-blocking-request
// audit -- it's a small (5.8KB) stylesheet for a cookie-consent banner
// that isn't part of the page's actual layout: the banner is a
// fixed-position overlay the plugin's own JS shows after page load
// regardless, not server-rendered content sitting in the initial flow, so
// there's nothing for its CSS arriving a few milliseconds late to visibly
// disrupt. Deliberately NOT doing the same for Download Monitor's
// 'dlm-frontend' stylesheet (26.9KB) even though it looked like an
// equally easy target: unlike pagenavi/footer/this cookie banner, its
// position on a page isn't structurally fixed -- a content editor can
// place a "download" block anywhere in a page's ACF flexible content,
// including first, and there's no reliable way to confirm today that no
// current or future page ever does that. Deferring it could cause a real
// visible flash on whichever page eventually does, with no code change to
// flag it -- exactly the failure mode this technique should never risk,
// so it's left alone.
function adapt_defer_cookie_notice_css( $html, $handle ) {
    if ( 'cookie-notice-front' !== $handle ) {
        return $html;
    }
    $preload = preg_replace(
        '/rel=([\'"])stylesheet\1/',
        'rel="preload" as="style" nonce="' . esc_attr( adapt_csp_nonce() ) . '"',
        $html,
        1
    );
    if ( null === $preload || $preload === $html ) {
        return $html;
    }
    return $preload . '<noscript>' . $html . '</noscript>';
}
add_filter( 'style_loader_tag', 'adapt_defer_cookie_notice_css', 10, 2 );

// The Cookie Compliance plugin (cookie-compliance.co) shows its consent
// banner (#cookie-notice) on every page by its own design, including
// wp-login.php -- confirmed live, nothing in this theme enqueues or
// renders it there. There's no tracking/marketing content on the login
// screen to consent to, so hide it there specifically: dequeue its CSS
// (no point loading a stylesheet for an element we're about to hide) and
// hide the banner itself with a small inline style scoped to login_head,
// which only prints on wp-login.php. Doesn't touch the plugin itself or
// its front-end behaviour anywhere else on the site.
add_action( 'login_enqueue_scripts', 'adapt_hide_cookie_notice_on_login' );
function adapt_hide_cookie_notice_on_login() {
    wp_dequeue_style( 'cookie-notice-front' );
    echo '<style>#cookie-notice { display: none !important; }</style>';
}

// WordPress core enqueues wp-block-library CSS (~18KB, render-blocking) on
// every single page regardless of whether Gutenberg block markup is actually
// present. This theme's pages are built entirely through ACF flexible
// content (get_template_part() dispatch, no the_content() call at all on
// any of them) -- only templates/template-default.php and
// templates/template-register.php call the_content(), so those are the only
// two places block CSS could ever matter. Rather than assuming zero posts
// anywhere use the block editor, this checks has_blocks() per-page and only
// dequeues when there's actually nothing to style, so a post that *does*
// contain block markup keeps working exactly as before.
function adapt_maybe_dequeue_block_library_css() {
    if ( is_singular() && has_blocks( get_post() ) ) {
        return;
    }
    wp_dequeue_style( 'wp-block-library' );
    wp_dequeue_style( 'wp-block-library-theme' );
    wp_dequeue_style( 'classic-theme-styles' );
    wp_dequeue_style( 'global-styles' );
}
add_action( 'wp_enqueue_scripts', 'adapt_maybe_dequeue_block_library_css', 100 );

// Imagify's "Next-Gen format" delivery (Settings > Imagify > Optimization)
// works by rewriting <img> tags into <picture> elements with a WebP
// <source> -- it never touches raw attribute values like <video poster="">,
// even though Imagify still generates the matching sibling .webp file on
// disk right next to the original (e.g. photo.jpg.webp). The video-poster
// markup across this theme (introduction block, video blocks, thank-you
// banner) prints $image['url'] straight into poster="", so those posters
// were silently stuck serving the full JPG/PNG. This checks for that
// already-generated .webp sibling on disk and points the poster at it when
// present, falling back to the original URL untouched for any image
// Imagify hasn't processed yet (or if Imagify/WebP generation is ever
// switched off) -- so this can never point at a file that doesn't exist.
function adapt_webp_poster_url( $url ) {
    if ( empty( $url ) ) {
        return $url;
    }
    $upload_dir = wp_get_upload_dir();
    if ( ! str_starts_with( $url, $upload_dir['baseurl'] ) ) {
        return $url;
    }
    $webp_path = str_replace( $upload_dir['baseurl'], $upload_dir['basedir'], $url ) . '.webp';
    if ( file_exists( $webp_path ) ) {
        return $url . '.webp';
    }
    return $url;
}

// Sitewide float->flexbox modernization pass: the ?dev=true/dev=false gate
// and its `dev-float-refactor` body class have been removed entirely
// (2026-09-14). The gated rules in source/scss/sections/_dev-float-
// refactor.scss were merged permanently into the real per-template SCSS
// files after a full pixel-parity verification pass (SESSION-HANDOFF.md
// §10 onward, closed out §28/§29/§37/§38, final merge+verification §40) --
// see §40 for the merge mechanics and the computed-style cascade
// verification that confirmed no visual regressions. There is no more
// toggle: the modernized flexbox rules are just the CSS now.

// Shared helpers for the 3 AJAX filter callbacks below (speakers,
// partners, edge partners). Their query-building and HTML render loops
// differ enough (different taxonomies/post types/ACF fields, and
// edge_filter_partners_callback even has a structurally different CTA
// button than filter_partners_callback) that merging them into one
// parameterized function isn't worth the regression risk -- but the
// request-param setup and the pagination markup were byte-for-byte
// identical across all 3, so those are pulled out here instead.

/**
 * Pulls the paged/expertise/posts-per-page/offset params every one of
 * the 3 AJAX filter callbacks reads off $_POST the same way.
 */
function adapt_get_ajax_filter_request_params() {
    $paged = intval( $_POST['paged'] ?? 1 );
    $expertise_slugs = array_map( 'sanitize_text_field', $_POST['expertise'] ?? array() );
    $posts_per_page = 12; // Number of posts per page
    $offset = ($paged - 1) * $posts_per_page;

    return array( $paged, $expertise_slugs, $posts_per_page, $offset );
}

/**
 * Renders the "pagination" fragment of the AJAX filter responses --
 * identical markup in all 3 callbacks, just driven by whichever
 * WP_Query ran.
 */
function adapt_render_ajax_filter_pagination( $query, $paged ) {
    ob_start();
    ?>
    <div class="container">
        <div class="wp-pagenavi" role="navigation">
        <?php
        echo paginate_links(array(
            'total' => $query->max_num_pages,
            'current' => $paged,
            'format' => '?paged=%#%',
            'prev_text' => __('Previous'),
            'next_text' => __('Next'),
        ));
        ?>
        </div>
    </div>
    <?php
    return ob_get_clean();
}

/**
 * Resolve 'expertise' taxonomy term slugs to their term_id, dynamically,
 * per-environment.
 *
 * FIX 2026-09-03 (round 23): term_id is a database auto-increment value
 * assigned per-site -- it is NOT guaranteed to be the same number on
 * staging and production even for the "same" term (adapt-analysts here
 * was 15788 on staging; production's own copy of this term will very
 * likely have a different ID). A hardcoded array of term_id literals
 * would silently stop matching real posts the moment this code runs
 * against any other environment. Slugs, unlike numeric IDs, are the
 * actual content the taxonomy is queried by lookup -- get_term_by()
 * resolves whichever ID that slug happens to have on THIS environment
 * at request time. Static within a single request (WP already caches
 * term lookups internally), so this costs nothing extra to call more
 * than once.
 *
 * @param array $slugs Taxonomy term slugs (expertise taxonomy).
 * @return array Resolved term_id values (invalid/missing slugs are
 *               skipped, not zero-filled, so a bad slug can't produce a
 *               false-positive tax_query match against term_id 0).
 */
function adapt_get_expertise_term_ids( array $slugs ) {
    $term_ids = array();
    foreach ( $slugs as $slug ) {
        $term = get_term_by( 'slug', $slug, 'expertise' );
        if ( $term instanceof WP_Term ) {
            $term_ids[] = $term->term_id;
        }
    }
    return $term_ids;
}

/**
 * FIX 2026-11-19 (promoted speakers across pages): originally this reordered
 * whichever ONE page of posts the caller's own paginated WP_Query happened
 * to return. Live-verified broken on /analyst-presentations/: a promoted
 * pick ("Jim Berry") whose normal sort position put him on page 4 of this
 * module's results never got pulled forward onto page 1 -- reordering
 * within a single already-paginated page can't do that, by definition.
 * Replaced by three small ID-level helpers below
 * (adapt_get_ordered_post_ids / adapt_pin_promoted_ids / adapt_query_posts_page)
 * that reorder the FULL matching set first and then re-paginate from that,
 * so a promoted pick actually lands on page 1 regardless of where it would
 * otherwise sort.
 */

/**
 * Runs $args (the same tax_query/orderby a caller already built for its own
 * paginated WP_Query) with pagination stripped out, to get every matching
 * post ID in full query order -- the "whole list" that pinning and
 * re-pagination below both need.
 *
 * @param array $args WP_Query args (post_type, tax_query, orderby, etc).
 * @return int[] All matching post IDs, in this query's normal order.
 */
function adapt_get_ordered_post_ids( array $args ) {
    unset( $args['posts_per_page'], $args['offset'], $args['paged'], $args['fields'] );
    $args['fields']          = 'ids';
    $args['posts_per_page']  = -1;
    $query = new WP_Query( $args );
    return array_map( 'intval', $query->posts );
}

/**
 * Pins admin-picked "Promoted" post IDs to the front of a full ordered ID
 * list. A promoted ID that isn't in $ids at all (e.g. an admin picked a
 * speaker who isn't tagged with any of this module's selected Expertise
 * terms) is silently skipped rather than forced in -- this is what keeps
 * promotion scoped to "as long as they belong to the selected available
 * filters" without needing to validate the ACF field's picks anywhere else.
 *
 * @param int[] $ids          Full ordered list of matching post IDs (adapt_get_ordered_post_ids()).
 * @param array $promoted_ids Post IDs from a 'promoted_speakers'-style ACF field, in pick order.
 * @return int[] $ids, reordered: promoted IDs first (in pick order), then the rest in their original order.
 */
function adapt_pin_promoted_ids( array $ids, array $promoted_ids ) {
    if ( empty( $promoted_ids ) || empty( $ids ) ) {
        return $ids;
    }

    $ids          = array_map( 'intval', $ids );
    $promoted_ids = array_map( 'intval', $promoted_ids );
    $id_lookup    = array_flip( $ids ); // id => original position, for O(1) presence checks.

    $pinned = array();
    foreach ( $promoted_ids as $id ) {
        if ( isset( $id_lookup[ $id ] ) ) {
            $pinned[] = $id;
        }
    }

    if ( empty( $pinned ) ) {
        // None of the promoted picks are actually in this list -- nothing to reorder.
        return $ids;
    }

    $pinned_lookup = array_flip( $pinned );
    $rest          = array_values( array_filter( $ids, function ( $id ) use ( $pinned_lookup ) {
        return ! isset( $pinned_lookup[ $id ] );
    } ) );

    return array_merge( $pinned, $rest );
}

/**
 * Builds a WP_Query for exactly one page of an already-ordered (and
 * possibly promotion-reordered) ID list, with pagination metadata
 * (found_posts/max_num_pages) overridden to reflect the FULL list rather
 * than just this page's post__in slice -- a post__in query otherwise
 * computes those from the slice alone, which would silently break
 * wp_pagenavi()/paginate_links() (e.g. always showing "page 1 of 1").
 *
 * @param int[]  $ordered_ids    Full ordered (and/or promotion-pinned) list of matching post IDs.
 * @param int    $posts_per_page Posts per page.
 * @param int    $offset         Offset into $ordered_ids for the current page.
 * @param string $post_type      Post type to query (must match $ordered_ids' own post type).
 * @return WP_Query
 */
function adapt_query_posts_page( array $ordered_ids, $posts_per_page, $offset, $post_type ) {
    $total    = count( $ordered_ids );
    $page_ids = array_slice( $ordered_ids, $offset, $posts_per_page );

    $query = new WP_Query( array(
        'post_type'           => $post_type,
        // array(0) is a deliberately-unmatchable ID: an empty post__in is
        // ignored by WP_Query (no restriction at all), which would return
        // unrelated posts instead of "no results" once $offset runs past
        // the end of $ordered_ids.
        'post__in'            => ! empty( $page_ids ) ? $page_ids : array( 0 ),
        'orderby'             => 'post__in',
        'posts_per_page'      => $posts_per_page > 0 ? $posts_per_page : -1,
        'ignore_sticky_posts' => true,
    ) );

    $query->found_posts   = $total;
    $query->max_num_pages = $posts_per_page > 0 ? (int) ceil( $total / $posts_per_page ) : 1;

    return $query;
}

// Speaker Ajax filtering
add_action('wp_ajax_filter_speakers', 'filter_speakers_callback');
add_action('wp_ajax_nopriv_filter_speakers', 'filter_speakers_callback');

function filter_speakers_callback() {
    // Dies with -1 on failure (default check_ajax_referer behavior) --
    // matches the nonce main.js sends via ajaxobject.nonce.
    check_ajax_referer( 'adapt_filter_nonce', 'nonce' );

    [ $paged, $expertise_slugs, $posts_per_page, $offset ] = adapt_get_ajax_filter_request_params();
    // Set by main.js: true when the user actually checked at least one
    // expertise box; false when nothing's checked and $expertise_slugs is
    // instead every checkbox shown on the page (these are ACF-configured
    // per module instance, so we can't infer "no selection" just by
    // comparing $expertise_slugs against some fixed list here).
    $has_selection = ! empty( $_POST['hasSelection'] );

    // ADDED 2026-11-19: this module's own 'promoted_speakers' ACF field
    // (post IDs), passed through by main.js as a data attribute on
    // #speakerFilter -- see _speaker-module.php's data-promoted-ids and
    // fetchSpeakers() in main.js. Only used below when there's no real
    // filter selection: promotion is a "default view" feature, not a
    // filtering rule, per the standing requirement that it only applies
    // on page load / when no filter is selected.
    $promoted_speaker_ids = array_map( 'intval', explode( ',', (string) ( $_POST['promotedIds'] ?? '' ) ) );
    $promoted_speaker_ids = array_filter( $promoted_speaker_ids );

    $referer = wp_get_referer();

    $post_type = (
        $referer &&
        stripos($referer, '/executive-advisor') !== false
    )
        ? 'executive_advisor'
        : 'speaker';

    $args = array(
        'post_type' => $post_type,
        'posts_per_page' => $posts_per_page,
        'paged' => $paged,
        'offset' => $offset,
        // 2026-09-03 (round 23): deliberately NOT setting 'orderby' here.
        // APTO Pro's posts_orderby() (its apto-class.php) has two different
        // branches: an explicit orderby=>'menu_order' takes an early-return
        // path that matches ANY configured Sort structurally, whether or
        // not that Sort's own "Auto Apply Sort" toggle is on; leaving
        // 'orderby' unset takes the other branch, which filters candidates
        // down to Sorts with Auto Apply Sort = Yes specifically
        // (get_sorts_by_filters(array('_autosort' => array('yes')))) --
        // read directly from APTO's own source, not guessed. That's the
        // one that actually matches what the admin toggle in wp-admin
        // means, so it's the correct match to rely on, and it needs no
        // 'sort_id' at all (see the note further down where the old
        // hardcoded sort_id lookup was removed).
    );

    // $expertise_slugs is always non-empty in normal operation (either the
    // user's real selection, or every checkbox shown on the page when
    // nothing's checked -- see getSelectedFilters() in main.js). The
    // operator is what actually distinguishes the two cases:
    //  - real selection ($has_selection true): post must have ALL of the
    //    selected terms (operator AND).
    //  - no selection ($has_selection false): post just needs ANY of the
    //    terms shown on this page (operator IN) -- shows everything
    //    relevant to this module instance's ACF-configured expertise list
    //    while still excluding posts with none of those terms.
    if ( ! empty( $has_selection ) ) {
        // 2026-09-03 (round 19): when every selected slug is already one
        // of the two known analyst/advisor terms (15788/15789 below), the
        // second "term_id IN (15788,15789)" clause is redundant -- being
        // tagged 'adapt-analysts' already guarantees membership in that
        // set, so dropping it here doesn't change which posts match, only
        // simplifies the tax_query shape to one clause, which is required
        // for APTO's Auto Apply Sort Query Rule matching (Sort #66404,
        // Taxonomy=Expertise/IN/ADAPT Analysts, confirmed correctly
        // configured in wp-admin) to even be eligible to match this query
        // at all (see sort_simple_match_check_on_query() in APTO's own
        // source: it requires the query's tax_query clause COUNT to equal
        // the Sort's configured rule count).
        $known_expertise_terms = array( 'adapt-analysts', 'adapt-advisors' );
        $only_known_terms      = ! array_diff( $expertise_slugs, $known_expertise_terms );

        if ( $only_known_terms ) {
            $args['tax_query'] = array(
                array(
                    'taxonomy' => 'expertise',
                    'field'    => 'slug',
                    'terms'    => $expertise_slugs,
                    // FIX 2026-09-03 (round 22): this was hardcoded to
                    // 'AND'. For a single selected term 'AND' and 'IN'
                    // produce identical filtering results (a post either
                    // has the one term or it doesn't) -- but APTO's Auto
                    // Apply Sort match check compares this operator string
                    // literally against the Sort's configured Query Rule
                    // operator ('IN' for Sort #66404), with no tolerance
                    // for functional equivalence (confirmed by reading
                    // APTO Pro's actual source, apto_functions-class.php,
                    // sort_simple_match_check_on_query(): "if
                    // ($tax_rule['operator'] != $query_tax['operator'])
                    // continue;"). 'AND' vs 'IN' was silently failing that
                    // check on every request -- this, not sort_id or
                    // clause count, is the actual root cause of the wrong
                    // speaker order. Use 'IN' only when exactly one term is
                    // selected (matching Sort #66404's rule exactly);
                    // preserve 'AND' (all-terms-required) for the genuine
                    // multi-term case below, where switching to 'IN' would
                    // change which POSTS match, not just their order --
                    // that case can't match Sort #66404 anyway (its rule
                    // is a single term), so this doesn't affect ordering,
                    // only correctness of the actual filtering behavior.
                    'operator' => count( $expertise_slugs ) === 1 ? 'IN' : 'AND',
                ),
            );
        } else {
            $args['tax_query'] = array(
                'relation' => 'AND',
                array(
                    'taxonomy' => 'expertise',
                    'field'    => 'slug',
                    'terms'    => $expertise_slugs,
                    'operator' => 'AND',
                ),
            );

            // FIX 2026-11-19: this used to add the NOT IN clause below
            // unconditionally, even when the user's own selection ($expertise_slugs,
            // required via the AND clause above) explicitly included
            // adapt-advisors/adapt-analysts -- e.g. checking "ADAPT Advisors" plus
            // any topical Expertise box. The AND clause then required the post be
            // tagged adapt-advisors while this clause excluded exactly that,
            // guaranteeing zero results ("returns empty" whenever Advisors/Analysts
            // was combined with a topical term). Gated the same way as the
            // $only_known_terms branch above and the no-selection branch below: only
            // exclude adapt-analysts/adapt-advisors when the user's own selection
            // does NOT already include them.
            if ( ! array_intersect( $known_expertise_terms, $expertise_slugs ) ) {
                $args['tax_query'][] = array(
                    'taxonomy' => 'expertise',
                    'field'    => 'term_id',
                    // FIX 2026-09-03 (round 23): was a hardcoded
                    // array(15788, 15789) -- term_id is a per-environment
                    // DB value, not portable to production. Resolved
                    // dynamically by slug via adapt_get_expertise_term_ids().
                    //
                    // BUGFIX 2026-11-11: operator was 'IN', which REQUIRES
                    // every matched post to be tagged adapt-analysts or
                    // adapt-advisors -- backwards from 2f17faf's original
                    // intent ("Replace adapt_analyst meta_query with
                    // expertise taxonomy EXCLUSION"), which this clause's
                    // own name (expertise taxonomy exclusion) and
                    // _advisors-carousel.php's still-correct NOT IN copy of
                    // this exact clause both confirm. No executive_advisor
                    // or speaker post is actually tagged adapt-analysts/
                    // adapt-advisors (confirmed via the REST API), so with
                    // 'IN' this branch always matched zero posts --
                    // reproduced live as "No speakers found." on
                    // /executive-advisors/ with any real filter selection
                    // that mixes a topical term with a non-topical one (the
                    // $only_known_terms branch above was unaffected, since
                    // it's a separate single-clause path). Round 23 only
                    // swapped the hardcoded IDs for this dynamic lookup; it
                    // didn't touch (or introduce) the operator itself.
                    'terms'    => adapt_get_expertise_term_ids( $known_expertise_terms ),
                    'operator' => 'NOT IN',
                );
            }
        }
    } else {
        // BUGFIX 2026-11-19: this branch used to stop at a NOT IN clause
        // that has no idea which module instance is asking -- it matches
        // every non-analyst/advisor speaker site-wide. But $expertise_slugs
        // here is never actually empty in this branch: per
        // getSelectedFilters()'s fallback in main.js, when nothing is
        // checked it sends every expertise checkbox THIS module instance
        // rendered (the same ACF-configured list _speaker-module.php's
        // initial PHP render scopes its own query to). Dropping that value
        // meant clearing a filter replaced the page's own curated speaker
        // set with every speaker on the site -- reproduced live on
        // /analyst-presentations-sales-kick-off/ (4 configured speakers on
        // load, dozens of unrelated ones after checking then unchecking a
        // filter). Restoring the same scoping the initial page load uses
        // makes "clear filter" match the page's actual default speakers
        // again, instead of a different, much larger set.
        $args['tax_query'] = array( 'relation' => 'AND' );

        if ( ! empty( $expertise_slugs ) ) {
            $args['tax_query'][] = array(
                'taxonomy' => 'expertise',
                'field'    => 'slug',
                'terms'    => $expertise_slugs,
                'operator' => 'IN',
            );
        }

        // FIX 2026-11-19: gate the analyst/advisor exclusion the same way
        // _speaker-module.php's initial render now does -- only exclude
        // adapt-analysts/adapt-advisors-tagged posts when this module
        // instance's own configured Expertise field does NOT include
        // those two terms. getSelectedFilters()'s fallback (main.js) now
        // includes the module's .analyst-advisor-checkboxes slugs (not
        // just .expertise-group) in $expertise_slugs when that block is
        // rendered, so checking for their presence here tells us whether
        // the admin explicitly selected Analysts/Advisors for this
        // module. When they did, the IN clause above already covers
        // analyst/advisor-tagged posts directly -- forcibly excluding
        // them here too would contradict the admin's own selection.
        $known_expertise_terms           = array( 'adapt-analysts', 'adapt-advisors' );
        $has_analyst_or_advisor_selected = (bool) array_intersect( $known_expertise_terms, $expertise_slugs );

        if ( ! $has_analyst_or_advisor_selected ) {
            // BUGFIX 2026-11-11: same operator bug as the clauses above --
            // 'IN' required the analysts/advisors tag instead of excluding
            // it, so this safety-net branch (no filter selection at all)
            // also always matched zero posts.
            $args['tax_query'][] = array(
                'taxonomy' => 'expertise',
                'field'    => 'term_id',
                // FIX 2026-09-03 (round 23): see comment above -- dynamic,
                // not hardcoded.
                'terms'    => adapt_get_expertise_term_ids( $known_expertise_terms ),
                'operator' => 'NOT IN',
            );
        }
    }

    // REMOVED 2026-09-03 (round 23): this used to hardcode
    // $expertise_sort_ids['adapt-analysts'] => 66404, a Sort's own WP post
    // ID looked up manually in staging's wp-admin. That ID is a
    // per-environment database value -- production's equivalent "ADAPT
    // Analysts Order" Sort (if it even has the same name) will almost
    // certainly have a different post ID, so this would have silently
    // stopped working the moment it ran anywhere but staging. Per the
    // user's standing requirement, the order has to come from however the
    // plugin is configured on each environment, not from an ID copied out
    // of one specific site's admin.
    //
    // No replacement lookup is needed here at all: leaving 'sort_id' unset
    // lets APTO's own Auto Apply Sort matching (posts_orderby() in its
    // apto-class.php, the '_autosort' => 'yes' branch) find the correct
    // Sort itself, purely by structural comparison against this query's
    // post_type + tax_query -- the exact mechanism the "Auto Apply Sort"
    // toggle in wp-admin exists to drive. That match only succeeds because
    // round 22 fixed the tax_query operator to match what the Sort's own
    // Query Rule is configured with ('IN'); confirmed by reading APTO
    // Pro's actual source end-to-end (query_match_sort_id() ->
    // get_sorts_by_filters(array('_autosort' => array('yes'))) ->
    // sort_simple_match_check_on_query()) rather than guessed. This also
    // means any future expertise term gets correct ordering automatically
    // the moment an admin configures a matching Sort with Auto Apply
    // Sort = Yes -- no theme code changes, on any environment.
    //
    // 'orderby' is deliberately left unset (not 'menu_order') so
    // posts_orderby() takes this '_autosort' => 'yes'-filtered branch
    // specifically, rather than its other early-return branch (triggered
    // by an explicit orderby=menu_order) which matches ANY Sort
    // structurally regardless of whether Auto Apply Sort is actually
    // turned on for it -- less precise, and not what the admin's toggle
    // means.
    // FIX 2026-11-19: pin this module's Promoted Speakers to the front of
    // the default (no-filter) view -- same rule, and same full-list/
    // re-paginate approach, as _speaker-module.php's initial render (see
    // adapt_get_ordered_post_ids()/adapt_pin_promoted_ids()/
    // adapt_query_posts_page() just above). Reordering only the current
    // page's own WP_Query results isn't enough -- a promoted pick whose
    // normal sort position puts it on page 2+ would never get pulled
    // forward, same bug as _speaker-module.php had. Skipped entirely once
    // a real filter selection is active ($has_selection true), since
    // promotion is only meant for the "nothing selected" default state.
    if ( ! $has_selection && ! empty( $promoted_speaker_ids ) ) {
        $all_matching_ids = adapt_get_ordered_post_ids( $args );
        $all_matching_ids = adapt_pin_promoted_ids( $all_matching_ids, $promoted_speaker_ids );

        $speakers_query = adapt_query_posts_page( $all_matching_ids, $posts_per_page, $offset, $post_type );
    } else {
        $speakers_query = new WP_Query($args);
    }

    ob_start();

    if ($speakers_query->have_posts()) {
        while ($speakers_query->have_posts()) {
            $speakers_query->the_post();
            $post_slug = get_post_field('post_name', get_post());
            $term_slugs = wp_get_post_terms(get_the_ID(), 'expertise', array('fields' => 'slugs'));
            $filter_slugs = implode(' ', $term_slugs);
            ?>
            <div class="one-third speaker-item one-third column" data-filter="<?php echo esc_attr($filter_slugs); ?>">
                <a class="slide-out-bio" href="#<?php echo esc_attr( $post_slug ); ?>" id="<?php echo esc_attr( $post_slug ); ?>">
                    <span class="image-container">
                        <span class="bg-container">
                            <?php
                            $team_member_image = get_field( 'speaker_image' );
                            echo adapt_acf_image( $team_member_image, 'full', array( 'alt' => get_the_title() ) );
                            ?>
                        </span>
                        <span class="text-container">
                            <h5><?php the_title(); ?></h5>
                            <span class="label-Xsmall white-text"><?php echo esc_html(get_field('speaker_description')); ?></span>
                            <span class="learn-more red-text text-link red-underline-link">Learn More</span>
                        </span>
                    </span>
                    <span class="text-container desktop-hide">
                        <span class="p-small black-text"><?php the_title(); ?></span>
                        <span class="label-Xsmall dakr-grey-text"><?php echo get_field('speaker_description'); ?></span>
                        <span class="learn-more red-text text-link external-link">Learn More</span>
                    </span>
                </a>
                <div id="<?php echo esc_attr( $post_slug ); ?>" class="full-bio">
                    <div class="bio-content-wrapper">
                        <span class="close-bio"></span>
                        <span class="bio-top">
                            <span class="image-container">
                                <span class="bg-container">
                                    <?php
                                    $team_member_image = get_field( 'speaker_image' );
                                    echo adapt_acf_image( $team_member_image, 'full', array( 'alt' => get_the_title() ) );
                                    ?>
                                </span>
                                <span class="border-offset"></span>
                            </span>
                            <span class="text">
                                <h2><?php the_title(); ?></h2>
                                <h3><?php echo get_field('speaker_description'); ?></h3>
                                <a class="linkedin" href="<?php echo esc_url( get_field('linked_in_url') ); ?>"><img class="linkedin-icon" src="<?php echo get_template_directory_uri(); ?>/assets/images/linkedin-new.svg" alt="LinkedIn" width="28" /></a>
                            </span>
                        </span>
                        <span class="bio-bottom">
                            <?php echo get_field('speaker_details'); ?>                                                
                        </span>                                               
                    </div>
                    <span class="speaker-button-container">
                        <?php
                            // Kept in sync with the same HubSpot-embed pattern in
                            // _speaker-module.php / _advisor-module.php -- this AJAX
                            // callback renders the paginated/filtered cards for both
                            // pages (see $post_type above), so it needed the same fix.
                            $speaker_form_id = 'speakerFormEmbed' . get_the_ID();
                        ?>
                        <span class="std-button form-popup-button-container red-button" style="padding: 0;">
                            <?php if( has_term('adapt-analysts', 'expertise') ) : ?>
                                <a class="formPopupHubspot" href="#<?= $speaker_form_id; ?>" data-embed-template="<?= $speaker_form_id; ?>Tpl" data-prefill-title="<?= esc_attr( get_the_title() ); ?>">Submit an Analyst Enquiry</a>
                            <?php elseif( has_term('adapt-advisors', 'expertise') ) : ?>
                                <a class="formPopupHubspot" href="#<?= $speaker_form_id; ?>" data-embed-template="<?= $speaker_form_id; ?>Tpl" data-prefill-title="<?= esc_attr( get_the_title() ); ?>">Submit an Advisor Enquiry</a>
                            <?php endif; ?>
                        </span>
                        <div style="display:none">
                            <div id="<?= $speaker_form_id; ?>">
                                <span class="form">
                                    <template id="<?= $speaker_form_id; ?>Tpl">
                                        <?php if( has_term('adapt-analysts', 'expertise') ) : ?>
                                            <?php echo get_field( 'speaker_form_script', 'options' ); ?>
                                        <?php elseif( has_term('adapt-advisors', 'expertise') ) : ?>
                                            <?php echo get_field( 'speaker_form_script_advisor', 'options' ); ?>
                                        <?php endif; ?>
                                    </template>
                                </span>
                            </div>
                        </div>
                    </span>
                </div>
                <div class="click-overlay"></div>
            </div>
            <?php
        }
    } else {
        echo '<p>No speakers found.</p>';
    }

    $response['speakers'] = ob_get_clean();

    $response['pagination'] = adapt_render_ajax_filter_pagination( $speakers_query, $paged );

    // REMOVED 2026-09-03 (round 23): the round 20-22 temporary $response
    // ['_debug'] diagnostic block (raw SQL / hook-callback dump) is gone.
    // It served its purpose -- live-confirmed via a direct AJAX request
    // that with the round 22 tax_query operator fix, WP_Query's SQL now
    // reads "ORDER BY FIELD(wp_posts.ID, 410,1230,66371,58755,56500,
    // 53071,47720,1295,1281,411), wp_posts.post_date DESC", i.e. exactly
    // Jim Berry, Anthony Saba, Lisa Drum, Joey Meynink, Harshit Goel,
    // Honey Mari Gay, Byron Connolly, Matt Boon, Gabby Fredkin, Peter Hind
    // -- the correct configured order, byte for byte. No longer needed.
    wp_reset_postdata();

    echo json_encode($response);
    wp_die();
}

// Partner Ajax filtering
add_action('wp_ajax_filter_partners', 'filter_partners_callback');
add_action('wp_ajax_nopriv_filter_partners', 'filter_partners_callback');

function filter_partners_callback() {
    check_ajax_referer( 'adapt_filter_nonce', 'nonce' );

    [ $paged, $expertise_slugs, $posts_per_page, $offset ] = adapt_get_ajax_filter_request_params();

    $args = array(
        'post_type' => 'partners',
        'posts_per_page' => $posts_per_page,
        'paged' => $paged,
        'offset' => $offset,
        'tax_query' => array(
            array(
                'taxonomy' => 'partner-category',
                'field'    => 'slug',
                'terms'    => $expertise_slugs,
                'operator' => 'IN',
            ),
        )                            
    );

    $partners_query = new WP_Query($args);

    ob_start();

    if ($partners_query->have_posts()) {
        while ($partners_query->have_posts()) {
            $partners_query->the_post();
            $post_slug = get_post_field('post_name', get_post());
            $term_slugs = wp_get_post_terms(get_the_ID(), 'partner-category', array('fields' => 'slugs'));
            $filter_slugs = implode(' ', $term_slugs);
            ?>
            <div class="one-third speaker-item one-third column" data-filter="<?php echo esc_attr( $filter_slugs ); ?>">
                <a class="slide-out-bio" href="#<?php echo esc_attr( $post_slug ); ?>" id="<?php echo esc_attr( $post_slug ); ?>">
                    <span class="image-container">
                        <span class="bg-container">
                            <?php
                            $team_member_image = get_field( 'logo' );
                            echo adapt_acf_image( $team_member_image, 'full', array( 'alt' => get_the_title() ) );
                            ?>
                        </span>
                        <span class="text-container mobile-hide">
                            <h5 class="labelMedium"><?php the_title(); ?></h5>                                                    
                        </span>
                    </span>
                    <span class="text-container desktop-hide">
                        <span class="p-small"><?php the_title(); ?></span> 
                        <span class="text-link red-text external-link red-underline-link">Learn More</span>                                                   
                    </span>                                                                             
                </a>
                <div id="<?php echo esc_attr( $post_slug ); ?>" class="full-bio">
                    <div class="bio-content-wrapper">
                        <span class="close-bio"></span>
                        <span class="bio-top">
                            <span class="image-container">
                                <span class="bg-container">
                                    <?php
                                    $team_member_image = get_field( 'logo' );
                                    echo adapt_acf_image( $team_member_image, 'full', array( 'alt' => get_the_title() ) );
                                    ?>
                                </span>
                                <span class="border-offset"></span>
                            </span>
                            <span class="text">
                                <h2><?php the_title(); ?></h2>                                                    
                                <a class="website" href="<?php echo esc_url( get_field('website_url') ); ?>" target="_blank"><img class="linkedin-icon" src="<?php echo get_template_directory_uri(); ?>/assets/images/website.svg" alt="Website" width="28" /></a>
                            </span>
                        </span>
                        <span class="bio-bottom">
                            <?php echo get_field('partner_details'); ?>                                               
                        </span>
                        
                    </div>
                        <span class="speaker-button-container">
                            <span class="std-button form-popup-button-container red-button"><?php echo get_field( 'consulting_partners_form_button', 'options' ); ?></span>
                            <span style="display:none"><?php echo get_field( 'consulting_partners_form_script', 'options' ); ?></span>
                        </span>
                </div>
                <div class="click-overlay"></div>
            </div>
            <?php
        }
    } else {
        echo '<p>No partners found.</p>';
    }

    $response['partners'] = ob_get_clean();

    $response['pagination'] = adapt_render_ajax_filter_pagination( $partners_query, $paged );

    wp_reset_postdata();

    echo json_encode($response);
    wp_die();
}

// Edge Partner Ajax filtering
add_action('wp_ajax_edge_filter_partners', 'edge_filter_partners_callback');
add_action('wp_ajax_nopriv_edge_filter_partners', 'edge_filter_partners_callback');

function edge_filter_partners_callback() {
    check_ajax_referer( 'adapt_filter_nonce', 'nonce' );

    [ $paged, $expertise_slugs, $posts_per_page, $offset ] = adapt_get_ajax_filter_request_params();

    $args = array(
        'post_type' => 'edge_partners',
        'posts_per_page' => $posts_per_page,
        'paged' => $paged,
        'offset' => $offset,
        'tax_query' => array(
            array(
                'taxonomy' => 'edge-partner-categories',
                'field'    => 'slug',
                'terms'    => $expertise_slugs,
                'operator' => 'IN',
            ),
        )                            
    );

    $partners_query = new WP_Query($args);

    ob_start();

    if ($partners_query->have_posts()) {
        while ($partners_query->have_posts()) {
            $partners_query->the_post();
            $post_slug = get_post_field('post_name', get_post());
            $term_slugs = wp_get_post_terms(get_the_ID(), 'edge-partner-categories', array('fields' => 'slugs'));
            $filter_slugs = implode(' ', $term_slugs);
            ?>
            <div class="one-third speaker-item one-third column" data-filter="<?php echo esc_attr( $filter_slugs ); ?>">
                <a class="slide-out-bio" href="#<?php echo esc_attr( $post_slug ); ?>" id="<?php echo esc_attr( $post_slug ); ?>">
                    <span class="image-container">
                        <span class="bg-container">
                            <?php
                            $team_member_image = get_field( 'logo' );
                            echo adapt_acf_image( $team_member_image, 'full', array( 'alt' => get_the_title() ) );
                            ?>
                        </span>
                        <span class="text-container mobile-hide">
                            <h5 class="labelMedium"><?php the_title(); ?></h5>                                                    
                        </span>
                    </span>  
                    <span class="text-container desktop-hide">
                        <span class="p-small"><?php the_title(); ?></span> 
                        <span class="text-link red-text external-link red-underline-link">Learn More</span>                                                   
                    </span>                                                                           
                </a>
                <div id="<?php echo esc_attr( $post_slug ); ?>" class="full-bio">
                    <div class="bio-content-wrapper">
                        <span class="close-bio"></span>
                        <span class="bio-top">
                            <span class="image-container">
                                <span class="bg-container">
                                    <?php
                                    $team_member_image = get_field( 'logo' );
                                    echo adapt_acf_image( $team_member_image, 'full', array( 'alt' => get_the_title() ) );
                                    ?>
                                </span>
                                <span class="border-offset"></span>
                            </span>
                            <span class="text">
                                <h2><?php the_title(); ?></h2>                                                    
                                <a class="website" href="<?php echo esc_url( get_field('website_url') ); ?>" target="_blank"><img class="linkedin-icon" src="<?php echo get_template_directory_uri(); ?>/assets/images/website.svg" alt="Website" width="28" /></a>
                            </span>
                        </span>
                        <span class="bio-bottom">
                            <?php echo get_field('partner_details'); ?>                                               
                        </span>                                               
                    </div>
                        <span class="speaker-button-container">
                        <button type="button"
                            data-company="<?php the_title(); ?>"
                            class="open-form std-button red-button white-text text-white" style="color: #fff;">Request an Introduction
                            </button>
                        </span>
                    </span>
                </div>
                <div class="click-overlay"></div>
            </div>
            <?php
        }
    } else {
        echo '<p>No partners found.</p>';
    }

    $response['partners'] = ob_get_clean();

    $response['pagination'] = adapt_render_ajax_filter_pagination( $partners_query, $paged );

    wp_reset_postdata();

    echo json_encode($response);
    wp_die();
}

function wpza_replace_repeater_field( $where ) {
    $where = str_replace( "meta_key = 'contributors_$", "meta_key LIKE 'contributors_%", $where );
    return $where;
}
add_filter( 'posts_where', 'wpza_replace_repeater_field' );
remove_all_actions('wp_mail_failed');


/**
 * Exclude specific JS files from WP Rocket Delay JS only on the homepage.
 */
add_filter( 'rocket_delay_js_exclusions', function( $exclusions ) {

    $request_uri = isset( $_SERVER['REQUEST_URI'] ) ? strtok( $_SERVER['REQUEST_URI'], '?' ) : '';

    // Homepage only.
    if ( $request_uri === '/' ) {
        $exclusions[] = 'jquery.min.js';
        $exclusions[] = 'gsap.min.js';
        $exclusions[] = 'mediaelement-and-player.min.js';
        // Built from get_template() instead of a hardcoded folder name, so
        // this keeps matching main.min.js correctly if the theme folder is
        // ever renamed (e.g. a parallel "adapt_optimize" deploy folder used
        // for testing before switching the active theme).
        $exclusions[] = '/themes/' . get_template() . '/assets/js/main.min.js';
    }

    // 2026-09-15: found live on staging (only visible on an actual WP Rocket
    // cached page load -- ?nocache-style query strings used to verify the
    // ScrollMagic bundle split earlier today bypass the cache entirely and
    // hid this). WP Rocket's Delay JS execution was, for whatever internal
    // reason, delaying gsap-js/scrolltrigger-js/main-js on the 8
    // adapt_page_needs_gsap() templates (deferred to first user interaction)
    // while leaving the newly-split scrollmagic-js completely undelayed --
    // so on a real cached page load, scrollmagic.min.js (and its bundled
    // animation.gsap.js) ran immediately, before GSAP existed on the page.
    // animation.gsap.js's GSAP-detection (whether TweenLite/TweenMax/gsap is
    // present) runs exactly once, at parse time, and permanently closures
    // over the result -- it doesn't just log a cosmetic warning when GSAP
    // isn't there yet, it can permanently mis-detect the GSAP major version
    // for that page load. Rather than depend on guessing why WP Rocket
    // treated this one script differently (no wp-admin access from here to
    // inspect its Delay JS settings/exclusion list directly), this forces
    // gsap-js, scrolltrigger-js, scrollmagic-js and main-js to all stay
    // ungated by Delay JS together on exactly the pages that enqueue them --
    // guaranteeing they execute in their real enqueue order every time,
    // same fix shape as the pre-existing homepage exclusion above (which
    // presumably exists for the same class of problem).
    if ( adapt_page_needs_gsap() ) {
        $exclusions[] = 'jquery.min.js';
        $exclusions[] = 'gsap.min.js';
        $exclusions[] = 'ScrollTrigger.min.js';
        $exclusions[] = '/themes/' . get_template() . '/assets/js/scrollmagic.min.js';
        $exclusions[] = '/themes/' . get_template() . '/assets/js/main.min.js';
    }

    return $exclusions;
} );

// 2026-09-15, same investigation as directly above: excluding these 4 scripts
// from Delay JS was necessary but not sufficient. After a cache clear, all 4
// stopped being fully delayed, but the "TweenLite or TweenMax could not be
// found" console error was STILL firing -- because WP Rocket's separate
// "Load JavaScript deferred" optimization adds a `defer` attribute to
// gsap-js/scrolltrigger-js/main-js but NOT to scrollmagic-js. This ISN'T
// fixed by touching WordPress's own `script_loader_tag` filter (tried that
// first, 2026-09-15 -- it doesn't work: WP Rocket adds `defer` via its own
// HTML output-buffer rewrite, which runs AFTER `script_loader_tag` has
// already finished, so anything that filter strips is never actually
// removed from what ships). The correct fix is WP Rocket's own dedicated
// exclusion filter for this feature -- confirmed against WP Rocket's
// official helper plugin (wp-media/wp-rocket-helpers,
// static-files/wp-rocket-static-exclude-defer-js): `rocket_exclude_defer_js`,
// the Load-JS-deferred equivalent of `rocket_delay_js_exclusions` above,
// matched the same way (src-URL path fragments, not script handles).
add_filter( 'rocket_exclude_defer_js', function( $exclusions ) {
    if ( adapt_page_needs_gsap() ) {
        // 2026-09-16: found live immediately after the fix above deployed --
        // excluding gsap-js/scrolltrigger-js/scrollmagic-js/main-js from
        // WP Rocket's defer WITHOUT also excluding jquery.min.js broke
        // main-js outright ("$ is not defined", thrown at main.min.js's very
        // first line). Reason: jQuery was still being deferred by WP Rocket
        // (untouched by this filter), so its <script> tag -- though it
        // appears FIRST in the HTML thanks to the wp_enqueue_script
        // dependency order -- only actually executes after the whole
        // document finishes parsing. main-js, now non-deferred, runs
        // synchronously the instant its own tag is reached, which is BEFORE
        // that point. Excluding jquery.min.js here too keeps it plain/
        // synchronous alongside the other 4, so real document order (jquery
        // -> gsap -> scrolltrigger -> scrollmagic -> main, matching the
        // wp_enqueue_script dependency chain) is what actually executes.
        $exclusions[] = 'jquery.min.js';
        $exclusions[] = 'gsap.min.js';
        $exclusions[] = 'ScrollTrigger.min.js';
        $exclusions[] = '/themes/' . get_template() . '/assets/js/scrollmagic.min.js';
        $exclusions[] = '/themes/' . get_template() . '/assets/js/main.min.js';
    }
    return $exclusions;
} );


// 2026-09-28: the front-page-only override that forced WP Rocket's "Remove
// Unused CSS" (RUCSS) off (added 0123758, 2026-08-06, no recorded reason)
// has been removed so the homepage gets per-page Used CSS like every other
// page. Lighthouse (mobile, 2026-09-28) showed ~119 KiB of the ~171 KiB
// main-nofooter.min.css unused on the homepage. The RUCSS safelist in
// wp-admin (Settings -> WP Rocket -> File Optimization) already covers the
// JS/interaction-only classes the homepage relies on (home-animation-popup,
// scrolled-*, menu-open, slick-, mfp-, etc.). If a homepage style goes
// missing after Used CSS regenerates, add its class to that safelist first;
// only restore the override below as a last resort:
//
// add_filter( 'pre_get_rocket_option_remove_unused_css', function( $value ) {
//     return is_front_page() ? 0 : $value;
// } );

// 2026-09-28: this is why the homepage override above originally existed
// (confirmed by the user). The hero "Join the Community" HubSpot form lives
// in an inert <template> and is only injected when its Magnific popup
// opens, so none of its markup exists when WP Rocket crawls the page.
// RUCSS therefore dropped every HubSpot form rule (.hbspt-form, .hs-form,
// .hs-form-field, .hs-input, .hs-submit, .hsfc-*, .inputs-list, .actions)
// and the popup-state Magnific rules (.mfp-content, .mfp-inline-holder,
// .mfp-hide), and the form rendered unstyled, inline in the hero. The
// wp-admin safelist entries ("hbspt", "mfp-", ...) were not keeping them:
// confirmed by diffing the homepage's Used CSS against main-nofooter.min.css.
// The same popup pattern is used on inner pages (speaker/advisor enquiry
// forms, download forms), so this applies site-wide. Patterns use WP
// Rocket's (.*) wildcard syntax; kept in code so staging and production
// always share the same safelist.
function adapt_rucss_safelist( $safelist ) {
	$patterns = array(
		// HubSpot form embeds (legacy and new "hsfc" renderer).
		'.hbspt-(.*)',
		'.hs-(.*)',
		'.hs_(.*)',
		'.hsfc-(.*)',
		'.inputs-list(.*)',
		'.legal-consent-container(.*)',
		'.submitted-message(.*)',
		'.actions',
		'.field',
		'.input',
		// Magnific Popup states only added when a popup opens.
		'.mfp-(.*)',
		// Theme popup and post-submit states toggled by JS.
		'.form-popup(.*)',
		'.thank-you(.*)',
		'.submitted',
		// WP Rocket matches safelist patterns from the START of each
		// selector (confirmed 2026-09-28: every kept .hsfc-* selector in
		// the homepage Used CSS began with .hsfc-/.hs-/.hbspt-/.mfp-). The
		// theme's own form styling is written as descendant selectors, e.g.
		// "section.text-animation-introduction ... .form-container-inner
		// .form .hsfc-Step ... input", so the patterns above never matched
		// them and the hero form still rendered unstyled. These leading
		// wildcards keep any selector that contains the class anywhere.
		'(.*).hsfc-(.*)',
		'(.*).hs-(.*)',
		'(.*).hs_(.*)',
		'(.*).hbspt-(.*)',
		'(.*).mfp-(.*)',
		'(.*).form-container-inner(.*)',
		'(.*).form-popup(.*)',
		// 2026-11-12: same crawler-visibility problem as the HubSpot popup
		// above, this time for the header's "mega menu" dropdowns
		// (.megaMenu, one per nav item: servicesMenu/howHelpMenu/
		// whoHelpMenu/eventsMenu/resourcesMenu/customerMenu/adaptMenu --
		// see templates/partials/_mega-main-menu.php and
		// templates/partials/_header.php) and the sticky-header resources
		// menu/search dropdown. These only reveal on hover/JS-toggled
		// state, so RUCSS's crawler doesn't see them as "used" and strips
		// their base positioning/hidden-by-default CSS -- confirmed on
		// https://staging.adapt.com.au/private-events-partnership/ as a
		// logged-out visitor: the Resources dropdown rendered permanently
		// expanded, unstyled, and overlapping the hero content, while it
		// looked fine logged in (WP Rocket excludes logged-in users from
		// RUCSS entirely). Since the header is shared site-wide, this
		// wasn't limited to that one page. Same leading-wildcard
		// duplication as above: the theme's own menu CSS is written as
		// long descendant chains (e.g. "header .container .headerRight
		// .menu .main-nav ul li .megaMenu ..."), so the bare patterns
		// alone wouldn't match.
		'.megaMenu(.*)',
		'.dropdown(.*)',
		'.main-nav(.*)',
		'.resources-sticky-menu(.*)',
		'.search-dropdown(.*)',
		// 2026-11-12 (follow-up): .resources-nav is a SEPARATE wrapper class
		// from .resources-sticky-menu above (both exist in
		// templates/partials/_header.php, at different places -- one for the
		// normal header's Resources nav item, one for the sticky/shrunk
		// header state) and wasn't covered by the pattern above. Same
		// RUCSS crawler-visibility gap: confirmed on
		// https://staging.adapt.com.au/private-events-partnership/ as a
		// logged-out visitor -- the inner .megaMenu.topicsMenu dropdown
		// inside .resources-nav rendered permanently expanded, unstyled,
		// and overlapping the hero content, with zero rules for it at all
		// in WP Rocket's cached Used CSS for that page.
		'.resources-nav(.*)',
		// 2026-11-12 (follow-up): same crawler-visibility problem again, this
		// time for AOS ("Animate On Scroll", source/components/aos) --
		// elements using data-aos="fade-up" etc. only get their reveal rule
		// (the combined selector ending in .aos-animate) applied once AOS's
		// JS adds that class on scroll-into-view, which RUCSS's static
		// crawl never triggers. The base hidden-by-default rule
		// ([data-aos^=fade]{opacity:0}, no .aos-animate in the selector) is
		// safe -- it genuinely applies to the static DOM at crawl time, so
		// RUCSS correctly keeps it either way. Only the .aos-animate reveal
		// rule itself needs safelisting.
		'.aos-animate(.*)',
		'(.*).megaMenu(.*)',
		'(.*).dropdown(.*)',
		'(.*).main-nav(.*)',
		'(.*).resources-sticky-menu(.*)',
		'(.*).search-dropdown(.*)',
		'(.*).resources-nav(.*)',
		'(.*).aos-animate(.*)',
	);

	return array_values( array_unique( array_merge( (array) $safelist, $patterns ) ) );
}
add_filter( 'rocket_rucss_safelist', 'adapt_rucss_safelist' );


add_filter('wpseo_use_page_analysis', '__return_false');

add_filter('wpseo_metabox_prio', function () {
    return 'low';
});

// header.php already outputs its own og:image, driven by the ACF fields
// editors actually use (featured_image / seo_image / video_poster). Yoast's
// own Open Graph output would otherwise add a second, conflicting og:image
// (and og:title/og:description/og:url) with no de-duplication, so Yoast's
// Open Graph module is disabled here in favour of the theme's version.
add_filter('wpseo_opengraph', '__return_false');

// Yoast SEO already builds the site's JSON-LD structured-data graph
// (Organization/WebSite/Article, etc.) automatically, so the theme should
// not output a second, competing schema block. This only fills in the
// Organization "logo" property -- using the same ACF logo field the header
// already renders -- as a fallback for when a logo hasn't been separately
// set in Yoast's own Site Identity / Company Logo setting. If Yoast already
// has a logo configured, this leaves Yoast's value untouched.
add_filter( 'wpseo_schema_organization', function ( $data ) {
    if ( ! empty( $data['logo']['url'] ) ) {
        return $data;
    }

    $logo = get_field( 'icon', 'options' );
    if ( empty( $logo['url'] ) ) {
        $logo = get_field( 'logo_dark_theme', 'options' );
    }

    if ( empty( $logo['url'] ) ) {
        return $data;
    }

    $data['logo'] = array(
        '@type'      => 'ImageObject',
        'url'        => $logo['url'],
        'contentUrl' => $logo['url'],
    );

    if ( ! empty( $logo['width'] ) ) {
        $data['logo']['width'] = (int) $logo['width'];
    }
    if ( ! empty( $logo['height'] ) ) {
        $data['logo']['height'] = (int) $logo['height'];
    }
    if ( ! empty( $logo['alt'] ) ) {
        $data['logo']['caption'] = $logo['alt'];
    }

    return $data;
} );

add_filter(
    'post_search_columns',
    function ($columns, $search, $query) {
        if (
            is_admin()
            && $query->is_main_query()
            && $query->is_search()
            && $query->get('post_type') === 'post'
        ) {
            return array('post_title');
        }

        return $columns;
    },
    10,
    3
);

// ROLLBACK 2026-09-03 (round 8): rounds 6, 7, and 8 have now ALL crashed
// /analyst-presentations, despite three completely different diagnostic
// implementations (unsafe string concat; wp_footer + esc_html/wp_json_encode;
// and, this last time, a file_put_contents-based logger wrapped in
// try/catch(Throwable), which by construction should not have been able to
// throw past its own try block). The fact that all three failed identically
// (same 500, same response length) strongly suggests the crash is NOT caused
// by anything specific to each diagnostic's code, but by something else --
// possibly in how this page's internal loopback request for its initial
// speaker list behaves under CI/deploy conditions, or a deploy-sync issue
// separate from this function's logic entirely. Do not add another
// diagnostic directly inside apto/get_orderby until that's understood;
// investigate the loopback request and deploy pipeline first.
add_filter( 'apto/get_orderby', 'my_theme_apto_taxonomy_scoped_orderby', 10, 3 );
function my_theme_apto_taxonomy_scoped_orderby( $new_orderby, $orderby, $query ) {
    global $wpdb;

    if ( is_admin() ) {
        return $new_orderby;
    }

    if ( ! function_exists( 'apto_get_order_list' ) ) {
        return $new_orderby;
    }

    // BUGFIX 2026-09-03 (round 5): expertise (speaker / executive_advisor
    // AJAX filters) is resolved independently below, straight off this
    // query's own tax_query, WITHOUT going through
    // apto_get_query_post_type_taxonomy() / apto_get_order_type() the way
    // the resource-type branch further down does. Confirmed via Debug
    // Marks that round 4 (routing expertise through that same
    // resolve-via-APTO's-own-match path) still produced the unscoped
    // whole-post-type Archive FIELD() list, unchanged. The likely reason:
    // Sort #66399 ("Speakers (speaker)", no taxonomy Query Rule, Auto
    // Apply Sort = Yes) matches every speaker query -- including the
    // taxonomy-scoped ones meant for the dedicated per-term Advanced Sort
    // (e.g. #66404, scoped to expertise=ADAPT Analysts) -- so
    // apto_get_query_post_type_taxonomy() likely resolves against #66399
    // instead (taxonomy empty) and/or apto_get_order_type() reports 'auto'
    // (since #66399 itself has Auto Apply Sort enabled), tripping this
    // function's own early-return guards before the expertise-specific
    // logic ever ran. Reading the term directly off the query and calling
    // apto_get_order_list() with it sidesteps APTO's own match resolution
    // entirely, so it can't be misdirected to the wrong Sort.
    $post_type = $query->get( 'post_type' );

    if ( in_array( $post_type, array( 'speaker', 'executive_advisor' ), true ) ) {
        $term_id = 0;

        foreach ( (array) $query->get( 'tax_query' ) as $clause ) {
            if ( is_array( $clause ) && isset( $clause['taxonomy'] ) && 'expertise' === $clause['taxonomy'] ) {
                $term = get_term_by( $clause['field'], reset( (array) $clause['terms'] ), 'expertise' );
                if ( $term ) {
                    $term_id = $term->term_id;
                }
                break;
            }
        }

        if ( $term_id ) {
            $order_list = apto_get_order_list( $post_type, $term_id, 'expertise', $query );

            // count() on a non-array/non-Countable is a fatal TypeError on
            // PHP 8, so check the type before counting rather than
            // assuming the plugin always returns an array.
            if ( is_array( $order_list ) && count( $order_list ) > 0 ) {
                return "FIELD({$wpdb->posts}.ID, " . implode( ',', array_map( 'absint', $order_list ) ) . ")";
            }
        }

        // No expertise clause found, or no manual order set for that term
        // (e.g. the two-term "no selection" safety-net query, or a term
        // without its own Advanced Sort yet) -- fall through to whatever
        // APTO/WordPress would otherwise have used.
        return $new_orderby;
    }

    // These two are provided by the Advanced Post Types Order plugin, not
    // this theme. Guarding against them missing (plugin deactivated, or a
    // future update renames one) so this degrades to the default order
    // instead of a fatal "Call to undefined function" on every front-end
    // page that runs a resource-type query.
    if ( ! function_exists( 'apto_get_query_post_type_taxonomy' )
        || ! function_exists( 'apto_get_order_type' )
    ) {
        return $new_orderby;
    }

    $post_type_taxonomy = apto_get_query_post_type_taxonomy( $query );

    // Defensive against the plugin ever returning something other than a
    // clean [post_type, taxonomy] pair -- list() on anything shorter throws
    // an "Undefined array key" warning per element on PHP 8.
    if ( ! is_array( $post_type_taxonomy ) || count( $post_type_taxonomy ) < 2 ) {
        return $new_orderby;
    }

    [ $post_type, $taxonomy ] = $post_type_taxonomy;

    if ( 'resource-type' !== $taxonomy ) {
        return $new_orderby;
    }

    // Don't override if this query already resolves to an "automatic" APTO order
    if ( 'auto' === apto_get_order_type( $query ) ) {
        return $new_orderby;
    }

    // Resolve the resource-type term_id from this query's own tax_query
    $term_id = 0;
    foreach ( (array) $query->get( 'tax_query' ) as $clause ) {
        if ( is_array( $clause ) && isset( $clause['taxonomy'] ) && 'resource-type' === $clause['taxonomy'] ) {
            $term = get_term_by( $clause['field'], reset( (array) $clause['terms'] ), 'resource-type' );
            if ( $term ) {
                $term_id = $term->term_id;
            }
            break;
        }
    }

    if ( ! $term_id ) {
        return $new_orderby;
    }

    $order_list = apto_get_order_list( $post_type, $term_id, $taxonomy, $query );

    // count() on a non-array/non-Countable is a fatal TypeError on PHP 8, so
    // check the type before counting rather than assuming the plugin always
    // returns an array.
    if ( is_array( $order_list ) && count( $order_list ) > 0 ) {
        // Manually ordered via Advanced Post Types Order — respect it
        $new_orderby = "FIELD({$wpdb->posts}.ID, " . implode( ',', array_map( 'absint', $order_list ) ) . ")";
    } else {
        // No manual order set for this term — fall back to date, newest first
        $new_orderby = "{$wpdb->posts}.post_date DESC";
    }

    return $new_orderby;
}

// SECURITY/SEO 2026-09-23: two low-risk fixes from a full accessibility/
// SEO/security/performance audit pass (see SESSION-HANDOFF.md §72 for the
// full findings list -- most items were either already fine or flagged for
// the user rather than acted on; these were unambiguous and safe). A third
// fix from the same pass, a skip-to-content link, lives in header.php since
// it's markup, not a header hook.

// 1) Baseline security response headers that were entirely absent from the
//    live response (confirmed by direct header inspection on staging).
//    Both are standard, non-breaking headers with no known compatibility
//    risk for this theme: X-Content-Type-Options stops browsers from
//    MIME-sniffing a response into an unintended content type, and
//    X-Frame-Options stops this site being framed by another origin
//    (clickjacking) -- confirmed nothing in this theme relies on being
//    embedded via iframe on another domain. Deliberately NOT adding a
//    Content-Security-Policy here: correctly allowlisting cdnjs, unpkg,
//    js.hsforms.net, googletagmanager, and every inline script this theme
//    already relies on is a much bigger, higher-risk change that needs
//    deliberate design and testing, not a drive-by addition alongside
//    these two.
function adapt_security_headers() {
    header( 'X-Content-Type-Options: nosniff' );
    header( 'X-Frame-Options: SAMEORIGIN' );
}
add_action( 'send_headers', 'adapt_security_headers' );

// 2) Force noindex on the staging host only. Confirmed staging.adapt.com.au
//    is publicly reachable with no authentication and was serving
//    "index, follow" (Yoast's default) with no X-Robots-Tag at all -- while
//    a separate, real production site already exists and is correctly
//    indexed at adapt.com.au. That's a live duplicate-content risk: search
//    engines can crawl and index staging pages that compete with the
//    production ones. The X-Robots-Tag header is the standard way to
//    control indexing without touching Yoast's own meta-tag output (avoids
//    ending up with two conflicting <meta name="robots"> tags on the page).
//    Scoped strictly to a "staging." hostname prefix, so this can never
//    affect production even though the same theme code deploys to both.
function adapt_noindex_staging_header() {
    if ( isset( $_SERVER['HTTP_HOST'] ) && 0 === strpos( $_SERVER['HTTP_HOST'], 'staging.' ) ) {
        header( 'X-Robots-Tag: noindex, nofollow' );
    }
}
add_action( 'send_headers', 'adapt_noindex_staging_header' );

// SECURITY 2026-09-23 (follow-up to §74): per-request CSP nonce, shared
// between the header sent on 'send_headers' (adapt_csp_header,
// below) and any markup rendered later in the same request that needs to
// echo the same value into a nonce="..." attribute (the script_loader_tag
// filter immediately below, and the raw <script> tags in header.php).
// Generated once per request via a static var so every caller gets the
// identical nonce; base64(16 random bytes) matches the CSP nonce-source
// grammar (base64-value characters only) with 128 bits of entropy.
function adapt_csp_nonce() {
    static $nonce = null;
    if ( null === $nonce ) {
        $nonce = base64_encode( random_bytes( 16 ) );
    }
    return $nonce;
}

// Adds the shared nonce to every script tag WordPress renders for a
// wp_enqueue_script()-registered handle (gsap-js, scrolltrigger-js,
// scrollmagic-js, lottie-player, lottie-interactivity,
// hubspot-forms-embed, utm-form-fields, main-js). Raw <script> tags that
// bypass the enqueue system entirely (GTM bootstrap, gtag.js, HubSpot's
// hs-script-loader in header.php) are NOT covered by this filter and are
// nonced by hand at their own tags instead. Guards against double-adding
// a nonce in case a handle's tag already carries one.
function adapt_add_nonce_to_enqueued_scripts( $tag, $handle ) {
    if ( false === strpos( $tag, ' nonce=' ) ) {
        $tag = str_replace( '<script ', '<script nonce="' . esc_attr( adapt_csp_nonce() ) . '" ', $tag );
    }
    return $tag;
}
add_filter( 'script_loader_tag', 'adapt_add_nonce_to_enqueued_scripts', 10, 2 );

// SECURITY 2026-09-23 (follow-up to S75/S80, closing the known
// wp_localize_script gap documented since S75): the filter above only
// covers <script src="..."> tags WordPress renders for
// wp_enqueue_script()-registered handles. wp_localize_script('main-js',
// 'ajaxobject', ...) instead prints a separate INLINE <script
// id="main-js-js-extra"> tag (the localized data itself), via a
// different WordPress core code path (WP_Scripts::print_extra_script()
// -> wp_print_inline_script_tag(), added in WP 5.7) that
// script_loader_tag never touches -- so that one tag has been shipping
// without a nonce since S75, a real (if narrow -- WordPress-generated,
// not attacker-influenced) gap in the CSP Report-Only script-src
// coverage. wp_inline_script_attributes is core's dedicated filter for
// exactly this: it fires for every inline <script> WordPress prints via
// the modern API, main-js's ajaxobject data included, with $id carrying
// the "{handle}-js-extra" identifier.
function adapt_add_nonce_to_inline_scripts( $attributes, $id ) {
    if ( ! isset( $attributes['nonce'] ) ) {
        $attributes['nonce'] = adapt_csp_nonce();
    }
    return $attributes;
}
add_filter( 'wp_inline_script_attributes', 'adapt_add_nonce_to_inline_scripts', 10, 2 );

// SECURITY 2026-09-23 (follow-up to §72): Content-Security-Policy in
// REPORT-ONLY mode. Deliberately not enforcing -- the Report-Only variant
// of this header never blocks anything, it only logs violations to the
// browser console (and to a reporting endpoint, if one is configured,
// which this doesn't set up yet). This exists purely to observe, over a
// real period of staging/production traffic, whether the allowlist below
// is actually complete before anyone considers switching to an enforcing
// policy.
//
// Origins below are everything found by grepping this theme's own PHP for
// external script/iframe/style URLs (cdnjs, unpkg, HubSpot forms/tracking,
// GTM, Vimeo, formcrafts). Two things this grep can't see, which is
// exactly why this stays Report-Only rather than enforcing: (1) ACF fields
// like 'formcrafts_code' let a content editor paste arbitrary third-party
// embed HTML/JS from wp-admin -- there is no way to enumerate every origin
// that could ever appear there from the theme code alone; (2) this theme
// uses inline <script>/<style> blocks throughout (GTM's own snippet,
// event handlers, the skip-link style added in §72), so 'unsafe-inline'
// is included for both directives below rather than attempting a nonce/
// hash-based policy blind.
// SECURITY 2026-09-24 (CSP enforcement prep, S91 -> widened here after
// live testing): S91 originally scoped this buffer to wp_head/wp_footer
// only, on the theory that the only non-enqueued script-src gaps were
// plugin-printed tags (cookie-notice, download-monitor) and that the main
// content loop's ACF-echoed embed fields (e.g. 'formcrafts_code') were too
// numerous and free-form to safely regex.
//
// Live testing after S91 found a concrete un-nonced <script> from
// templates/subscribe-components/_two-column-subscribe.php's
// get_sub_field('form_embed') -- a raw HubSpot embed snippet an editor
// pasted into wp-admin, region-specific host (js-ap1.hsforms.net) and all,
// rendered from page content at request time. Grepping for every similarly
// unescaped raw-HTML ACF echo across the theme (form_embed, form_code,
// hubspot_embed, hubspot_embed_code, speaker_form_script, formcrafts_code,
// registration_form_embed, and ~35 more differently-named fields) turned up
// the same pattern in nearly every major template file -- not one isolated
// gap but a sitewide one, impossible to close field-by-field (new ones can
// be added by any content editor at any time).
//
// So: widened from wp_head/wp_footer to the entire page response --
// buffering from as early as template_redirect (before any theme output
// starts) through shutdown (the last action WordPress fires, after
// wp_footer/admin-bar/everything) -- and running the same nonce-injection
// regex over the whole thing. This is the only tractable way to close this
// class of gap given how many distinct ACF fields it spans. Trade-off
// accepted deliberately: the regex can't distinguish a real <script> tag
// from the literal text "<script" appearing inside a JS string or JSON
// value elsewhere in the page; that's a known, small, and standard risk for
// this technique (the same one WordPress CSP-nonce plugins take on), judged
// acceptable against the alternative of ~40 individual, drift-prone
// per-field patches.
// SECURITY 2026-09-24 (S92 fix): the first version of this (manual
// ob_start() on template_redirect, manual ob_get_clean() on shutdown at
// PHP_INT_MAX) shipped and deployed but, live-checked, never actually
// modified anything -- the original un-nonced HTML was passing straight
// through untouched. Root cause: that approach assumes MY 'shutdown'
// callback is the one that ends up popping MY buffer off PHP's output-
// buffer stack, which depends on hook-priority ordering against whatever
// else on the site also touches output buffering (a caching or
// minification plugin doing its own full-page buffering is the likely
// culprit, though it can't be confirmed without access to what else is
// active) -- if anything else's shutdown-hooked code calls
// ob_get_clean()/ob_end_flush() on the stack before this theme's handler
// runs, it pops this buffer's raw content without ever invoking the nonce
// regex, and this handler's own ob_get_clean() afterward just gets back
// `false` (no buffer left), which the old code silently treated as a
// no-op. Exactly what was observed live.
//
// Fixed by using PHP's callback form of ob_start() instead of manually
// pairing start/end hooks: ob_start( $callback ) attaches the callback TO
// the buffer itself, so it fires automatically whenever that buffer is
// flushed by ANYONE -- WordPress core's own end-of-request
// wp_ob_end_flush_all() (hooked to 'shutdown' specifically to flush any
// buffer a theme/plugin left open), another plugin's ob_end_flush(), or
// this buffer's own natural end -- removing the dependency on hook-
// priority ordering against code this repo has no visibility into.
// PERFORMANCE (S138): Download Monitor enqueues its 26KB frontend stylesheet
// (handle 'dlm-frontend') as render-blocking CSS on every page. S107 left it
// alone because a download block can sit anywhere in ACF flexible content.
// This handles that concern exactly: every selector in that file was checked
// and each one requires a dlm class or ID (.dlm-*, #dlm_login_form,
// #dlm-no-access-modal) to match anything. So the stylesheet is removed only
// when the final page markup, ignoring <script> and <link> tags, contains no
// "dlm" at all. On any page that does render Download Monitor markup, the
// stylesheet stays exactly as before. Pages without it cannot change visually.
function adapt_strip_unused_dlm_css( $html ) {
    if ( false === strpos( $html, "id='dlm-frontend-css'" ) ) {
        return $html;
    }
    $markup = preg_replace( array( '#<script\b[^>]*>.*?</script>#is', '#<link\b[^>]*>#i' ), '', $html );
    if ( null === $markup || false !== stripos( $markup, 'dlm' ) ) {
        return $html;
    }
    $stripped = preg_replace( "#<link\b[^>]*\bid='dlm-frontend-css'[^>]*>\s*#i", '', $html, 1 );
    return ( null === $stripped ) ? $html : $stripped;
}

function adapt_start_script_nonce_buffer() {
    ob_start( 'adapt_apply_script_nonce_buffer' );
}
function adapt_apply_script_nonce_buffer( $html ) {
    if ( '' === $html ) {
        return $html;
    }
    $html  = adapt_strip_unused_dlm_css( $html );
    $nonce = esc_attr( adapt_csp_nonce() );
    return preg_replace_callback(
        '/<script(?![^>]*\bnonce=)([^>]*)>/i',
        function ( $matches ) use ( $nonce ) {
            return '<script nonce="' . $nonce . '"' . $matches[1] . '>';
        },
        $html
    );
}
add_action( 'template_redirect', 'adapt_start_script_nonce_buffer', 0 );

// SECURITY 2026-09-24 (S95 -- switching to ENFORCING): after S90-S94's
// investigation and live verification -- frame-src (app.formcrafts.com),
// connect-src (g.clarity.ms), and the full-page script-src nonce buffer
// (S91 through S93, S93 being the version that actually works, confirmed
// live in S94 on two different template types with no corruption found,
// including a direct JSON-LD parse check) -- switching this header from
// Content-Security-Policy-Report-Only to the enforcing
// Content-Security-Policy. This is a real behavior change: browsers that
// honor this header will now actually block anything that doesn't match
// the policy below, not just log it.
//
// Known, deliberately accepted residual risk, not closed by this work and
// not closeable from this repo: (1) plugin-injected inline scripts that
// live nowhere in this theme (HubSpot's own dataLayer bootstrap, Facebook
// Pixel base code, and similar -- documented in S90); (2) the nonce-buffer
// regex (below, adapt_apply_script_nonce_buffer) can't distinguish a real
// <script> tag from the literal text "<script" inside a JS string or JSON
// value elsewhere on some page nobody has specifically checked -- reduced,
// not eliminated, by the live checks in S94. If either of these ever
// surfaces as real breakage, the fastest safe rollback is reverting this
// header back to Content-Security-Policy-Report-Only (one-line change),
// which immediately stops blocking anything while this gets investigated.
function adapt_csp_header() {
    // S123 fix -- this header was firing on every request via send_headers,
    // including /wp-admin/ and /wp-login.php, but adapt_apply_script_nonce_buffer
    // (the thing that adds the matching nonce= to <script> tags so this
    // policy's strict-dynamic/nonce requirement doesn't just block them) only
    // runs on template_redirect, a front-end-only hook. Confirmed live: this
    // was silently blocking wp-admin's own scripts (Query Monitor's JS, and
    // almost certainly whatever inline script WordPress core or a plugin
    // outputs on wp-login.php for autofocus/layout), with no protective
    // benefit there since this policy was only ever designed and verified
    // against this theme's own front-end template output (S90-S95). Scoping
    // it to the front end only, same as the nonce buffer already is.
    if ( is_admin() || 'wp-login.php' === $GLOBALS['pagenow'] ) {
        return;
    }

    // SECURITY 2026-11-04 (CSP fix): live-checked on the adapt-intelligence
    // #bookdemo HubSpot form embed and found three gaps the S90-S95 allowlist
    // missed, all confirmed via actual browser console CSP violations rather
    // than guessed from the theme's own source -- that grep-based method
    // can't see what HubSpot's own hosted form JS pulls in at runtime once
    // it's loaded:
    // (1) connect-src was missing formcrafts.com itself (only script-src and
    //     frame-src had it) -- the embed's own JS fetches its sourcemap
    //     (embed.js.map) via XHR/fetch, which is a connect-src check, not
    //     script-src.
    // (2) connect-src was missing static.hsappstatic.net -- HubSpot's ads
    //     pixel script loader (loaded from an already-allowed HubSpot host)
    //     fetches its own sourcemap from this separate static asset host.
    // (3) frame-src was missing forms-ap1.hsforms.com -- the AP1-region
    //     HubSpot form embed renders inside an iframe from this host
    //     (distinct from forms.hsforms.com, which was already allowed
    //     nowhere in frame-src either, and is also added here since any
    //     non-AP1-region form embed would hit the same gap).

    // SECURITY 2026-12-04 (CSP fix): live-checked on the Private Event
    // Partnership page's HubSpot popup form and found a real, browser-
    // confirmed CSP violation: "Framing 'https://js-ap1.hsforms.net/'
    // violates ... frame-src". HubSpot's newer form-embed architecture
    // (the <div class="hs-form-frame"> + embed/{portalId}.js pattern, as
    // opposed to the classic .hs-form widget) renders the form inside an
    // <iframe src="https://js-ap1.hsforms.net/ui-forms-embed-components-app/
    // frame.html">, which frame-src must explicitly allow -- script-src
    // doesn't need the same addition because 'strict-dynamic' already lets
    // the nonced <script src="https://js-ap1.hsforms.net/forms/embed/...">
    // tag (and anything it dynamically loads) through; strict-dynamic has no
    // equivalent carve-out for frame-src, so the iframe needs its own entry.
    // Confirmed via direct network inspection (performance.getEntriesByType)
    // that this iframe is the only js-ap1.hsforms.net resource not already
    // covered.
    $csp = "default-src 'self'; "
        . "script-src 'self' 'unsafe-inline' 'unsafe-eval' 'strict-dynamic' 'nonce-" . adapt_csp_nonce() . "' https://cdnjs.cloudflare.com https://unpkg.com https://js.hsforms.net https://js.hs-scripts.com https://www.googletagmanager.com https://formcrafts.com; "
        . "style-src 'self' 'unsafe-inline'; "
        . "img-src 'self' data: https:; "
        . "font-src 'self' data: https://fonts.gstatic.com; "
        . "media-src 'self' https://player.vimeo.com https://*.vimeocdn.com; "
        . "frame-src 'self' https://player.vimeo.com https://vimeo.com https://formcrafts.com https://app.formcrafts.com https://www.googletagmanager.com https://forms-ap1.hsforms.com https://forms.hsforms.com https://js-ap1.hsforms.net; "
        . "connect-src 'self' https://js.hsforms.net https://forms.hsforms.com https://forms-ap1.hsforms.com https://formcrafts.com https://static.hsappstatic.net https://www.google.com https://stats.g.doubleclick.net https://ad.doubleclick.net https://analytics.google.com https://www.google-analytics.com https://px.ads.linkedin.com https://pixel-config.reddit.com https://alb.reddit.com https://*.clarity.ms https://content.hotjar.io https://vc.hotjar.io https://metrics.hotjar.io wss://ws.hotjar.com https://api-ap1.hubapi.com https://cta-ap1.hubspot.com https://forms-ap1.hscollectedforms.net;";
    header( "Content-Security-Policy: {$csp}" );
}
add_action( 'send_headers', 'adapt_csp_header' );
?>
