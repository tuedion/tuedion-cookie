<?php
/**
 * Confidence_Scorer class.
 *
 * @package TuedionCookie
 */

declare(strict_types=1);

namespace Tuedion\CookieConsent\Detection;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Calculates multi-factor confidence scores and classifies detection certainty.
 */
final class Confidence_Scorer {

	/**
	 * Compute composite confidence score (0 - 100) from list of evidence items.
	 *
	 * @param Evidence[] $evidence_list Evidence items of one service.
	 * @return int
	 */
	public static function calculate_score( array $evidence_list ): int {
		if ( empty( $evidence_list ) ) {
			return 0;
		}

		$total      = 0;
		$seen_types = array();

		foreach ( $evidence_list as $ev ) {
			// First item of each evidence type gives full weight; duplicates of same type add diminishing weight (+5).
			$type = $ev->type;
			if ( ! isset( $seen_types[ $type ] ) ) {
				$total              += $ev->weight;
				$seen_types[ $type ] = 1;
			} else {
				$total += 5;
			}
		}

		return min( 100, max( 0, $total ) );
	}

	/**
	 * Determine the qualitative confidence tier based on score.
	 *
	 * @param int $score Score from 0 to 100.
	 * @return array{level: string, label: string, badge_class: string}
	 */
	public static function get_level( int $score ): array {
		if ( $score >= 90 ) {
			return array(
				'level'       => 'confirmed',
				'label'       => __( 'Confirmed', 'tuedion-cookie' ),
				'badge_class' => 'tdcc-badge-confirmed',
			);
		}

		if ( $score >= 70 ) {
			return array(
				'level'       => 'very_likely',
				'label'       => __( 'Very Likely', 'tuedion-cookie' ),
				'badge_class' => 'tdcc-badge-very-likely',
			);
		}

		if ( $score >= 50 ) {
			return array(
				'level'       => 'probable',
				'label'       => __( 'Probable', 'tuedion-cookie' ),
				'badge_class' => 'tdcc-badge-probable',
			);
		}

		if ( $score >= 30 ) {
			return array(
				'level'       => 'possible',
				'label'       => __( 'Possible', 'tuedion-cookie' ),
				'badge_class' => 'tdcc-badge-possible',
			);
		}

		return array(
			'level'       => 'weak',
			'label'       => __( 'Weak Signal', 'tuedion-cookie' ),
			'badge_class' => 'tdcc-badge-weak',
		);
	}
}
