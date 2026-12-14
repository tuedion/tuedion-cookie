<?php
/**
 * Detection_Result class.
 *
 * @package TuedionCookie
 */

declare(strict_types=1);

namespace Tuedion\CookieConsent\Detection;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Structured container representing a detected tracking service and its evidence trail.
 */
final class Detection_Result {

	/**
	 * Evidence items, without duplicates.
	 *
	 * @var list<Evidence>
	 */
	private array $evidence = array();

	/**
	 * Create the detection result of one service.
	 *
	 * @param string   $id         Service ID.
	 * @param string   $name       Service name.
	 * @param string   $category   Consent category.
	 * @param string   $provider   Optional. Provider name. Default empty.
	 * @param string   $type       Optional. Resource type. Default 'script'.
	 * @param string[] $auto_clear Optional. Cookie name patterns to delete when consent is withdrawn. Default empty array.
	 * @param bool     $is_managed Optional. Whether the plugin manages the service. Default true.
	 */
	public function __construct(
		public readonly string $id,
		public readonly string $name,
		public readonly string $category,
		public readonly string $provider = '',
		public readonly string $type = 'script',
		public readonly array $auto_clear = array(),
		public readonly bool $is_managed = true,
	) {
	}

	/**
	 * Add an evidence artifact with deduplication.
	 *
	 * @param Evidence $evidence Evidence item.
	 */
	public function add_evidence( Evidence $evidence ): void {
		foreach ( $this->evidence as $existing ) {
			if ( $existing->type === $evidence->type && $existing->value === $evidence->value ) {
				return;
			}
		}
		$this->evidence[] = $evidence;
	}

	/**
	 * Get calculated confidence score.
	 *
	 * @return int
	 */
	public function get_confidence_score(): int {
		return Confidence_Scorer::calculate_score( $this->evidence );
	}

	/**
	 * Export to normalized array structure for admin UI and persistence.
	 *
	 * @return array<string, mixed>
	 */
	public function to_array(): array {
		$score = $this->get_confidence_score();
		$tier  = Confidence_Scorer::get_level( $score );

		$evidence_export = array_map( static fn( Evidence $e ) => $e->to_array(), $this->evidence );
		$sources_export  = array_map( static fn( Evidence $e ) => $e->label, $this->evidence );

		return array(
			'id'               => $this->id,
			'name'             => $this->name,
			'category'         => $this->category,
			'provider'         => $this->provider,
			'type'             => $this->type,
			'auto_clear'       => $this->auto_clear,
			'is_managed'       => $this->is_managed,
			'confidence_score' => $score,
			'confidence_tier'  => $tier['level'],
			'confidence_label' => $tier['label'],
			'badge_class'      => $tier['badge_class'],
			'evidence'         => $evidence_export,
			'source'           => ! empty( $sources_export[0] ) ? $sources_export[0] : $this->name,
			'sources'          => $sources_export,
		);
	}
}
