<?php
/**
 * Plugin Name:       Custom CSS
 * Plugin URI:        https://github.com/Interplay-Design/interplay-custom-css
 * Description:       Add global and per-block CSS by dropping files into uploads/custom-css/. No code edits required after install.
 * Version:           1.0.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Interplay Design Inc.
 * Author URI:        https://interplaycreative.com
 * License:           GPL v2 or later
 * Text Domain:       custom-css
 *
 * =============================================================================
 * WHAT THIS PLUGIN DOES
 * =============================================================================
 *
 * Two ways to add custom CSS to your site WITHOUT editing theme files:
 *
 *   1. GLOBAL CSS  — applies site-wide.
 *      File path:   wp-content/uploads/custom-css/global/style.css
 *
 *   2. PER-BLOCK CSS — applies only on pages where that block actually
 *      renders.
 *      File path:   wp-content/uploads/custom-css/blocks/{block-name}.css
 *      Naming:      Replace `/` with `-` in the block name. So
 *                   `core/button`     → `core-button.css`
 *                   `core/quote`      → `core-quote.css`
 *                   `mytheme/card`    → `mytheme-card.css`
 *
 * Because the files live under `wp-content/uploads/`, they survive theme
 * switches AND theme/plugin updates. Migrate the site to another host and
 * copy `uploads/` along with it — your custom CSS comes with it.
 *
 * =============================================================================
 * WHY THE FILTERS BELOW ARE NEEDED
 * =============================================================================
 *
 * WordPress doesn't auto-load arbitrary CSS files. To make a stylesheet
 * land on the page, we ENQUEUE it through one of WordPress's enqueue hooks.
 * This plugin uses three:
 *
 *   wp_enqueue_scripts          → fires while WordPress builds the asset
 *                                 list for the FRONT END (visitor's view).
 *
 *   enqueue_block_editor_assets → fires while WordPress builds the asset
 *                                 list for the BLOCK EDITOR (admin post
 *                                 editor view).
 *
 *   render_block                → fires PER BLOCK as WordPress renders post
 *                                 content. We use this so per-block CSS is
 *                                 only loaded on pages where that specific
 *                                 block actually appears (lazy loading).
 *
 * Read the comments above each `add_action()` / `add_filter()` call below
 * for the full story.
 *
 * =============================================================================
 */

// Refuse to run if loaded directly outside WordPress. Standard plugin guard.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


/* =============================================================================
 * PATH HELPERS
 *
 * Where do the user's editable CSS files live? Under `uploads/custom-css/`.
 * Two tiny helpers: one for the filesystem path (used to check whether a
 * file exists and to compute its mtime for cache-busting), and one for the
 * public URL (used when we tell the browser where to fetch the file).
 * ===========================================================================*/

/**
 * Absolute filesystem path to `wp-content/uploads/custom-css/`.
 * Used when we need to read or check files on disk.
 */
function custom_css_upload_dir() {
	$upload = wp_upload_dir();
	return trailingslashit( $upload['basedir'] ) . 'custom-css/';
}

/**
 * Public URL to `wp-content/uploads/custom-css/`.
 * Used when we hand a stylesheet URL to `wp_enqueue_style()`.
 */
function custom_css_upload_url() {
	$upload = wp_upload_dir();
	return trailingslashit( $upload['baseurl'] ) . 'custom-css/';
}

/**
 * Convert a block name like `core/button` to the filename slug
 * `core-button`. Slashes aren't legal in most filesystems and would
 * confuse URL handling, so we swap them for hyphens. This keeps both
 * core and third-party blocks (`vendor/block-name`) working uniformly.
 */
function custom_css_block_name_to_filename( $block_name ) {
	return str_replace( '/', '-', $block_name );
}


/* =============================================================================
 * GLOBAL CSS — front end
 *
 * Load `uploads/custom-css/global/style.css` on every front-end page.
 * Hook used: `wp_enqueue_scripts`. This is the canonical WordPress hook
 * for adding CSS / JS to the public-facing site. It fires on `wp_head`
 * (so styles print in `<head>`) and inside `wp_footer` (so any styles
 * we mark for footer print there).
 * ===========================================================================*/

