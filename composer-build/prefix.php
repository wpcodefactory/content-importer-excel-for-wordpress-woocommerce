<?php
/**
 * Prefixes the namespaces of the bundled third-party PHP libraries (post-autoload-dump).
 *
 * WordPress runs every plugin in one PHP process, so PhpSpreadsheet and its dependencies are shipped under this
 * plugin's own namespace, WPFactory\CEXL\Vendor\ (PhpOffice\PhpSpreadsheet\IOFactory becomes
 * WPFactory\CEXL\Vendor\PhpOffice\PhpSpreadsheet\IOFactory). The WPFactory libraries already use unique names.
 *
 * Usage, from the plugin folder: composer update (runs this script), or php composer-build/prefix.php [vendor dir].
 * The script is idempotent: an already prefixed name is never prefixed again.
 *
 * Steps:
 *   1. rewrites the namespaces in the PHP files of the third-party packages;
 *   2. deletes files that only serve the libraries' own tests and tooling;
 *   3. removes the original namespaces from Composer's PSR-4 maps (only the prefixed ones, declared in the root
 *      composer.json, stay), so nothing can load a prefixed file under its old name.
 *
 * @package content-excel-importer
 */

if ( PHP_SAPI !== 'cli' ) {
	exit( 1 );
}

$cexl_vendor = isset( $argv[1] ) ? rtrim( $argv[1], '/\\' ) : dirname( __DIR__ ) . '/vendor';
$cexl_prefix = array( 'WPFactory', 'CEXL', 'Vendor' );

// Namespace roots of the third-party packages, as segments.
$cexl_roots = array(
	array( 'PhpOffice', 'PhpSpreadsheet' ),
	array( 'Composer', 'Pcre' ),
	array( 'Psr', 'SimpleCache' ),
	array( 'ZipStream' ),
	array( 'Matrix' ),
	array( 'Complex' ),
);

$cexl_packages = array(
	'phpoffice/phpspreadsheet',
	'composer/pcre',
	'psr/simple-cache',
	'maennchen/zipstream-php',
	'markbaker/matrix',
	'markbaker/complex',
);

// Parts of the libraries the plugin never uses. Handler.php only exists for PhpSpreadsheet's own PHPUnit suite (it
// calls date_default_timezone_set); Sample and TextGrid are demo helpers; the chart renderers and PDF writers need
// libraries that are not installed (JpGraph, Dompdf, mPDF, TCPDF); the PHPStan folder of composer/pcre extends PHPStan.
$cexl_dead = array(
	'phpoffice/phpspreadsheet/src/PhpSpreadsheet/Helper/Handler.php',
	'phpoffice/phpspreadsheet/src/PhpSpreadsheet/Helper/Sample.php',
	'phpoffice/phpspreadsheet/src/PhpSpreadsheet/Helper/TextGrid.php',
	'phpoffice/phpspreadsheet/src/PhpSpreadsheet/Chart/Renderer/JpGraph.php',
	'phpoffice/phpspreadsheet/src/PhpSpreadsheet/Chart/Renderer/JpGraphRendererBase.php',
	'phpoffice/phpspreadsheet/src/PhpSpreadsheet/Chart/Renderer/MtJpGraphRenderer.php',
	'phpoffice/phpspreadsheet/src/PhpSpreadsheet/Chart/Renderer/PHP Charting Libraries.txt',
	'phpoffice/phpspreadsheet/src/PhpSpreadsheet/Writer/Pdf',
	'composer/pcre/src/PHPStan',
	'composer/pcre/extension.neon',
	'maennchen/zipstream-php/results.sarif',
	'maennchen/zipstream-php/guides',
);

// Hidden files and test, example and tooling files of every bundled package (WordPress.org does not accept them).
$cexl_junk_dirs  = array( 'test', 'tests', 'examples', 'docs', 'guides' );
$cexl_junk_files = '/^(\..*|.*\.dist(\..*)?|phpunit\.xml.*|psalm\.xml.*|phpstan.*\.neon|infection\.json.*|results\.sarif|package(-lock)?\.json|webpack\.config\.js|composer\.lock)$/i';
foreach ( glob( $cexl_vendor . '/*/*', GLOB_ONLYDIR ) as $cexl_package_dir ) {
	$cexl_items = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $cexl_package_dir, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::SELF_FIRST );
	$cexl_found = array();
	foreach ( $cexl_items as $cexl_item ) {
		$cexl_name = $cexl_item->getFilename();
		$cexl_rel  = substr( str_replace( '\\', '/', $cexl_item->getPathname() ), strlen( $cexl_package_dir ) + 1 );
		$cexl_top  = false === strpos( $cexl_rel, '/' );
		if ( $cexl_item->isDir() ? ( '.' === $cexl_name[0] || ( $cexl_top && in_array( strtolower( $cexl_name ), $cexl_junk_dirs, true ) ) ) : preg_match( $cexl_junk_files, $cexl_name ) ) {
			$cexl_found[] = $cexl_item->getPathname();
		}
	}
	foreach ( $cexl_found as $cexl_item ) {
		cexl_delete( $cexl_item );
	}
}

