<?php
namespace MG\Multilang\Admin;

defined( 'ABSPATH' ) || exit;

final class Admin {
	private $plugin;
	public function __construct( $plugin ) {
		$this->plugin = $plugin;
	}
	public function register() {}
}
