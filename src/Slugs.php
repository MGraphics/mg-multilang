<?php
namespace MG\Multilang;

defined( 'ABSPATH' ) || exit;

final class Slugs {
	private $plugin;
	public function __construct( $plugin ) {
		$this->plugin = $plugin;
	}
	public function register() {}
	public function translate_url( $url, $lang ) {
		return $url;
	}
	public function find_page_by_path( $path, $lang ) {
		return 0;
	}
}
