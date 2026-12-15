<?php
/**
 * Html_Tags class.
 *
 * @package TuedionCookie
 */

declare(strict_types=1);

namespace Tuedion\CookieConsent\Consent;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Finds the elements of a page as the browser does, with the WordPress HTML API. Text that looks like a
 * tag inside a comment, a script or an attribute value is not an element.
 *
 * The HTML API alone does not follow SVG: it reads an inline icon with <title/> as an open title and skips
 * the rest of the page. This class switches the parser for the content of SVG elements.
 */
final class Html_Tags extends \WP_HTML_Tag_Processor {

	/**
	 * HTML elements that end an open SVG element (HTML standard, "parsing main inforeign").
	 */
	private const ENDS_SVG = array( 'B', 'BIG', 'BLOCKQUOTE', 'BODY', 'BR', 'CENTER', 'CODE', 'DD', 'DIV', 'DL', 'DT', 'EM', 'EMBED', 'H1', 'H2', 'H3', 'H4', 'H5', 'H6', 'HEAD', 'HR', 'I', 'IMG', 'LI', 'LISTING', 'MENU', 'META', 'NOBR', 'OL', 'P', 'PRE', 'RUBY', 'S', 'SMALL', 'SPAN', 'STRONG', 'STRIKE', 'SUB', 'SUP', 'TABLE', 'TT', 'U', 'UL', 'VAR' );

	/**
	 * Namespaces around the current one, outermost first.
	 *
	 * @var list<string>
	 */
	private array $outer_namespaces = array();

	/**
	 * Go to the next element with this name.
	 *
	 * @param string $name Tag name in upper case, for example 'SCRIPT'.
	 * @return bool False when there is no such element.
	 */
	public function next_element( string $name ): bool {
		while ( $this->next_tag( array( 'tag_closers' => 'visit' ) ) ) {
			$tag    = (string) $this->get_tag();
			$in_svg = 'svg' === $this->get_namespace();

			if ( $this->is_tag_closer() ) {
				if ( $this->outer_namespaces && ( $in_svg ? 'SVG' : 'FOREIGNOBJECT' ) === $tag ) {
					$this->change_parsing_namespace( array_pop( $this->outer_namespaces ) );
				}
				continue;
			}

			if ( $in_svg && in_array( $tag, self::ENDS_SVG, true ) ) {
				$this->outer_namespaces = array();
				$this->change_parsing_namespace( 'html' );
			} elseif ( ( 'SVG' === $tag || ( $in_svg && 'FOREIGNOBJECT' === $tag ) ) && ! $this->has_self_closing_flag() ) {
				$this->outer_namespaces[] = $this->get_namespace();
				$this->change_parsing_namespace( 'SVG' === $tag ? 'svg' : 'html' );
			}

			if ( $name === $tag ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * A text attribute of the current element, decoded and without spaces around it.
	 *
	 * @param string $name Attribute name.
	 * @return string Empty for a missing attribute or an attribute without value.
	 */
	public function get_text( string $name ): string {
		$value = $this->get_attribute( $name );
		return is_string( $value ) ? trim( $value ) : '';
	}

	/**
	 * Position and length of the current element in the page. For elements such as IFRAME and SCRIPT this
	 * includes the content and the closing tag.
	 *
	 * @return array{int, int} Start and length in bytes.
	 */
	public function get_span(): array {
		$this->set_bookmark( 'tdcc' );
		$span = $this->bookmarks['tdcc'];
		return array( $span->start, $span->length );
	}
}
