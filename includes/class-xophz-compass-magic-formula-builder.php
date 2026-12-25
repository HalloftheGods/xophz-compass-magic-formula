<?php
/**
 * Turns a plain form description (as sent to /conjure and /forms/{id}/fields) into Forminator's format.
 *
 * Fields:        type, label, name, required, required_message, placeholder, limit, options, row,
 *                value (hidden: always this) or from_page (hidden: whatever the page's script puts in it)
 *                Fields that share the same "row" sit side by side.
 * Settings:      submit_text, thank_you, invalid_message, honeypot, plain (no Forminator styling), load_fresh (for cached pages)
 * Notifications: to, subject, message, reply_to, label. Field values go in as {text-1}, {textarea-1} and so on.
 *
 * @package Xophz_Compass_Magic_Formula
 */

defined( 'ABSPATH' ) || exit;

class Xophz_Compass_Magic_Formula_Builder {

	/**
	 * @param array $fields   Field descriptions.
	 * @param array $existing Saved Forminator fields by element_id; anything the description leaves out is kept from here.
	 */
	public static function wrappers( array $fields, array $existing = array() ): array {
		$rows = array();
		foreach ( array_values( $fields ) as $i => $field ) {
			if ( ! is_array( $field ) ) {
				continue;
			}
			$element = self::element( $field, $i, $existing );
			$row     = isset( $field['row'] ) && is_scalar( $field['row'] ) ? 'row-' . sanitize_text_field( $field['row'] ) : 'own-' . $i;
			$rows[ $row ][] = $element;
		}

		$wrappers = array();
		foreach ( $rows as $elements ) {
			$cols = intdiv( 12, min( 4, count( $elements ) ) );
			foreach ( $elements as &$element ) {
				$element['cols'] = $cols;
			}
			unset( $element );
			$wrappers[] = array( 'wrapper_id' => 'wrapper-' . $elements[0]['element_id'], 'fields' => $elements );
		}
		return $wrappers;
	}

	private static function element( array $field, int $i, array $existing ): array {
		$type = self::text( $field, 'type', 'text' );
		$slug = self::text( $field, 'name', $type . '-' . ( $i + 1 ) );

		$element = array_merge(
			isset( $existing[ $slug ] ) && is_array( $existing[ $slug ] ) ? $existing[ $slug ] : array( 'required' => false ),
			array( 'element_id' => $slug, 'id' => $slug, 'type' => $type, 'field_label' => self::text( $field, 'label', 'Field ' . ( $i + 1 ) ) )
		);

		if ( isset( $field['required'] ) ) {
			$element['required'] = filter_var( $field['required'], FILTER_VALIDATE_BOOLEAN ) ? 'true' : false; // Forminator reads the word "false" as yes.
		}
		foreach ( array( 'required_message', 'placeholder' ) as $key ) {
			if ( isset( $field[ $key ] ) ) {
				$element[ $key ] = self::text( $field, $key );
			}
		}
		if ( ! empty( $field['limit'] ) ) {
			$element['limit']      = max( 1, (int) $field['limit'] );
			$element['limit_type'] = 'characters';
		}
		if ( 'hidden' === $type && isset( $field['value'] ) ) {
			$element['default_value'] = 'custom_value';
			$element['custom_value']  = self::text( $field, 'value' );
		}
		if ( 'hidden' === $type && ! empty( $field['from_page'] ) ) {
			// "query" is the one kind whose submitted value Forminator keeps; it resets every other kind when saving.
			$element['default_value'] = 'query';
			unset( $element['custom_value'] );
		}
		if ( ! empty( $field['options'] ) && is_array( $field['options'] ) ) {
			$element['options'] = array();
			foreach ( $field['options'] as $o ) {
				if ( is_array( $o ) ) {
					$element['options'][] = array( 'label' => self::text( $o, 'label' ), 'value' => self::text( $o, 'value' ), 'limit' => '', 'default' => ! empty( $o['default'] ) );
				}
			}
		}
		return $element;
	}

	public static function settings( string $name, array $in ): array {
		$out = array( 'formName' => $name, 'version' => '1.0' );
		if ( isset( $in['submit_text'] ) ) {
			$out['submitData']['custom-submit-text'] = self::text( $in, 'submit_text' );
		}
		if ( isset( $in['invalid_message'] ) ) {
			$out['submitData']['custom-invalid-form-message'] = self::text( $in, 'invalid_message' );
		}
		if ( isset( $in['thank_you'] ) ) {
			$out['submission-behaviour'] = 'behaviour-thankyou';
			$out['thankyou-message']     = wp_kses_post( self::raw( $in, 'thank_you' ) );
			$out['enable-ajax']          = 'true';
			$out['validation-inline']    = true;
		}
		if ( ! empty( $in['honeypot'] ) ) {
			$out['honeypot'] = 'true';
		}
		if ( ! empty( $in['plain'] ) ) {
			$out['form-style'] = 'none';
		}
		if ( ! empty( $in['load_fresh'] ) ) {
			$out['use_ajax_load'] = '1';
		}
		return $out;
	}

	/** Emails to send for each entry. One without a usable recipient is dropped. */
	public static function notifications( array $list ): array {
		$out = array();
		foreach ( $list as $n ) {
			$to = is_array( $n ) ? self::address( $n, 'to' ) : '';
			if ( '' === $to ) {
				continue;
			}
			$out[] = array(
				'slug'              => sprintf( 'notification-%04d-%04d', count( $out ) + 1, random_int( 1000, 9999 ) ),
				'label'             => self::text( $n, 'label', 'Email' ),
				'type'              => 'default',
				'email-recipients'  => 'default',
				'recipients'        => $to,
				'replyto-email'     => self::address( $n, 'reply_to' ),
				'email-subject'     => self::text( $n, 'subject', 'New entry for {form_name}' ),
				'email-editor'      => wp_kses_post( self::raw( $n, 'message' ) ?: '{all_fields}' ),
				'email-attachment'  => 'false',
				'fill-empty-fields' => 'false',
			);
		}
		return $out;
	}

	/** One email address, or one field such as {email-1}. Anything else becomes empty. */
	private static function address( array $in, string $key ): string {
		$v = trim( self::raw( $in, $key ) );
		return preg_match( '/^\{[a-z]+-\d+\}$/D', $v ) || is_email( $v ) ? $v : '';
	}

	private static function raw( array $in, string $key ): string {
		return isset( $in[ $key ] ) && is_scalar( $in[ $key ] ) ? (string) $in[ $key ] : '';
	}

	private static function text( array $in, string $key, string $default = '' ): string {
		$v = sanitize_text_field( self::raw( $in, $key ) );
		return '' === $v ? $default : $v;
	}
}
