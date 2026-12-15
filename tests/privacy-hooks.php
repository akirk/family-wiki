<?php
/** Shared hook registration for the standalone privacy checks. */
function add_action( $hook, $callback, ...$args ) { $GLOBALS['privacy_hooks'][ $hook ] = $callback; }
function add_filter( $hook, $callback, ...$args ) { add_action( $hook, $callback, ...$args ); }
