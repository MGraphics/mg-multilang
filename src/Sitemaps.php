<?php
namespace MG\Multilang;

defined( 'ABSPATH' ) || exit;

final class Sitemaps {
	private $plugin;
	public function __construct( $plugin ) {
		$this->plugin = $plugin;
	}
	public function register() {}
}