function custom_css_enqueue_global() {

	$path = custom_css_upload_dir() . 'global/style.css';

	// Bail silently if the file isn't there yet. The plugin still works
	// fine; we just don't have a global override to load.
	if ( ! file_exists( $path ) ) {
		return;
	}

	wp_enqueue_style(
		'custom-css-global',                          // unique handle for this stylesheet
		custom_css_upload_url() . 'global/style.css', // public URL the browser fetches
		array(),                                      // no dependencies
		filemtime( $path )                            // cache-buster: the file's mtime
		                                              // changes every time the user saves
		                                              // the file, so the browser refetches
	);
}
add_action( 'wp_enqueue_scripts', 'custom_css_enqueue_global' );


/* =============================================================================
 * GLOBAL CSS — block editor
 *
 * Same file, but for the editor iframe so the author sees the same site-
 * wide tweaks while editing as visitors see on the front end.
 *
 * Hook: `enqueue_block_editor_assets`. This is WordPress's canonical hook
 * for adding CSS / JS to the block editor (the modern post / page editor
 * built on Gutenberg). It runs only on screens that load the editor.
 * ===========================================================================*/

function custom_css_enqueue_global_in_editor() {

	$path = custom_css_upload_dir() . 'global/style.css';
	if ( ! file_exists( $path ) ) {
		return;
	}

	wp_enqueue_style(
		'custom-css-global-editor',
		custom_css_upload_url() . 'global/style.css',
		array(),
		filemtime( $path )
	);
}
add_action( 'enqueue_block_editor_assets', 'custom_css_enqueue_global_in_editor' );


/* =============================================================================
 * PER-BLOCK CSS — front end (LAZY)
 *
 * For every block that renders on the page, check whether the user has a
 * matching CSS file at `uploads/custom-css/blocks/{filename}.css`. If yes,
 * enqueue it. If no, do nothing.
 *
 * Hook: `render_block`. This filter is invoked by `WP_Block::render()`
 * once per block during the page render. We don't change the block's
 * content — we just take the opportunity to enqueue the right stylesheet
 * for it. The block content is returned unchanged.
 *
 * Why this matters: a blog index page that doesn't include any
 * `core/button` blocks will never enqueue `core-button.css`. Smaller
 * payload, faster render, fewer HTTP requests. This is the "only loads
 * when used" half of the plugin's value proposition.
 * ===========================================================================*/

add_filter(
	'render_block',
	function ( $block_content, $block ) {

		// `$block` is the parsed block array. `blockName` is `core/button`,
		// `core/image`, `vendor/card`, etc. Sometimes (raw HTML, classic
		// content) it's empty — bail in that case so we don't try to
		// enqueue a CSS file named `-css`.
		$block_name = isset( $block['blockName'] ) ? $block['blockName'] : '';
		if ( $block_name === '' ) {
			return $block_content;
		}

		// `core/button` → `core-button` — see the helper for the why.
		$filename = custom_css_block_name_to_filename( $block_name );

		// Defense in depth: only allow the characters WordPress itself
		// permits in a block name (`[a-z0-9_-]`, plus our slash→dash swap).
		// `render_block` is a public filter that other code can invoke with
		// arbitrary `$block` arrays, so we don't rely solely on the core
		// block parser to keep traversal sequences (`../`, null bytes, etc.)
		// out of the path below. Strip anything else; bail if nothing's left.
		$filename = preg_replace( '/[^a-z0-9_-]/', '', $filename );
		if ( $filename === '' ) {
			return $block_content;
		}

		// Build the full filesystem path. If the file doesn't exist,
		// the user simply hasn't authored CSS for this block — bail.
		$path = custom_css_upload_dir() . 'blocks/' . $filename . '.css';
		if ( ! file_exists( $path ) ) {
			return $block_content;
		}

		// Build a unique handle for `wp_enqueue_style()`. WP de-dupes by
		// handle, so a page that has three `core/button` blocks will
		// still only enqueue `core-button.css` once.
		$handle = 'custom-css-block-' . $filename;

		// `wp_style_is( $handle, 'enqueued' )` returns true if we've
		// already enqueued this on the current request. Skip the work
		// the second + third + Nth time `render_block` fires for the
		// same block.
		if ( ! wp_style_is( $handle, 'enqueued' ) ) {
			wp_enqueue_style(
				$handle,
				custom_css_upload_url() . 'blocks/' . $filename . '.css',
				array(),
				filemtime( $path )
			);
		}

		// `render_block` is a filter — we MUST return the block content
		// unchanged. (If we returned an empty string, the block would
		// vanish from the page.)
		return $block_content;
	},
	10, // priority — default 10 is fine
	2   // accepted args — we use both $block_content and $block
);


