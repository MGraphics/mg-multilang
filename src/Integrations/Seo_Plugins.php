<?php
namespace MG\Multilang\Integrations;

defined( 'ABSPATH' ) || exit;

final class Seo_Plugins {
	private $plugin;
	public function __construct( $plugin ) {
		$this->plugin = $plugin;
	}
	public function register() {}
}
