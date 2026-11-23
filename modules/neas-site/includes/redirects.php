<?php
/**
 * Permanent redirects from addresses of the old site to the new pages.
 *
 * The old pages may still exist (they are only deleted after the launch);
 * visitors are sent to the new address anyway.
 *
 * @package NEAS
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function neas_redirect_map() {
	$organization = '/nossa-organizacao/#coordenadorias';
	return array(
		'paletras-publicas'    => '/palestras/',
		'palestras-anteriores' => '/gravacoes/',
		'administracao'        => '/nossa-organizacao/',
		'atendimento-fraterno' => '/atividades-do-neas/#atendimento',
		// The donation shop is private for now; its page is WooCommerce's shop and would show an empty list.
		'mensalidades-e-doacoes' => '/#doe',
		'ccg'                  => $organization,
		'ceme'                 => $organization,
		'cesde'                => $organization,
		'cecj'                 => $organization,
		'ced'                  => $organization,
		'cae-2'                => $organization,
		'caps'                 => $organization,
		'ctg'                  => $organization,
		'cpt'                  => $organization,
		'cem'                  => $organization,
		'cem/gem'              => $organization,
	);
}

add_action(
	'template_redirect',
	function () {
		if ( is_admin() || wp_doing_ajax() ) {
			return;
		}
		$uri  = isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$path = trim( (string) wp_parse_url( $uri, PHP_URL_PATH ), '/' );
		$home = trim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' );
		if ( '' !== $home && 0 === strpos( $path, $home . '/' ) ) {
			$path = substr( $path, strlen( $home ) + 1 );
		}
		$map = neas_redirect_map();
		if ( isset( $map[ $path ] ) ) {
			wp_safe_redirect( home_url( $map[ $path ] ), 301, 'NEAS' );
			exit;
		}
	},
	1
);
