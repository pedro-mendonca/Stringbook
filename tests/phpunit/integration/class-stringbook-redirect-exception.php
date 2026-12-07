<?php
/**
 * Exception the tests throw in place of a redirect.
 *
 * @package Stringbook
 */

/**
 * Thrown in place of a redirect, so a test goes on after the handler's exit.
 */
class Stringbook_Redirect_Exception extends Exception {}
