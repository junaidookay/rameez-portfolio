<?php
/**
 * Theme setup and asset loading for Rameez Portfolio
 */
if (!defined('ABSPATH')) { exit; }

add_action('after_setup_theme', function() {
  add_theme_support('title-tag');
  add_theme_support('post-thumbnails');
  add_theme_support('wp-block-styles');
  add_theme_support('editor-styles');
  add_theme_support('appearance-tools');

  register_nav_menus([
    'primary' => __('Primary Menu', 'rameez-portfolio'),
  ]);

  // Use the same CSS in the editor to approximate frontend
  add_editor_style('assets/css/main.css');
});

add_action('wp_enqueue_scripts', function() {
  $css_path = get_stylesheet_directory() . '/assets/css/main.css';
  $css_uri  = get_stylesheet_directory_uri() . '/assets/css/main.css';
  $ver      = file_exists($css_path) ? filemtime($css_path) : null;
  wp_enqueue_style('rameez-portfolio-main', $css_uri, [], $ver);

  // Enqueue small CSS shim to cover utilities when Tailwind rebuild is not available
  $shim_path = get_stylesheet_directory() . '/assets/css/shims.css';
  if (file_exists($shim_path)) {
    $shim_uri = get_stylesheet_directory_uri() . '/assets/css/shims.css';
    $shim_ver = filemtime($shim_path);
    wp_enqueue_style('rameez-portfolio-shims', $shim_uri, ['rameez-portfolio-main'], $shim_ver);
  }

  // Ensure theme root style.css loads for overrides (e.g., alignfull and margin fixes)
  $style_path = get_stylesheet_directory() . '/style.css';
  if (file_exists($style_path)) {
    $style_uri = get_stylesheet_uri();
    $style_ver = filemtime($style_path);
    $deps = ['rameez-portfolio-main'];
    if (file_exists($shim_path)) {
      $deps[] = 'rameez-portfolio-shims';
    }
    wp_enqueue_style('rameez-portfolio-style', $style_uri, $deps, $style_ver);
  }
});

// Register block pattern category for project pages
add_action('init', function(){
  if ( function_exists('register_block_pattern_category') ) {
    register_block_pattern_category('rameez-portfolio', [ 'label' => __('Rameez Portfolio', 'rameez-portfolio') ]);
  }
});

// Temporary admin utility: Reset block template overrides for this theme.
// Adds a Tools submenu that deletes all wp_template and wp_template_part posts
// assigned to the current theme (taxonomy wp_theme), with nonce + capability checks.
add_action('admin_menu', function() {
  add_submenu_page(
    'tools.php',
    __('Reset Theme Templates', 'rameez-portfolio'),
    __('Reset Theme Templates', 'rameez-portfolio'),
    'manage_options',
    'rp-reset-templates',
    'rp_render_reset_templates_page',
    99
  );
});

function rp_render_reset_templates_page() {
  if (!current_user_can('manage_options')) {
    wp_die(__('You do not have sufficient permissions to access this page.', 'rameez-portfolio'));
  }

  $theme_slug = get_stylesheet();
  $count = rp_count_theme_template_overrides($theme_slug);
  $done   = isset($_GET['rp_reset_done']) ? intval($_GET['rp_reset_done']) : 0;
  ?>
  <div class="wrap">
    <h1><?php echo esc_html__('Reset Theme Templates', 'rameez-portfolio'); ?></h1>
    <p><?php echo esc_html__('This will permanently delete any customized block templates and template parts stored in the database for the current theme. Your theme files remain unchanged.', 'rameez-portfolio'); ?></p>
    <p><strong><?php echo esc_html__('Current theme:', 'rameez-portfolio'); ?></strong> <?php echo esc_html($theme_slug); ?></p>
    <p><strong><?php echo esc_html__('Overrides found:', 'rameez-portfolio'); ?></strong> <?php echo intval($count); ?></p>
    <?php if ($done > 0): ?>
      <div class="notice notice-success"><p><?php echo esc_html(sprintf(__('Deleted %d overrides.', 'rameez-portfolio'), $done)); ?></p></div>
    <?php endif; ?>
    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
      <?php wp_nonce_field('rp_reset_templates_action'); ?>
      <input type="hidden" name="action" value="rp_reset_templates" />
      <?php submit_button(__('Delete Overrides Now', 'rameez-portfolio'), 'primary'); ?>
    </form>
  </div>
  <?php
}

add_action('admin_post_rp_reset_templates', function() {
  if (!current_user_can('manage_options')) {
    wp_die(__('You do not have sufficient permissions to perform this action.', 'rameez-portfolio'));
  }
  check_admin_referer('rp_reset_templates_action');

  $theme_slug = get_stylesheet();
  $deleted = rp_delete_theme_template_overrides($theme_slug);

  wp_safe_redirect(add_query_arg(['page' => 'rp-reset-templates', 'rp_reset_done' => $deleted], admin_url('tools.php')));
  exit;
});

function rp_count_theme_template_overrides($theme_slug) {
  $q = new WP_Query([
    'post_type' => ['wp_template', 'wp_template_part'],
    'posts_per_page' => -1,
    'fields' => 'ids',
    'tax_query' => [[
      'taxonomy' => 'wp_theme',
      'field'    => 'slug',
      'terms'    => $theme_slug,
    ]],
    'no_found_rows' => true,
  ]);
  return intval($q->post_count);
}

