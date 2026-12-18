<?php
// Require plugin, readme and release tag versions to agree before deploying.
$root = dirname( __DIR__ );
$plugin = file_get_contents( $root . '/family-wiki.php' );
$readme = file_get_contents( $root . '/README.md' );
if ( ! preg_match( '/^\s*\*?\s*Version:\s*([0-9.]+)/m', $plugin, $version ) ||
    ! preg_match( '/Stable tag:\s*([0-9.]+)/', $readme, $stable ) ) {
    fwrite( STDERR, "Cannot read release versions.\n" );
    exit( 1 );
}
$runtime_source = file_get_contents( $root . '/src/App.php' );
$runtime_pattern = "/const\\s+VERSION\\s*=\\s*'([^']+)'/";
if ( ! preg_match( $runtime_pattern, $runtime_source, $runtime ) || $runtime[1] !== $version[1] ) {
    fwrite( STDERR, "Runtime version constant must match the plugin version.\n" );
    exit( 1 );
}
$tag = getenv( 'RELEASE_TAG' );
if ( $version[1] !== $stable[1] || ( $tag && $tag !== $version[1] ) ||
    ! preg_match( '/^### ' . preg_quote( $version[1], '/' ) . '\s*$/m', $readme ) ) {
    fwrite( STDERR, "Plugin version, stable tag, changelog and release tag must agree.\n" );
    exit( 1 );
}
echo "Release {$version[1]} validated.\n";
