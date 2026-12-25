<?php
/**
 * Turning a plain form description into Forminator's format. Run: php tests/builder.test.php
 */
define( 'ABSPATH', __DIR__ . '/' );
function sanitize_text_field( $s ) { return trim( strip_tags( (string) $s ) ); }
function wp_kses_post( $s ) { return preg_replace( '#<script.*?</script>#is', '', (string) $s ); }
function is_email( $s ) { return filter_var( $s, FILTER_VALIDATE_EMAIL ); }
function wp_date( $f ) { return date( $f ); }
require dirname( __DIR__ ) . '/includes/class-xophz-compass-magic-formula-builder.php';
$b = 'Xophz_Compass_Magic_Formula_Builder'; $bad = 0;
$is = function ( $what, $got, $want ) use ( &$bad ) { if ( $got !== $want ) { $bad++; echo "FAIL $what: got " . json_encode( $got ) . ', want ' . json_encode( $want ) . "\n"; } };

$w = $b::wrappers( array(
	array( 'type' => 'text', 'name' => 'text-1', 'label' => 'Your <b>name</b>', 'required' => true, 'required_message' => 'Please add your name.', 'row' => 'who', 'limit' => 80 ),
	array( 'type' => 'text', 'name' => 'text-2', 'label' => 'Email', 'row' => 'who' ),
	array( 'type' => 'select', 'label' => 'Topic', 'options' => array( array( 'label' => 'Hi', 'value' => 'Hi', 'default' => true ), array( 'label' => 'Other', 'value' => 'Other' ) ) ),
	array( 'type' => 'hidden', 'name' => 'hidden-1', 'label' => 'Piece', 'value' => 'none' ),
) );
$is( 'two fields share a row', array( count( $w ), count( $w[0]['fields'] ) ), array( 3, 2 ) );
$f = $w[0]['fields'][0];
$is( 'half width', $f['cols'], 6 );
$is( 'label cleaned', $f['field_label'], 'Your name' );
$is( 'required', array( $f['required'], $f['required_message'] ), array( 'true', 'Please add your name.' ) );
$is( 'optional', $w[0]['fields'][1]['required'], false );
$is( 'limit', array( $f['limit'], $f['limit_type'] ), array( 80, 'characters' ) );
$is( 'name made from type and place', $w[1]['fields'][0]['element_id'], 'select-3' );
$is( 'full width', $w[1]['fields'][0]['cols'], 12 );
$is( 'default choice', array_column( $w[1]['fields'][0]['options'], 'default' ), array( true, false ) );
$is( 'hidden value', array( $w[2]['fields'][0]['default_value'], $w[2]['fields'][0]['custom_value'] ), array( 'custom_value', 'none' ) );

$q = $b::wrappers( array( array( 'type' => 'hidden', 'name' => 'hidden-1', 'label' => 'Piece', 'from_page' => true ) ), array( 'hidden-1' => array( 'default_value' => 'custom_value', 'custom_value' => 'none' ) ) )[0]['fields'][0];
$is( 'a hidden box the page fills in', array( $q['default_value'], isset( $q['custom_value'] ) ), array( 'query', false ) );

$kept = $b::wrappers( array( array( 'type' => 'text', 'name' => 'text-1', 'label' => 'New' ) ), array( 'text-1' => array( 'element_id' => 'text-1', 'placeholder' => 'Kept', 'required' => 'true', 'field_label' => 'Old', 'cols' => '6' ) ) );
$k = $kept[0]['fields'][0];
$is( 'editing keeps what the editor does not send', array( $k['placeholder'], $k['required'], $k['field_label'] ), array( 'Kept', 'true', 'New' ) );
$is( 'broken fields are skipped', $b::wrappers( array( 'x', null ) ), array() );

$n = $b::notifications( array(
	array( 'to' => 'mary@example.com', 'subject' => 'Note from {text-1}', 'message' => 'Hi {textarea-1}<script>x</script>', 'reply_to' => '{text-2}' ),
	array( 'to' => 'not an address', 'subject' => 'x' ),
	array( 'to' => 'a@example.com', 'reply_to' => "b@example.com\r\nBcc: c@example.com" ),
) );
$is( 'bad recipients dropped', count( $n ), 2 );
$is( 'recipient, subject, reply', array( $n[0]['recipients'], $n[0]['email-subject'], $n[0]['replyto-email'] ), array( 'mary@example.com', 'Note from {text-1}', '{text-2}' ) );
$is( 'script removed', $n[0]['email-editor'], 'Hi {textarea-1}' );
$is( 'reply cannot smuggle headers', $n[1]['replyto-email'], '' );
$is( 'separate names', $n[0]['slug'] !== $n[1]['slug'], true );

$s = $b::settings( 'A form', array( 'submit_text' => 'Send', 'thank_you' => 'Thanks!', 'honeypot' => true, 'plain' => true, 'load_fresh' => true, 'evil' => 'x' ) );
$is( 'settings', array( $s['formName'], $s['submitData']['custom-submit-text'], $s['thankyou-message'], $s['honeypot'], $s['form-style'], $s['use_ajax_load'], isset( $s['evil'] ) ), array( 'A form', 'Send', 'Thanks!', 'true', 'none', '1', false ) );
$is( 'a bare form stays as before', $b::settings( 'B', array() ), array( 'formName' => 'B', 'version' => '1.0' ) );
echo $bad ? "$bad wrong\n" : "pass: builder\n"; exit( $bad ? 1 : 0 );