function rp_delete_theme_template_overrides($theme_slug) {
  $q = new WP_Query([
    'post_type' => ['wp_template', 'wp_template_part'],
    'posts_per_page' => -1,
    'fields' => 'ids',
    'tax_query' => [[
      'taxonomy' => 'wp_theme',
      'field'    => 'slug',
      'terms'    => $theme_slug,
    ]],
    'no_found_rows' => true,
  ]);

  $deleted = 0;
  if ($q->have_posts()) {
    foreach ($q->posts as $post_id) {
      if (wp_delete_post($post_id, true)) {
        $deleted++;
      }
    }
  }
  return $deleted;
}

add_filter('render_block', 'rp_dedupe_template_parts', 10, 2);

// Runtime-safe normalizer for theme asset URLs to prevent duplicated host prefixes
if (!function_exists('rp_normalize_theme_asset_urls')) {
  function rp_normalize_theme_asset_urls($content) {
    if (!is_string($content) || $content === '') { return $content; }

    $base = trailingslashit( get_stylesheet_directory_uri() );
    $placeholder = '__RP_THEME_BASE__/';

    // 1) Collapse any absolute theme paths (any host) to placeholder (ensure trailing slash)
    $abs_pattern = '#https?://[^\s]+/wp-content/themes/rameez-portfolio/?#i';
    $content = preg_replace($abs_pattern, $placeholder, $content);

    // 2) Collapse any root-relative theme paths to placeholder
    $content = str_replace('/wp-content/themes/rameez-portfolio/', $placeholder, $content);
    $content = str_replace('/wp-content/themes/rameez-portfolio', rtrim($placeholder, '/'), $content);

    // 3) Expand placeholder to the active theme base (idempotent on repeated calls)
    $content = str_replace([ $placeholder, rtrim($placeholder, '/') ], $base, $content);

    return $content;
  }
}
add_filter('render_block', function($content, $block){
  if (!is_string($content) || $content === '') { return $content; }
  return rp_normalize_theme_asset_urls($content);
}, 9, 2);

add_filter('the_content', function($content){
  if (!is_string($content) || $content === '') { return $content; }
  return rp_normalize_theme_asset_urls($content);
}, 9);

function rp_dedupe_template_parts($content, $block) {
  // Safety: do nothing in admin, REST, or AJAX contexts
  if (is_admin() || (function_exists('wp_doing_ajax') && wp_doing_ajax()) || (defined('REST_REQUEST') && REST_REQUEST)) {
    return $content;
  }

  // Debug bypass: add ?rp_nodedupe=1 to URL to disable this filter temporarily
  if (!empty($_GET['rp_nodedupe'])) {
    return $content;
  }

  // Ensure $block is an array before accessing offsets
  if (!is_array($block)) {
    return $content;
  }

  static $rendered = [];
  static $main_seen = false;

  // 1) Deduplicate specific template parts that sometimes get inserted twice
  if (isset($block['blockName']) && $block['blockName'] === 'core/template-part') {
    $slug = isset($block['attrs']['slug']) ? $block['attrs']['slug'] : '';
    $dedupe_slugs = ['footer', 'site-header', 'header'];
    if (in_array($slug, $dedupe_slugs, true)) {
      if (!empty($rendered[$slug])) {
        return '';
      }
      $rendered[$slug] = true;
    }
  }

  // 2) Deduplicate multiple <main> wrappers on the front page (regardless of block type)
  if (function_exists('is_front_page') && is_front_page() && is_string($content)) {
    // Heuristic: match blocks that render a <main ... class="...wp-block-group...">
    $renders_main = (stripos($content, '<main') !== false) && (stripos($content, 'wp-block-group') !== false);
    if ($renders_main) {
      if ($main_seen) {
        // Suppress any subsequent <main> wrapper (prevents duplicate hero/page content)
        return '';
      }
      $main_seen = true;
    }
  }

  return $content;
}


/**
 * Register Portfolio custom post type and Portfolio Category taxonomy
 * - CPT slug: portfolio (archive at /work)
 * - Taxonomy slug: portfolio_category (terms at /work-category/{term})
 */
add_action('init', function() {
  // Portfolio CPT
  register_post_type('portfolio', [
    'labels' => [
      'name'               => __('Portfolio', 'rameez-portfolio'),
      'singular_name'      => __('Project', 'rameez-portfolio'),
      'add_new'            => __('Add New', 'rameez-portfolio'),
      'add_new_item'       => __('Add New Project', 'rameez-portfolio'),
      'edit_item'          => __('Edit Project', 'rameez-portfolio'),
      'new_item'           => __('New Project', 'rameez-portfolio'),
      'view_item'          => __('View Project', 'rameez-portfolio'),
      'search_items'       => __('Search Projects', 'rameez-portfolio'),
      'not_found'          => __('No projects found', 'rameez-portfolio'),
      'not_found_in_trash' => __('No projects found in Trash', 'rameez-portfolio'),
      'all_items'          => __('All Projects', 'rameez-portfolio'),
      'archives'           => __('Project Archives', 'rameez-portfolio'),
      'menu_name'          => __('Portfolio', 'rameez-portfolio'),
    ],
    'public'             => true,
    'has_archive'        => true,
    'rewrite'            => ['slug' => 'work', 'with_front' => false],
    'supports'           => ['title', 'editor', 'thumbnail', 'excerpt', 'revisions'],
    'show_in_rest'       => true,
    'menu_position'      => 20,
    'menu_icon'          => 'dashicons-portfolio',
    'publicly_queryable' => true,
    'show_ui'            => true,
    'show_in_nav_menus'  => true,
  ]);

  // Portfolio Category taxonomy
  register_taxonomy('portfolio_category', ['portfolio'], [
    'labels' => [
      'name'              => __('Portfolio Categories', 'rameez-portfolio'),
      'singular_name'     => __('Portfolio Category', 'rameez-portfolio'),
      'search_items'      => __('Search Categories', 'rameez-portfolio'),
      'all_items'         => __('All Categories', 'rameez-portfolio'),
      'parent_item'       => __('Parent Category', 'rameez-portfolio'),
      'parent_item_colon' => __('Parent Category:', 'rameez-portfolio'),
      'edit_item'         => __('Edit Category', 'rameez-portfolio'),
      'update_item'       => __('Update Category', 'rameez-portfolio'),
      'add_new_item'      => __('Add New Category', 'rameez-portfolio'),
      'new_item_name'     => __('New Category Name', 'rameez-portfolio'),
      'menu_name'         => __('Categories', 'rameez-portfolio'),
    ],
    'hierarchical'      => true,
    'public'            => true,
    'show_ui'           => true,
    'show_admin_column' => true,
    'show_in_rest'      => true,
    'rewrite'           => ['slug' => 'work-category', 'with_front' => false],
  ]);
});

