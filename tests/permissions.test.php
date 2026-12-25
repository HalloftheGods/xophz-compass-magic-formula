<?php
/**
 * Who may call each Magic Formula endpoint. Run: php tests/permissions.test.php
 * Loads the real REST class with small stand-ins for WordPress; touches no database.
 */
define( 'ABSPATH', __DIR__ . '/' );
define( 'WPINC', 'wp-includes' );

class WP_REST_Server { const READABLE = 'GET'; const CREATABLE = 'POST'; const EDITABLE = 'POST, PUT, PATCH'; }
class WP_REST_Request {}
$GLOBALS['routes'] = array();
$GLOBALS['caps']   = array();
function register_rest_route( $ns, $route, $args ) { $GLOBALS['routes'][ $route ] = $args; }
function current_user_can( $cap ) { return in_array( $cap, $GLOBALS['caps'], true ); }
function __return_true() { return true; }

require dirname( __DIR__ ) . '/includes/class-xophz-compass-magic-formula-rest.php';
( new Xophz_Compass_Magic_Formula_REST() )->register_routes();

$public = array( '/submit/(?P<id>\d+)', '/gate' ); // Visitors need these two; everything else is for administrators.
$failed = 0;
foreach ( $GLOBALS['routes'] as $route => $endpoints ) {
	foreach ( $endpoints as $e ) {
		$open = in_array( $route, $public, true );
		foreach ( array( 'visitor' => array(), 'subscriber' => array( 'read' ), 'editor' => array( 'read', 'edit_posts', 'edit_others_posts' ), 'administrator' => array( 'read', 'edit_posts', 'manage_options' ) ) as $who => $caps ) {
			$GLOBALS['caps'] = $caps;
			$want = $open || 'administrator' === $who;
			$got  = true === call_user_func( $e['permission_callback'], new WP_REST_Request() );
			if ( $got !== $want ) {
				$failed++;
				echo "FAIL {$e['methods']} $route: $who is " . ( $got ? 'let in' : 'kept out' ) . "\n";
			}
		}
	}
}
$count = count( $GLOBALS['routes'] );
echo $failed ? "$failed wrong\n" : "pass: $count routes, only submit and gate are public\n";
exit( $failed || 8 > $count ? 1 : 0 );
