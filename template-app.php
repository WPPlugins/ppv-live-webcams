<?php
/*
Template Name: VideoWhisper App - Full Page, without Site Template
*/

// as this full page app template does not include site header/footer, all scripts and css need to be loaded manually

defined( 'ABSPATH' ) or exit;

wp_enqueue_style( 'ppv-live-webcams-fomantic', plugin_dir_url( __FILE__ ) . 'scripts/semantic/semantic.min.css', array(), '2.9.4' );

$CSSfiles = scandir( dirname( __FILE__ ) . '/static/css/' );
foreach ( $CSSfiles as $filename ) {
	if ( strpos( $filename, '.css' ) && ! strpos( $filename, '.css.map' ) ) {
		$handle = 'ppv-live-webcams-app-' . sanitize_key( str_replace( '.', '-', $filename ) );
		wp_enqueue_style( $handle, plugin_dir_url( __FILE__ ) . 'static/css/' . $filename, array(), null );
	}
}

wp_enqueue_script( 'jquery' );
wp_enqueue_script( 'ppv-live-webcams-fomantic', plugin_dir_url( __FILE__ ) . 'scripts/semantic/semantic.min.js', array( 'jquery' ), '2.9.4', false );

?><!doctype html>
<html lang="en">
	<head>
		<meta charset="utf-8"/>
		<meta name="viewport" content="width=device-width,initial-scale=1,shrink-to-fit=no"/>
		<link rel="manifest" href="./manifest.json"/>
		<?php wp_print_styles(); ?>
		  <title><?php _e( 'Video Chat', 'ppv-live-webcams' ); ?></title>
		  <?php wp_print_head_scripts(); ?>


	</head>
		<body>

<?php
if ( have_posts() ) :
	while ( have_posts() ) :
		the_post();
		the_content();
endwhile;
else :
	/* translators: %s: post ID */
	echo esc_html( sprintf( __( 'No content: %s', 'ppv-live-webcams' ), get_the_ID() ) );
endif;

		$JSfiles = scandir( dirname( __FILE__ ) . '/static/js/' );
foreach ( $JSfiles as $filename ) {
	if ( strpos( $filename, '.js' ) && ! strpos( $filename, '.js.map' ) ) { // && !strstr($filename,'runtime~')
		$handle = 'ppv-live-webcams-app-' . sanitize_key( str_replace( '.', '-', $filename ) );
		wp_enqueue_script( $handle, plugin_dir_url( __FILE__ ) . 'static/js/' . $filename, array( 'jquery', 'ppv-live-webcams-fomantic' ), null, true );
	}
}
wp_print_footer_scripts();
?>