// Flush rewrites when theme is switched to ensure CPT/tax URLs work immediately
add_action('after_switch_theme', function() {
  if (function_exists('flush_rewrite_rules')) {
    flush_rewrite_rules();
  }
});

// One-time content seeding for 12 Portfolio projects using bundled images
add_action('init', 'rp_maybe_seed_portfolio_content');
function rp_maybe_seed_portfolio_content() {
  // Only run once
  if (get_option('rp_seeded_portfolio_v1')) {
    return;
  }
  // Safety: ensure CPT and taxonomy exist
  if (!post_type_exists('portfolio') || !taxonomy_exists('portfolio_category')) {
    return;
  }
  $created = rp_seed_portfolio_projects();
  if ($created > 0) {
    update_option('rp_seeded_portfolio_v1', 1, true);
  }
}

function rp_seed_portfolio_projects() {
  $base_rel = 'Rameez Assets/All Work Page Portfolio/';

  // Ensure base categories exist and get their term IDs
  $categories = [
    'SAAS',
    'NON-PROFIT',
    'ENTERTAINMENT',
    'FINTECH',
    'FINTECH SAAS',
    'E-COMMERCE SAAS',
  ];
  $term_ids = [];
  foreach ($categories as $cat_name) {
    $term = term_exists($cat_name, 'portfolio_category');
    if (!$term) {
      $term = wp_insert_term($cat_name, 'portfolio_category');
    }
    if (!is_wp_error($term)) {
      $term_ids[strtoupper($cat_name)] = intval(is_array($term) ? $term['term_id'] : $term);
    }
  }

  // Define projects: title, image (relative to theme), and category labels
  $projects = [
    ['title' => 'HIVE STRATEGY',             'image' => $base_rel . 'hive-strategy-card.png',      'cats' => ['SAAS']],
    ['title' => 'FURRY FELONS',              'image' => $base_rel . 'furry-felons-card.png',       'cats' => ['NON-PROFIT']],
    ['title' => 'WORKOUT ONLINE',            'image' => $base_rel . 'workout-online-card.png',     'cats' => ['SAAS']],
    ['title' => 'TASKWISE',                  'image' => $base_rel . 'taskwise-card.png',           'cats' => ['SAAS']],
    ['title' => 'ZONINGO',                   'image' => $base_rel . 'Zoningo-portfolio.png',       'cats' => ['ENTERTAINMENT']],
    ['title' => 'JACKCREDIT',                'image' => $base_rel . 'JACKCREDIT.png',              'cats' => ['FINTECH SAAS']],
    ['title' => 'LUMINOUS',                  'image' => $base_rel . 'LUMINOUS.png',                'cats' => ['E-COMMERCE SAAS']],
    ['title' => 'MARSAANA COMMUNICATIONS',   'image' => $base_rel . 'MARSAANA COMMUNICATIONS.png', 'cats' => ['SAAS']],
    ['title' => 'TRANSACUMEN',               'image' => $base_rel . 'TRANSACUMEN.png',             'cats' => ['FINTECH']],
    ['title' => 'HERITAGE FI',               'image' => $base_rel . 'HERITAGE-FI.png',             'cats' => ['FINTECH']],
    ['title' => 'INFINITY1 LOANS',           'image' => $base_rel . 'INFINITY1 LOANS.png',         'cats' => ['FINTECH']],
    ['title' => 'WORKOUT ONLINE (ALT)',      'image' => $base_rel . 'WORKOUT ONLINE.png',          'cats' => ['SAAS']],
  ];

  $created = 0;
  foreach ($projects as $p) {
    $title = isset($p['title']) ? $p['title'] : '';
    $image_rel = isset($p['image']) ? $p['image'] : '';
    $cats = isset($p['cats']) ? (array) $p['cats'] : [];

    if (!$title || !$image_rel) { continue; }

    // Avoid duplicates: skip if a portfolio with this exact title exists
    $existing = get_page_by_title($title, OBJECT, 'portfolio');
    if ($existing && $existing->ID) {
      continue;
    }

    // Create the post
    $post_id = wp_insert_post([
      'post_type'   => 'portfolio',
      'post_status' => 'publish',
      'post_title'  => $title,
      'post_name'   => sanitize_title($title),
      'post_content'=> function_exists('rp_get_project_pattern_content') ? rp_get_project_pattern_content() : '',
      'post_excerpt'=> '',
    ], true);

    if (is_wp_error($post_id) || !$post_id) {
      continue;
    }

    // Assign taxonomy terms
    $assign_term_ids = [];
    foreach ($cats as $c) {
      $key = strtoupper($c);
      if (isset($term_ids[$key])) {
        $assign_term_ids[] = $term_ids[$key];
      } else {
        // Create on the fly if missing
        $t = term_exists($c, 'portfolio_category');
        if (!$t) { $t = wp_insert_term($c, 'portfolio_category'); }
        if (!is_wp_error($t)) {
          $assign_term_ids[] = intval(is_array($t) ? $t['term_id'] : $t);
        }
      }
    }
    if (!empty($assign_term_ids)) {
      wp_set_object_terms($post_id, $assign_term_ids, 'portfolio_category');
    }

    // Import image from theme folder and set as featured image
    $attachment_id = rp_import_theme_image_as_attachment($image_rel, $title . ' cover');
    if ($attachment_id) {
      set_post_thumbnail($post_id, $attachment_id);
    }

    $created++;
  }

  return $created;
}

