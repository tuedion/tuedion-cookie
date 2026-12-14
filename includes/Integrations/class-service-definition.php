<?php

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
	 * @param string       $id
	 * @param string       $name
	 * @param string       $category
	 * @param string       $provider
	 * @param list<string> $domains
	 * @param list<string> $script_patterns
	 * @param list<string> $inline_patterns
	 * @param list<string> $iframe_patterns
	 * @param list<string> $wp_handles
	 * @param list<string> $auto_clear
	 * @param string       $description
	 * @param string       $type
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