/* =============================================================================
 * PER-BLOCK CSS — editor (eager)
 *
 * The editor doesn't fire `render_block` reliably (blocks are rendered
 * client-side by React, not by WP's PHP `WP_Block::render()` path). So in
 * the editor we just inject every per-block CSS file as inline-style on
 * `wp-block-library` — the core block-library handle that's always present
 * in the editor.
 *
 * This is "eager" — we load ALL per-block CSS files in the editor even
 * if the current post doesn't contain those blocks. Worst case: a few KB
 * of extra inline CSS. The author always sees an accurate preview.
 *
 * Hook: `enqueue_block_editor_assets`. Same hook as the global-CSS-in-
 * editor function above, just doing a different job.
 * ===========================================================================*/

function custom_css_inject_blocks_into_editor() {

	$blocks_dir = custom_css_upload_dir() . 'blocks/';
	if ( ! is_dir( $blocks_dir ) ) {
		return;
	}

	// glob() returns every .css file in the folder. For each one, read
	// the contents and append it as inline CSS to the core block-library
	// handle. The editor then renders blocks with those styles applied.
	foreach ( glob( $blocks_dir . '*.css' ) as $path ) {
		$css = file_get_contents( $path );
		if ( $css !== false && $css !== '' ) {
			wp_add_inline_style( 'wp-block-library', $css );
		}
	}
}
add_action( 'enqueue_block_editor_assets', 'custom_css_inject_blocks_into_editor' );


/* =============================================================================
 * ACTIVATION HOOK
 *
 * Runs once when the user clicks "Activate" on the plugin in
 * Plugins → Installed Plugins. Two jobs:
 *
 *   1. Create the directory structure under `uploads/` so the user has
 *      somewhere to drop their files immediately after install.
 *
 *   2. Copy the example CSS files that ship with the plugin (under
 *      `blocks-examples/`) into `uploads/custom-css/blocks/` so the user
 *      sees the plugin working out of the box. Existing files are NEVER
 *      overwritten — if the user has already authored their own version,
 *      we leave it alone.
 *
 * Use `register_activation_hook()` — WordPress's canonical way to fire
 * code on plugin activation. Pass `__FILE__` so WP knows which plugin
 * this hook belongs to.
 * ===========================================================================*/

function custom_css_activate() {

	$base = custom_css_upload_dir();

	// `wp_mkdir_p` is WordPress's recursive mkdir helper. Safe to call
	// when the directory already exists (no-op in that case).
	wp_mkdir_p( $base . 'global' );
	wp_mkdir_p( $base . 'blocks' );

	// Where do the example files live in the plugin? `plugin_dir_path()`
	// returns the absolute filesystem path of the directory containing
	// this PHP file, with trailing slash.
	$examples_dir = plugin_dir_path( __FILE__ ) . 'blocks-examples/';
	if ( ! is_dir( $examples_dir ) ) {
		return;
	}

	// Copy each example file into uploads, ONLY if the destination
	// doesn't already exist. This makes activation idempotent (safe to
	// deactivate and reactivate without clobbering user edits).
	foreach ( glob( $examples_dir . '*.css' ) as $source ) {
		$dest = $base . 'blocks/' . basename( $source );
		if ( ! file_exists( $dest ) ) {
			copy( $source, $dest );
		}
	}
}
register_activation_hook( __FILE__, 'custom_css_activate' );