function rp_import_theme_image_as_attachment($relative_path, $alt = '') {
  $abs = trailingslashit(get_stylesheet_directory()) . ltrim($relative_path, '/\\');
  if (!file_exists($abs) || !is_readable($abs)) {
    return 0;
  }

  $upload_dir = wp_upload_dir();
  if (!empty($upload_dir['error'])) {
    return 0;
  }

  // Prepare destination path
  wp_mkdir_p($upload_dir['path']);
  $filename = wp_unique_filename($upload_dir['path'], basename($abs));
  $new_path = trailingslashit($upload_dir['path']) . $filename;

  // Copy file contents
  $contents = file_get_contents($abs);
  if ($contents === false) { return 0; }
  $written = file_put_contents($new_path, $contents);
  if ($written === false) { return 0; }

  $filetype = wp_check_filetype($filename, null);

  // Create attachment post
  $attachment = [
    'post_mime_type' => $filetype['type'] ?: 'image/png',
    'post_title'     => pathinfo($filename, PATHINFO_FILENAME),
    'post_content'   => '',
    'post_status'    => 'inherit',
  ];
  $attach_id = wp_insert_attachment($attachment, $new_path);
  if (is_wp_error($attach_id) || !$attach_id) {
    return 0;
  }

  // Generate attachment metadata (sizes, etc.)
  require_once ABSPATH . 'wp-admin/includes/image.php';
  $attach_data = wp_generate_attachment_metadata($attach_id, $new_path);
  if (!is_wp_error($attach_data) && !empty($attach_data)) {
    wp_update_attachment_metadata($attach_id, $attach_data);
  }

  if ($alt) {
    update_post_meta($attach_id, '_wp_attachment_image_alt', sanitize_text_field($alt));
  }

  return $attach_id;
}

/**
 * Register Website URL meta field for Portfolio projects
 */
add_action('init', function() {
  register_meta('post', 'portfolio_website_url', [
    'type'         => 'string',
    'description'  => 'External website URL for this portfolio project',
    'single'       => true,
    'show_in_rest' => true,
    'object_subtype' => 'portfolio',
  ]);
});

// Add meta box for Website URL in admin
add_action('add_meta_boxes', function() {
  add_meta_box(
    'portfolio_website_url',
    __('Project Website URL', 'rameez-portfolio'),
    'rp_portfolio_website_url_meta_box',
    'portfolio',
    'side',
    'default'
  );
});

function rp_portfolio_website_url_meta_box($post) {
  $value = get_post_meta($post->ID, 'portfolio_website_url', true);
  wp_nonce_field('portfolio_website_url_nonce', 'portfolio_website_url_nonce');
  echo '<input type="url" name="portfolio_website_url" value="' . esc_attr($value) . '" style="width:100%;" placeholder="https://example.com" />';
  echo '<p class="description">' . __('Enter the external website URL for this project (used in "Visit Website" banner link).', 'rameez-portfolio') . '</p>';
}

// Save Website URL meta
add_action('save_post', function($post_id) {
  if (!isset($_POST['portfolio_website_url_nonce']) || !wp_verify_nonce($_POST['portfolio_website_url_nonce'], 'portfolio_website_url_nonce')) {
    return;
  }
  if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) return;
  if (!current_user_can('edit_post', $post_id)) return;
  if (get_post_type($post_id) !== 'portfolio') return;

  if (isset($_POST['portfolio_website_url'])) {
    $url = esc_url_raw($_POST['portfolio_website_url']);
    update_post_meta($post_id, 'portfolio_website_url', $url);
  }
});

/**
 * Get the next portfolio project (chronologically)
 */
function rp_get_next_portfolio_project($current_post_id = null) {
  if (!$current_post_id) {
    global $post;
    $current_post_id = $post ? $post->ID : 0;
  }
  
  if (!$current_post_id) return null;
  
  $current_post = get_post($current_post_id);
  if (!$current_post || $current_post->post_type !== 'portfolio') return null;
  
  $next = get_posts([
    'post_type'      => 'portfolio',
    'posts_per_page' => 1,
    'post_status'    => 'publish',
    'date_query'     => [
      [
        'after'     => $current_post->post_date,
        'inclusive' => false,
      ]
    ],
    'orderby'        => 'date',
    'order'          => 'ASC',
    'post__not_in'   => [$current_post_id],
  ]);
  
  // If no next post found, get the first portfolio project (loop around)
  if (empty($next)) {
    $next = get_posts([
      'post_type'      => 'portfolio',
      'posts_per_page' => 1,
      'post_status'    => 'publish',
      'orderby'        => 'date',
      'order'          => 'ASC',
      'post__not_in'   => [$current_post_id],
    ]);
  }
  
  return !empty($next) ? $next[0] : null;
}

/**
 * Helper: Get the Project Page Pattern content (resolved markup)
 * Falls back to empty string if not available.
 */