/**
 * Prefixes every reference to one namespace root in PHP source: Root\Name, \Root\Name, 'Root\\Name' and
 * "namespace Root;". A name that is already prefixed is preceded by a backslash and is left alone.
 *
 * @param string $code     PHP source.
 * @param array  $segments Root segments.
 * @param array  $prefix   Prefix segments.
 * @return string
 */
function cexl_prefix_root( $code, $segments, $prefix ) {
	$quoted = array_map(
		function ( $s ) {
			return preg_quote( $s, '/' );
		},
		$segments
	);
	// Separator: one backslash in code, two inside a quoted string; the name must go on with that separator.
	$pattern = '/(?<![A-Za-z0-9_\\\\])(\\\\{0,2})' . implode( '(\\\\{1,2})', $quoted ) . '(?=(\\\\{1,2}))/';
	$code    = preg_replace_callback(
		$pattern,
		function ( $m ) use ( $segments, $prefix ) {
			$sep = $m[ count( $m ) - 1 ];
			return $m[1] . implode( $sep, array_merge( $prefix, $segments ) );
		},
		$code
	);
	// Namespace declaration of the root itself.
	$decl = '/(\bnamespace\s+)' . implode( '\\\\', $quoted ) . '(\s*[;{])/';
	return preg_replace( $decl, '$1' . str_replace( '\\', '\\\\', implode( '\\', array_merge( $prefix, $segments ) ) ) . '$2', $code );
}

/**
 * Deletes a file or a folder with its content.
 *
 * @param string $path Path.
 */
function cexl_delete( $path ) {
	if ( is_dir( $path ) ) {
		foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $path, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::CHILD_FIRST ) as $item ) {
			$item->isDir() ? rmdir( $item->getPathname() ) : unlink( $item->getPathname() );
		}
		rmdir( $path );
	} elseif ( is_file( $path ) ) {
		unlink( $path );
	}
}

foreach ( $cexl_dead as $cexl_item ) {
	cexl_delete( $cexl_vendor . '/' . $cexl_item );
}

$cexl_count = 0;
foreach ( $cexl_packages as $cexl_package ) {
	$cexl_dir = $cexl_vendor . '/' . $cexl_package;
	if ( ! is_dir( $cexl_dir ) ) {
		fwrite( STDERR, "Missing package folder: {$cexl_dir}" . PHP_EOL );
		exit( 1 );
	}
	foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $cexl_dir, FilesystemIterator::SKIP_DOTS ) ) as $cexl_file ) {
		if ( 'php' !== strtolower( $cexl_file->getExtension() ) ) {
			continue;
		}
		$cexl_code = file_get_contents( $cexl_file->getPathname() );
		$cexl_new  = $cexl_code;
		foreach ( $cexl_roots as $cexl_root ) {
			$cexl_new = cexl_prefix_root( $cexl_new, $cexl_root, $cexl_prefix );
		}
		if ( $cexl_new !== $cexl_code ) {
			file_put_contents( $cexl_file->getPathname(), $cexl_new );
			++$cexl_count;
		}
	}
}

// Composer also maps the packages' original namespaces; drop them so only the prefixed names load.
$cexl_keys = array();
foreach ( $cexl_roots as $cexl_root ) {
	$cexl_keys[] = preg_quote( implode( '\\\\', $cexl_root ) . '\\\\', '/' );
}
$cexl_key = '(?:' . implode( '|', $cexl_keys ) . ')';

$cexl_psr4 = $cexl_vendor . '/composer/autoload_psr4.php';
if ( is_file( $cexl_psr4 ) ) {
	$cexl_code = preg_replace( "/^\s*'" . $cexl_key . "' => array\([^\n]*\),\r?\n/m", '', file_get_contents( $cexl_psr4 ) );
	file_put_contents( $cexl_psr4, $cexl_code );
}

$cexl_static = $cexl_vendor . '/composer/autoload_static.php';
if ( is_file( $cexl_static ) ) {
	$cexl_code = file_get_contents( $cexl_static );
	// Lengths: 'Root\\' => 10,
	$cexl_code = preg_replace( "/^\s*'" . $cexl_key . "' => \d+,\r?\n/m", '', $cexl_code );
	// Folders: 'Root\\' => array ( 0 => ..., ),
	$cexl_code = preg_replace( "/^\s*'" . $cexl_key . "' => \s*\r?\n\s*array \(\r?\n(?:\s*\d+ => [^\n]*\r?\n)+\s*\),\r?\n/m", '', $cexl_code );
	// Letter groups left empty.
	$cexl_code = preg_replace( "/^\s*'[A-Z]' => \s*\r?\n\s*array \(\r?\n\s*\),\r?\n/m", '', $cexl_code );
	file_put_contents( $cexl_static, $cexl_code );
}

echo "Prefixed {$cexl_count} file(s) with WPFactory\\CEXL\\Vendor\\." . PHP_EOL;
