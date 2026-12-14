<?php
namespace MG\Multilang;

defined( 'ABSPATH' ) || exit;

final class Strings {
	private $plugin;
	public function __construct( $plugin ) {
		$this->plugin = $plugin;
	}
	public function register() {}
}