function rp_get_project_pattern_content() {
  // Preferred: if the pattern is registered, pull it from the registry
  if ( class_exists('WP_Block_Patterns_Registry') ) {
    $registry = WP_Block_Patterns_Registry::get_instance();
    $pattern  = $registry->get_registered('rameez-portfolio/project-page');
    if ( is_array($pattern) && !empty($pattern['content']) ) {
      return (string) $pattern['content'];
    }
  }
  // Fallback: include the pattern file and capture its output
  $pattern_path = get_theme_file_path('patterns/project-page-pattern.php');
  if ( file_exists($pattern_path) ) {
    ob_start();
    include $pattern_path;
    return (string) ob_get_clean();
  }
  return '';
}

/**
 * Helper: Get the Luminous Project Pattern content (resolved markup)
 * Prefer registry; fallback to including patterns/luminous-project-pattern.php
 */
function rp_get_luminous_pattern_content() {
  if ( class_exists('WP_Block_Patterns_Registry') ) {
    $registry = WP_Block_Patterns_Registry::get_instance();
    $pattern  = $registry->get_registered('rameez-portfolio/luminous-project');
    if ( is_array($pattern) && !empty($pattern['content']) ) {
      return (string) $pattern['content'];
    }
  }
  $pattern_path = get_theme_file_path('patterns/luminous-project-pattern.php');
  if ( file_exists($pattern_path) ) {
    ob_start();
    include $pattern_path;
    return (string) ob_get_clean();
  }
  return '';
}

/**
 * One-time backfill: Insert Project Page Pattern into any existing Portfolio posts with empty content
 */
add_action('init', function(){
  // Only run once
  if ( get_option('rp_backfilled_portfolio_pattern_v1') ) {
    return;
  }
  if ( !post_type_exists('portfolio') ) { return; }

  // Get pattern content once
  $content = rp_get_project_pattern_content();
  if ( $content === '' ) { return; }

  $q = new WP_Query([
    'post_type'      => 'portfolio',
    'post_status'    => 'any',
    'posts_per_page' => -1,
    'fields'         => 'ids',
  ]);
  if ( $q->have_posts() ) {
    foreach ( $q->posts as $pid ) {
      $existing = get_post( $pid );
      if ( !$existing ) { continue; }
      $has_content = trim( wp_strip_all_tags( (string) $existing->post_content ) ) !== '';
      if ( $has_content ) { continue; }
      // Update post with pattern content
      wp_update_post([
        'ID'           => $pid,
        'post_content' => $content,
      ]);
    }
  }

  update_option('rp_backfilled_portfolio_pattern_v1', 1, true);
}, 20);

/**
 * Shortcode: [rp_portfolio_banner_link]
 * Outputs the absolute positioned overlay link for the banner using the project's Website URL meta
 */
add_shortcode('rp_portfolio_banner_link', function($atts = [], $content = null){
  if (!function_exists('get_post_meta')) return '';
  $post_id = get_the_ID();
  if (!$post_id) return '';
  $url = get_post_meta($post_id, 'portfolio_website_url', true);
  $href = $url ? esc_url($url) : '#';
  $label = esc_html__('Visit Website', 'rameez-portfolio');
  return '<a href="' . $href . '" target="_blank" rel="noopener" data-cursor="visit" class="absolute inset-0 z-10"><span class="sr-only">' . $label . '</span></a>';
});

/**
 * Shortcode: [rp_portfolio_up_next]
 * Renders the Up Next tile: image linking to next chronological portfolio project and its title
 */
add_shortcode('rp_portfolio_up_next', function($atts = [], $content = null){
  if (!function_exists('rp_get_next_portfolio_project')) return '';
  $current_id = get_the_ID();
  $next = rp_get_next_portfolio_project($current_id);
  if (!$next) {
    return '<div class="opacity-60">' . esc_html__('No next project available.', 'rameez-portfolio') . '</div>';
  }
  $href  = esc_url(get_permalink($next));
  $title = esc_html(get_the_title($next));
  $thumb = get_the_post_thumbnail_url($next, 'full');
  $img   = $thumb ? '<img src="' . esc_url($thumb) . '" alt="' . $title . '" class="relative z-0 w-full h-full object-cover"/>' : '';
  $label = esc_html__('Visit Website', 'rameez-portfolio');
  
  // Build category list (Portfolio Category taxonomy) to show under the title
  $cat_text = '';
  if (function_exists('get_the_terms')) {
    $terms = get_the_terms($next, 'portfolio_category');
    if ($terms && !is_wp_error($terms)) {
      $names = array_filter(array_map(function($t){ return is_object($t) && isset($t->name) ? wp_strip_all_tags($t->name) : ''; }, $terms));
      if (!empty($names)) {
        $cat_text = esc_html(implode(', ', $names));
      }
    }
  }
  $html  = '';
  // Use a block container (not an <a>) to avoid invalid markup if WP wraps shortcode in <p>
  $html .= '<div class="relative overflow-hidden up-next-tile" style="height:808px;border-radius:30px;">';
  $html .= $img;
  // Bottom-left title overlay (above the image)
  $html .= '<div class="absolute left-6 bottom-6 md:left-8 md:bottom-8 lg:left-10 lg:bottom-10 pointer-events-none" style="z-index:10;">';
  $html .= '<h4 class="s m-0 text-white font-bold" style="color:#FFF; font-family: Larsseit, system-ui, -apple-system, \'Segoe UI\', Roboto, Helvetica, Arial, sans-serif; font-size:40px; font-style:normal; font-weight:700; line-height:normal; text-shadow: 0 1px 2px rgba(0,0,0,0.6), 0 2px 8px rgba(0,0,0,0.35), 0 0 18px rgba(0,0,0,0.35);">' . $title . '</h4>';
  if ($cat_text !== '') {
    $html .= '<div class="mt-1" style="color:#FFF; opacity:0.8; font-family: Larsseit, system-ui, -apple-system, \'Segoe UI\', Roboto, Helvetica, Arial, sans-serif; font-size:24px; font-style:normal; font-weight:400; line-height:normal; text-shadow: 0 1px 2px rgba(0,0,0,0.55), 0 2px 6px rgba(0,0,0,0.3), 0 0 14px rgba(0,0,0,0.3);">' . $cat_text . '</div>';
  }
  $html .= '</div>';
  // Full-tile clickable overlay link
  $html .= '<a href="' . $href . '" data-cursor="visit" class="absolute inset-0 z-20"><span class="sr-only">' . $label . '</span></a>';
  $html .= '</div>';
  return $html;
});

