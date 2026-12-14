<?php
/**
 * Thrown by admin handlers in tests, where they must not exit.
 *
 * @package MG_Multilang
 */

namespace MG\Multilang\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Marks the end of an admin handler.
 */
class Handler_Done extends \Exception {}
