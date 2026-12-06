<?php
/**
 * Minimal stand-ins for the WordPress classes the plugin uses.
 *
 * Only what the tests need: they check the plugin's logic, not WordPress.
 *
 * @package Translation_Lookup
 */

// phpcs:disable Generic.Files.OneObjectStructurePerFile.MultipleFound, Squiz.Commenting.ClassComment.Missing, Squiz.Commenting.FunctionComment.Missing, Squiz.Commenting.VariableComment.Missing, Generic.Commenting.DocComment.MissingShort

if ( ! class_exists( 'WP_Error' ) ) {
	class WP_Error {
		public $code;
		public $message;
		public $data;

		public function __construct( $code = '', $message = '', $data = '' ) {
			$this->code    = $code;
			$this->message = $message;
			$this->data    = $data;
		}

		public function get_error_code() {
			return $this->code;
		}

		public function get_error_message() {
			return $this->message;
		}

		public function get_error_data() {
			return $this->data;
		}
	}
}

if ( ! class_exists( 'Translation_Entry' ) ) {
	class Translation_Entry {
		public $is_plural           = false;
		public $context             = null;
		public $singular            = null;
		public $plural              = null;
		public $translations        = array();
		public $translator_comments = '';
		public $extracted_comments  = '';
		public $references          = array();
		public $flags               = array();

		public function __construct( $args = array() ) {
			foreach ( $args as $name => $value ) {
				$this->$name = $value;
			}
		}
	}
}

if ( ! class_exists( 'PO' ) ) {
	class PO {
		public $entries = array();
		public $headers = array();

		public function add_entry( $entry ) {
			$this->entries[] = $entry;
			return true;
		}
	}
}