/**
 * Helper: Normalize legacy padding and alignment in saved block content for Portfolio posts
 * TEMPORARILY DISABLED - uncomment when content normalization is needed again
 */
function rp_normalize_portfolio_block_content($content) {
  if (!is_string($content) || $content === '') { return $content; }

  $updated = $content;

  // Normalize legacy 80px side paddings (left/right) only
  $updated = str_replace([
    'padding-left:80px',
    'padding-right:80px',
  ], [
    'padding-left:0',
    'padding-right:0',
  ], $updated);

  // Ensure the top black wrapper group is full-width by adding alignfull to its class
  // Support both #000000 and #0d0d0d variants
  $updated = preg_replace(
    '/<div class="wp-block-group"\s+style="([^"]*background-color:#(?:000000|0d0d0d)[^\"]*)">/i',
    '<div class="wp-block-group alignfull" style="$1">',
    $updated
  );

  // Ensure core/group with background color has the has-background class (prevents editor validation errors)
  // Case 1: class then style
  $updated = preg_replace_callback(
    '/<div\s+class="([^"]*\bwp-block-group\b[^"]*)"\s+style="([^"]*background-color\s*:[^\"]*)"/i',
    function($m){
      $class = $m[1];
      $style = $m[2];
      if (stripos($class, 'has-background') === false) {
        $class .= ' has-background';
      }
      return '<div class="' . $class . '" style="' . $style . '"';
    },
    $updated
  );
  // Case 2: style then class
  $updated = preg_replace_callback(
    '/<div\s+style="([^"]*background-color\s*:[^\"]*)"\s+class="([^"]*\bwp-block-group\b[^"]*)"/i',
    function($m){
      $style = $m[1];
      $class = $m[2];
      if (stripos($class, 'has-background') === false) {
        $class .= ' has-background';
      }
      return '<div style="' . $style . '" class="' . $class . '"';
    },
    $updated
  );

  return $updated;
}

/**
 * TEMPORARILY DISABLED: Render-time safety net
 * Uncomment when you need automatic content fixes on the frontend
 */
/*
add_filter('the_content', function($content) {
  if (is_admin()) { return $content; }
  if (function_exists('is_singular') && is_singular('portfolio')) {
    return rp_normalize_portfolio_block_content($content);
  }
  return $content;
}, 12);
*/

/**
 * Admin Tool: Migrate Project Pages
 * Scans all Portfolio posts and permanently updates saved content
 */
add_action('admin_menu', function() {
  add_submenu_page(
    'tools.php',
    __('Migrate Project Pages', 'rameez-portfolio'),
    __('Migrate Project Pages', 'rameez-portfolio'),
    'manage_options',
    'rp-migrate-projects',
    'rp_render_migrate_projects_page',
    100
  );
});

function rp_render_migrate_projects_page() {
  if (!current_user_can('manage_options')) {
    wp_die(__('You do not have sufficient permissions to access this page.', 'rameez-portfolio'));
  }

  $done   = isset($_GET['rp_migrate_done']) ? intval($_GET['rp_migrate_done']) : 0;
  $scanned = isset($_GET['rp_migrate_scanned']) ? intval($_GET['rp_migrate_scanned']) : 0;
  ?>
  <div class="wrap">
    <h1><?php echo esc_html__('Migrate Project Pages', 'rameez-portfolio'); ?></h1>
    <p><?php echo esc_html__('Update existing Project pages to the latest layout: remove 80px side paddings and set the top wrapper to Full width.', 'rameez-portfolio'); ?></p>
    <?php if ($done > 0): ?>
      <div class="notice notice-success"><p><?php echo esc_html( sprintf(__('Updated %d of %d posts.', 'rameez-portfolio'), $done, max($done, $scanned)) ); ?></p></div>
    <?php endif; ?>
    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
      <?php wp_nonce_field('rp_migrate_projects_action'); ?>
      <input type="hidden" name="action" value="rp_migrate_projects" />
      <?php submit_button(__('Run Migration Now', 'rameez-portfolio'), 'primary'); ?>
    </form>
  </div>
  <?php
}

add_action('admin_post_rp_migrate_projects', function() {
  if (!current_user_can('manage_options')) {
    wp_die(__('You do not have sufficient permissions to perform this action.', 'rameez-portfolio'));
  }
  check_admin_referer('rp_migrate_projects_action');

  $q = new WP_Query([
    'post_type'      => 'portfolio',
    'post_status'    => 'any',
    'posts_per_page' => -1,
    'fields'         => 'ids',
    'no_found_rows'  => true,
  ]);

  $updated_count = 0;
  $scanned_count = 0;
  if ($q->have_posts()) {
    foreach ($q->posts as $post_id) {
      $scanned_count++;
      $old = get_post_field('post_content', $post_id, 'raw');
      $new = rp_normalize_portfolio_block_content($old);
      if ($new !== $old) {
        wp_update_post([
          'ID'           => $post_id,
          'post_content' => $new,
        ]);
        $updated_count++;
      }
    }
  }

  wp_safe_redirect(add_query_arg([
    'page'               => 'rp-migrate-projects',
    'rp_migrate_done'    => $updated_count,
    'rp_migrate_scanned' => $scanned_count,
  ], admin_url('tools.php')));
  exit;
});

