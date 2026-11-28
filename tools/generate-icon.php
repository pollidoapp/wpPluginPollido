<?php
/**
 * Generates the Pollido plugin icon set.
 *
 * Usage:
 *   php tools/generate-icon.php
 *
 * The master artwork is drawn at 512px and downscaled with a bicubic filter,
 * so every exported size stays crisp without any binary dependency.
 *
 * @package Pollido
 */

$root = dirname( __DIR__ );
$out  = $root . '/assets/images';

if ( ! is_dir( $out ) ) {
	mkdir( $out, 0755, true );
}

/**
 * Determines whether a coordinate is inside a rounded rectangle.
 *
 * @param int $x      Coordinate.
 * @param int $y      Coordinate.
 * @param int $width  Rectangle width.
 * @param int $height Rectangle height.
 * @param int $radius Corner radius.
 * @return bool
 */
function pollido_inside_rounded( $x, $y, $width, $height, $radius ) {
	if ( $x < 0 || $y < 0 || $x >= $width || $y >= $height ) {
		return false;
	}

	$center_x = ( $x < $radius ) ? $radius : ( ( $x >= $width - $radius ) ? $width - $radius - 1 : $x );
	$center_y = ( $y < $radius ) ? $radius : ( ( $y >= $height - $radius ) ? $height - $radius - 1 : $y );
	$delta_x  = $x - $center_x;
	$delta_y  = $y - $center_y;

	return ( $delta_x * $delta_x + $delta_y * $delta_y ) <= ( $radius * $radius );
}

/**
 * Draws a filled rounded rectangle.
 *
 * @param resource|GdImage $image  Image resource.
 * @param int              $x      Left position.
 * @param int              $y      Top position.
 * @param int              $width  Width.
 * @param int              $height Height.
 * @param int              $radius Corner radius.
 * @param int              $color  Color.
 */
function pollido_rounded_rect( $image, $x, $y, $width, $height, $radius, $color ) {
	imagefilledrectangle( $image, $x + $radius, $y, $x + $width - $radius, $y + $height, $color );
	imagefilledrectangle( $image, $x, $y + $radius, $x + $width, $y + $height - $radius, $color );

	$diameter = $radius * 2;

	imagefilledellipse( $image, $x + $radius, $y + $radius, $diameter, $diameter, $color );
	imagefilledellipse( $image, $x + $width - $radius, $y + $radius, $diameter, $diameter, $color );
	imagefilledellipse( $image, $x + $radius, $y + $height - $radius, $diameter, $diameter, $color );
	imagefilledellipse( $image, $x + $width - $radius, $y + $height - $radius, $diameter, $diameter, $color );
}

/**
 * Draws the mark on a transparent canvas.
 *
 * @param int $size Canvas size in pixels.
 * @return resource|GdImage
 */
