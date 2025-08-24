<?php
register_block_pattern(
  'rameez-portfolio/project-page',
  [
    'title'       => __( 'Project Page', 'rameez-portfolio' ),
    'categories'  => [ 'rameez-portfolio' ],
    'description' => __( 'A project detail layout with hero, content, and CTA.', 'rameez-portfolio' ),
    'content'     => trim(<<<'HTML'
<!-- wp:group {"metadata":{"name":"Project Page Wrapper"}} -->
<div class="wp-block-group w-full min-h-screen relative text-white has-background" style="background-color:#0d0d0d;padding-top:0;;padding-bottom:0;">
  <!-- wp:group {"align":"full"} -->
  <div class="wp-block-group alignfull w-full" style="width:100%;padding-left:0;padding-right:0">
    <!-- wp:group {"align":"full","metadata":{"name":"Dark Top Wrapper"}} -->
    <div class="wp-block-group alignfull" style="width:100%;padding-left:0;padding-right:0">
      <!-- wp:columns {"VerticalAlignment":"center","align":"full","style":{"spacing":{"padding":{"right":"0","left":"0"}}}} -->
      <div class="wp-block-columns are-vertically-aligned-center alignfull" style="padding-right:0;padding-left:0">
        <!-- wp:column {"verticalAlignment":"center"} -->
        <div class="wp-block-column is-vertically-aligned-center">
          <!-- wp:heading {"level":1} -->
          <h1></h1>
          <!-- /wp:heading -->
          <!-- wp:paragraph -->
          <p></p>
          <!-- /wp:paragraph -->
        </div>
        <!-- /wp:column -->
      </div>
      <!-- /wp:columns -->
    </div>
    <!-- /wp:group -->
  </div>
  <!-- /wp:group -->

  <!-- wp:group {"align":"full","metadata":{"name":"Inner Dark Section"}} -->
  <div class="wp-block-group alignfull has-background" style="width: 100%;background-color:#000000;">
    <!-- wp:group {"layout":{"type":"constrained"}} -->
    <div class="wp-block-group is-layout-constrained" style="padding-left:0;padding-right:0">
      <!-- Content goes here -->
    </div>
    <!-- /wp:group -->
  </div>
  <!-- /wp:group -->

  <!-- wp:group {"layout":{"type":"constrained"}} -->
  <div class="wp-block-group">
    <!-- CTA area -->
    <div class="wp-block-buttons">
      <div class="wp-block-button"><a class="wp-block-button__link has-white-color has-vivid-purple-background-color has-text-color has-background wp-element-button">Sign up</a></div>
    </div>
  </div>
  <!-- /wp:group -->
</div>
<!-- /wp:group -->
HTML)
  ]
);