/**
 * Admin Tool: Re-apply Luminous Pattern
 * Lets you select Portfolio posts and re-apply the latest Luminous pattern content.
 * Optionally preserves custom sections marked as:
 * - Blocks with Additional CSS class "rp-keep"
 * - Any content wrapped between <!-- rp-keep-start --> and <!-- rp-keep-end -->
 */
add_action('admin_menu', function() {
  add_submenu_page(
    'tools.php',
    __('Re-apply Luminous Pattern', 'rameez-portfolio'),
    __('Re-apply Luminous Pattern', 'rameez-portfolio'),
    'manage_options',
    'rp-reapply-luminous',
    'rp_render_reapply_luminous_page',
    110
  );
});

function rp_render_reapply_luminous_page() {
  if (!current_user_can('manage_options')) {
    wp_die(__('You do not have sufficient permissions to access this page.', 'rameez-portfolio'));
  }

  $done    = isset($_GET['rp_reapply_done']) ? intval($_GET['rp_reapply_done']) : 0;
  $scanned = isset($_GET['rp_reapply_scanned']) ? intval($_GET['rp_reapply_scanned']) : 0;
  $error   = isset($_GET['rp_reapply_error']) ? sanitize_text_field($_GET['rp_reapply_error']) : '';

  $q = new WP_Query([
    'post_type'      => 'portfolio',
    'post_status'    => 'any',
    'posts_per_page' => -1,
    'fields'         => 'ids',
    'no_found_rows'  => true,
  ]);
  $ids = $q->have_posts() ? $q->posts : [];
  ?>
  <div class="wrap">
    <h1><?php echo esc_html__('Re-apply Luminous Pattern', 'rameez-portfolio'); ?></h1>
    <p><?php echo esc_html__('Apply the latest Luminous Project layout to selected Portfolio posts. Optionally preserve custom sections marked with the "rp-keep" class or wrapped by rp-keep comments.', 'rameez-portfolio'); ?></p>

    <?php if ($error): ?>
      <div class="notice notice-error"><p><?php echo esc_html($error); ?></p></div>
    <?php endif; ?>

    <?php if ($done > 0): ?>
      <div class="notice notice-success"><p><?php echo esc_html( sprintf(__('Updated %d of %d posts.', 'rameez-portfolio'), $done, max($done, $scanned)) ); ?></p></div>
    <?php endif; ?>

    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
      <?php wp_nonce_field('rp_reapply_luminous_action'); ?>
      <input type="hidden" name="action" value="rp_reapply_luminous" />

      <p>
        <label>
          <input type="checkbox" name="preserve_custom" value="1" checked />
          <?php echo esc_html__('Preserve custom sections (blocks with class "rp-keep" and content between <!-- rp-keep-start --> and <!-- rp-keep-end -->)', 'rameez-portfolio'); ?>
        </label>
      </p>

      <h2><?php echo esc_html__('Select Projects', 'rameez-portfolio'); ?></h2>
      <p><label><input type="checkbox" id="rp-select-all" /> <?php echo esc_html__('Select All', 'rameez-portfolio'); ?></label></p>
      <ul style="columns:3; -webkit-columns:3; -moz-columns:3;">
        <?php foreach ($ids as $pid): ?>
          <li>
            <label>
              <input type="checkbox" name="post_ids[]" value="<?php echo esc_attr($pid); ?>" />
              <?php echo esc_html( get_the_title($pid) ); ?> (<?php echo intval($pid); ?>)
            </label>
          </li>
        <?php endforeach; ?>
      </ul>

      <?php submit_button(__('Apply Pattern to Selected', 'rameez-portfolio'), 'primary'); ?>
    </form>
  </div>
  <script>
  (function(){
    var master = document.getElementById('rp-select-all');
    if (!master) return;
    master.addEventListener('change', function(){
      var boxes = document.querySelectorAll('input[name="post_ids[]"]');
      for (var i=0;i<boxes.length;i++){ boxes[i].checked = master.checked; }
    });
  })();
  </script>
  <?php
}

