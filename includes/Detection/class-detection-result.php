<?php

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
	 * @var list<Evidence>
	 */
	private array $evidence = array();

	/**
	 * @param string       $id
	 * @param string       $name
	 * @param string       $category
	 * @param string       $provider
	 * @param string       $type
	 * @param list<string> $auto_clear
	 * @param bool         $is_managed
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
	 * @param Evidence $evidence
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