function pollido_draw_icon( $size ) {
	$image = imagecreatetruecolor( $size, $size );
	imagealphablending( $image, false );
	imagesavealpha( $image, true );
	imagefill( $image, 0, 0, imagecolorallocatealpha( $image, 0, 0, 0, 127 ) );
	imagealphablending( $image, true );

	$unit   = $size / 128;
	$radius = (int) round( 28 * $unit );

	// Background: vertical indigo gradient clipped to a rounded square.
	for ( $y = 0; $y < $size; $y++ ) {
		$ratio = $size > 1 ? $y / ( $size - 1 ) : 0;
		$color = imagecolorallocate(
			$image,
			(int) round( 109 + ( 79 - 109 ) * $ratio ),
			(int) round( 93 + ( 70 - 93 ) * $ratio ),
			(int) round( 246 + ( 229 - 246 ) * $ratio )
		);

		for ( $x = 0; $x < $size; $x++ ) {
			if ( pollido_inside_rounded( $x, $y, $size, $size, $radius ) ) {
				imagesetpixel( $image, $x, $y, $color );
			}
		}
	}

	// Speech bubble.
	$white = imagecolorallocate( $image, 255, 255, 255 );
	$ink   = imagecolorallocate( $image, 91, 76, 232 );

	$bubble_x = (int) round( 22 * $unit );
	$bubble_y = (int) round( 26 * $unit );
	$bubble_w = (int) round( 84 * $unit );
	$bubble_h = (int) round( 60 * $unit );

	pollido_rounded_rect( $image, $bubble_x, $bubble_y, $bubble_w, $bubble_h, (int) round( 16 * $unit ), $white );

	// Bubble tail.
	$tail_x = $bubble_x + (int) round( 18 * $unit );
	$tail_y = $bubble_y + $bubble_h - (int) round( 4 * $unit );
	imagefilledpolygon(
		$image,
		array(
			$tail_x,
			$tail_y,
			$tail_x + (int) round( 18 * $unit ),
			$tail_y,
			$tail_x + (int) round( 2 * $unit ),
			$tail_y + (int) round( 18 * $unit ),
		),
		$white
	);

	// Poll options.
	$bar_x      = $bubble_x + (int) round( 16 * $unit );
	$bar_y      = $bubble_y + (int) round( 14 * $unit );
	$bar_h      = (int) round( 7 * $unit );
	$bar_gap    = (int) round( 9 * $unit );
	$bar_widths = array( 50, 36, 24 );

	foreach ( $bar_widths as $index => $bar_width ) {
		pollido_rounded_rect(
			$image,
			$bar_x,
			$bar_y + ( $index * ( $bar_h + $bar_gap ) ),
			(int) round( $bar_width * $unit ),
			$bar_h,
			(int) round( 3.5 * $unit ),
			$ink
		);
	}

	return $image;
}

/**
 * Returns the vector version of the mark.
 *
 * The coordinates mirror the raster artwork so both stay in sync.
 *
 * @return string SVG document.
 */
function pollido_icon_svg() {
	return '<svg xmlns="http://www.w3.org/2000/svg" width="128" height="128" viewBox="0 0 128 128" role="img" aria-label="Pollido">'
		. '<defs><linearGradient id="pollido-bg" x1="0" y1="0" x2="0" y2="1">'
		. '<stop offset="0" stop-color="#6D5DF6"/><stop offset="1" stop-color="#4F46E5"/>'
		. '</linearGradient></defs>'
		. '<rect width="128" height="128" rx="28" fill="url(#pollido-bg)"/>'
		. '<path d="M38 26 H90 A16 16 0 0 1 106 42 V70 A16 16 0 0 1 90 86 H58 L42 100 L44 86 H38 A16 16 0 0 1 22 70 V42 A16 16 0 0 1 38 26 Z" fill="#FFFFFF"/>'
		. '<path d="M40 82 H58 L42 100 Z" fill="#FFFFFF"/>'
		. '<g fill="#5B4CE8">'
		. '<rect x="38" y="40" width="50" height="7" rx="3.5"/>'
		. '<rect x="38" y="56" width="36" height="7" rx="3.5"/>'
		. '<rect x="38" y="72" width="24" height="7" rx="3.5"/>'
		. '</g></svg>';
}

$master_size = 512;
$master      = pollido_draw_icon( $master_size );

// File names follow the WordPress.org plugin asset conventions so that they
// can be copied into the repository assets folder without renaming.
$targets = array(
	'icon-128x128.png' => 128,
	'icon-256x256.png' => 256,
	'icon-32.png'      => 32,
);

foreach ( $targets as $file => $size ) {
	$final = imagescale( $master, $size, $size, IMG_BICUBIC_FIXED );
	$path  = $out . '/' . $file;

	imagepng( $final, $path, 9 );
	imagedestroy( $final );

	echo 'Yazıldı: ' . $path . ' (' . filesize( $path ) . " byte)\n";
}

$svg_path = $out . '/icon.svg';
file_put_contents( $svg_path, pollido_icon_svg() . "\n" );

echo 'Yazıldı: ' . $svg_path . ' (' . filesize( $svg_path ) . " byte)\n";

imagedestroy( $master );