add_action('admin_post_rp_reapply_luminous', function(){
  if (!current_user_can('manage_options')) {
    wp_die(__('You do not have sufficient permissions to perform this action.', 'rameez-portfolio'));
  }
  check_admin_referer('rp_reapply_luminous_action');

  $post_ids = isset($_POST['post_ids']) && is_array($_POST['post_ids']) ? array_map('intval', $_POST['post_ids']) : [];
  $preserve = !empty($_POST['preserve_custom']);

  if (empty($post_ids)) {
    wp_safe_redirect(add_query_arg([
      'page'                => 'rp-reapply-luminous',
      'rp_reapply_done'     => 0,
      'rp_reapply_scanned'  => 0,
      'rp_reapply_error'    => rawurlencode(__('No projects selected.', 'rameez-portfolio')),
    ], admin_url('tools.php')));
    exit;
  }

  $base = '';
  if (function_exists('rp_get_luminous_layout_content')) {
    $base = rp_get_luminous_layout_content();
  }
  if ($base === '') {
    wp_safe_redirect(add_query_arg([
      'page'                => 'rp-reapply-luminous',
      'rp_reapply_done'     => 0,
      'rp_reapply_scanned'  => 0,
      'rp_reapply_error'    => rawurlencode(__('Luminous pattern content is not available.', 'rameez-portfolio')),
    ], admin_url('tools.php')));
    exit;
  }

  $updated = 0;
  $scanned = 0;
  foreach ($post_ids as $pid) {
    $scanned++;
    $old = get_post_field('post_content', $pid, 'raw');
    $new = (string) $base;

    if ($preserve) {
      $keep = rp_extract_preserved_sections($old);
      if ($keep !== '') {
        $new .= "\n\n<!-- rp-preserved-start -->\n" . $keep . "\n<!-- rp-preserved-end -->\n";
      }
    }

    $ok = wp_update_post([
      'ID'           => $pid,
      'post_content' => $new,
    ], true);
    if (!is_wp_error($ok)) { $updated++; }
  }

  wp_safe_redirect(add_query_arg([
    'page'                => 'rp-reapply-luminous',
    'rp_reapply_done'     => $updated,
    'rp_reapply_scanned'  => $scanned,
  ], admin_url('tools.php')));
  exit;
});

function rp_extract_preserved_sections($content) {
  $segments = [];
  $content = (string) $content;

  // 1) Custom comment wrappers
  if (preg_match_all('/<!--\s*rp-keep-start\s*-->[\s\S]*?<!--\s*rp-keep-end\s*-->/i', $content, $m)) {
    foreach ($m[0] as $frag) {
      $segments[] = trim($frag);
    }
  }

  // 2) Blocks with Additional CSS class containing "rp-keep"
  if (function_exists('parse_blocks') && function_exists('serialize_block')) {
    $blocks = parse_blocks($content);
    if (is_array($blocks)) {
      rp_collect_keep_blocks($blocks, $segments);
    }
  }

  return trim(implode("\n\n", array_unique($segments)));
}

function rp_collect_keep_blocks($blocks, &$segments) {
  foreach ((array) $blocks as $block) {
    $has_keep = false;
    if (isset($block['attrs']) && is_array($block['attrs'])) {
      if (!empty($block['attrs']['className']) && stripos($block['attrs']['className'], 'rp-keep') !== false) {
        $has_keep = true;
      }
    }

    if ($has_keep) {
      if (function_exists('serialize_block')) {
        $segments[] = trim(serialize_block($block));
      }
      // Do not traverse children if entire block is preserved
      continue;
    }

    if (!empty($block['innerBlocks'])) {
      rp_collect_keep_blocks($block['innerBlocks'], $segments);
    }
  }
}

// Auto-normalize Portfolio content on save to prevent future validation errors
add_filter('wp_insert_post_data', function($data, $postarr){
  if (isset($data['post_type']) && $data['post_type'] === 'portfolio' && isset($data['post_content'])) {
    $data['post_content'] = rp_normalize_portfolio_block_content((string) $data['post_content']);
  }
  return $data;
}, 10, 2);


// Luminous Project Layout: helper, default content, reusable pattern, and one-time clone

if (!function_exists('rp_get_luminous_layout_content')) {
  /**
   * Helper: Get the Luminous layout content from post ID 26, fallback to our Project Page pattern
   */
  function rp_get_luminous_layout_content() {
    // Prefer the dedicated Luminous pattern so we are not tied to a live post
    $content = '';
    if ( function_exists('rp_get_luminous_pattern_content') ) {
      $content = rp_get_luminous_pattern_content();
    }
    if ($content !== '') { return (string) $content; }

    // Fallback to the original LUMINOUS post content (ID 26)
    $source_id = 26; // LUMINOUS project post ID
    $source = get_post($source_id);
    if ($source && $source->post_type === 'portfolio') {
      $maybe = (string) $source->post_content;
      if (trim(wp_strip_all_tags($maybe)) !== '' || trim($maybe) !== '') {
        $content = $maybe;
      }
    }

    // Final fallback to the generic Project Page pattern
    if ($content === '' && function_exists('rp_get_project_pattern_content')) {
      $content = rp_get_project_pattern_content();
    }

    return (string) $content;
  }
}

/**
 * New Portfolio posts start with the Luminous layout by default
 */
add_filter('default_content', function($content, $post){
  // Determine post type for new post screen and other contexts
  $ptype = isset($_GET['post_type']) ? sanitize_key($_GET['post_type']) : '';
  if (!$ptype && $post && isset($post->post_type)) {
    $ptype = $post->post_type;
  }

  if ($ptype === 'portfolio') {
    $prefill = rp_get_luminous_layout_content();
    if ($prefill !== '') {
      return $prefill;
    }
  }
  return $content;
}, 10, 2);


// One-time clone: Apply the Luminous project layout to all existing portfolio posts (except the source)
add_action('init', function(){
  if ( !post_type_exists('portfolio') ) { return; }
  if ( get_option('rp_cloned_luminous_layout_v1') ) { return; }

  $content = rp_get_luminous_layout_content();
  if ($content === '') { return; }

  $source_id = 26; // LUMINOUS project ID to exclude from cloning

  $q = new WP_Query([
    'post_type'      => 'portfolio',
    'post_status'    => 'any',
    'posts_per_page' => -1,
    'fields'         => 'ids',
    'post__not_in'   => [$source_id],
  ]);

  if ( $q->have_posts() ) {
    foreach ( $q->posts as $pid ) {
      // Overwrite content so each project shares the same design; user will replace content later
      wp_update_post([
        'ID'           => $pid,
        'post_content' => $content,
      ]);
    }
  }

  update_option('rp_cloned_luminous_layout_v1', 1, true);
}, 30);
