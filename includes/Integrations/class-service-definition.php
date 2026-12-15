<?php
/**
 * Service_Definition class.
 *
 * @package TuedionCookie
 */

declare(strict_types=1);

namespace Tuedion\CookieConsent\Integrations;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Value object representing a service definition within Tuedion Service Registry.
 */
final class Service_Definition {

	/**
	 * Create a service definition.
	 *
	 * @param string   $id              Service ID.
	 * @param string   $name            Service name.
	 * @param string   $category        Default consent category.
	 * @param string   $provider        Provider name.
	 * @param string[] $domains         Optional. Domains that the service loads from. Default empty array.
	 * @param string[] $script_patterns Optional. Patterns that match script URLs. Default empty array.
	 * @param string[] $inline_patterns Optional. Patterns that match inline script code. Default empty array.
	 * @param string[] $iframe_patterns Optional. Patterns that match iframe URLs. Default empty array.
	 * @param string[] $wp_handles      Optional. WordPress script handles of the service. Default empty array.
	 * @param string[] $auto_clear      Optional. Cookie name patterns to delete when consent is withdrawn. Default empty array.
	 * @param string   $description     Optional. Short description. Default empty.
	 * @param string   $type            Optional. Resource type. Default 'script'.
	 * @param string[] $own_host_files  Optional. Script files that a site can host on any domain, for example '/matomo.js'. Default empty array.
	 */
	public function __construct(
		public readonly string $id,
		public readonly string $name,
		public readonly string $category,
		public readonly string $provider,
		public readonly array $domains = array(),
		public readonly array $script_patterns = array(),
		public readonly array $inline_patterns = array(),
		public readonly array $iframe_patterns = array(),
		public readonly array $wp_handles = array(),
		public readonly array $auto_clear = array(),
		public readonly string $description = '',
		public readonly string $type = 'script',
		public readonly array $own_host_files = array(),
	) {
	}

	/**
	 * Convert to classic recipe array for backward compatibility.
	 *
	 * @return array<string, mixed>
	 */
	public function to_array(): array {
		return array(
			'id'          => $this->id,
			'name'        => $this->name,
			'category'    => $this->category,
			'provider'    => $this->provider,
			'type'        => $this->type,
			'handles'     => $this->wp_handles,
			'domains'     => $this->domains,
			'patterns'    => $this->iframe_patterns,
			'auto_clear'  => $this->auto_clear,
			'description' => $this->description,
		);
	}
}
