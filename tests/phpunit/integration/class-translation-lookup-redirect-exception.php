<?php
/**
 * Exception the tests throw in place of a redirect.
 *
 * @package Translation_Lookup
 */

/**
 * Thrown in place of a redirect, so a test goes on after the handler's exit.
 */
class Translation_Lookup_Redirect_Exception extends Exception {}
