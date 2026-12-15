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
 * The HTML API alone differs from a browser in three places, and each of them could hide the rest of the page:
 * - SVG and MathML: it reads an inline icon with <title/> as an open title.
 * - NOSCRIPT: a browser with JavaScript reads the content as text up to the closing tag. The HTML API reads
 *   tags in it, and one of them without an end, such as <iframe ... />, takes in everything that follows.
 * - A tag without an end stops it. This class goes on with the next element that the caller looks for.
 */
final class Html_Tags extends \WP_HTML_Tag_Processor {

	/**
	 * The parent class allows 1000 jumps. A page can have more NOSCRIPT elements than that.
	 */
	public const MAX_SEEK_OPS = 1000000;

	/**
	 * How often the search goes on after a tag without an end. Such a tag makes the parser read the whole
	 * rest of the page, so hostile content could otherwise slow the page down.
	 */
	private const MAX_RECOVERIES = 100;

	/**
	 * How many NOSCRIPT elements can hold a tag without an end. After that the content of NOSCRIPT is
	 * skipped. A browser with JavaScript does not load anything from it.
	 */
	private const MAX_BROKEN_NOSCRIPTS = 100;

	/**
	 * HTML elements that end an open SVG or MathML element (HTML standard, "parsing main inforeign").
	 */
	private const ENDS_FOREIGN = array( 'B', 'BIG', 'BLOCKQUOTE', 'BODY', 'BR', 'CENTER', 'CODE', 'DD', 'DIV', 'DL', 'DT', 'EM', 'EMBED', 'H1', 'H2', 'H3', 'H4', 'H5', 'H6', 'HEAD', 'HR', 'I', 'IMG', 'LI', 'LISTING', 'MENU', 'META', 'NOBR', 'OL', 'P', 'PRE', 'RUBY', 'S', 'SMALL', 'SPAN', 'STRONG', 'STRIKE', 'SUB', 'SUP', 'TABLE', 'TT', 'U', 'UL', 'VAR' );

	/**
	 * SVG and MathML elements that hold HTML content.
	 */
	private const HOLDS_HTML = array(
		'svg'  => array( 'FOREIGNOBJECT', 'DESC', 'TITLE' ),
		'math' => array( 'MI', 'MO', 'MN', 'MS', 'MTEXT' ),
	);

	/**
	 * Open elements that changed the namespace, outermost first: tag name and the namespace around it.
	 *
	 * @var list<array{string, string}>
	 */
	private array $open = array();

	/**
	 * Whether the parser is inside NOSCRIPT. The bookmark "noscript" is then at its closing tag.
	 *
	 * @var bool
	 */
	private bool $in_noscript = false;

	/**
	 * Whether the search goes on at the closing tag of the NOSCRIPT element, not after the current element.
	 *
	 * @var bool
	 */
	private bool $leaves_noscript = false;

	/**
	 * Where next_element() goes on, or null to go on after the current element.
	 *
	 * @var int|null
	 */
	private ?int $continue_at = null;

	/**
	 * Number of searches after a tag without an end.
	 *
	 * @var int
	 */
	private int $recoveries = 0;

	/**
	 * Number of NOSCRIPT elements with a tag without an end.
	 *
	 * @var int
	 */
	private int $broken_noscripts = 0;

	/**
	 * Go to the next element with this name.
	 *
	 * @param string $name Tag name in upper case, for example 'SCRIPT'.
	 * @return bool False when there is no such element.
	 */
	public function next_element( string $name ): bool {
		while ( $this->go_to_next_tag() || $this->recover( $name ) ) {
			$this->leave_noscript_at_its_end();

			$tag = (string) $this->get_tag();
			if ( $this->is_tag_closer() ) {
				$this->close( $tag );
				continue;
			}

			$this->open( $tag );
			if ( $name === $tag ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Go to the next opening or closing tag.
	 */
	private function go_to_next_tag(): bool {
		if ( null !== $this->continue_at ) {
			$offset            = $this->continue_at;
			$this->continue_at = null;
			return $this->jump( $offset );
		}

		if ( ! $this->leaves_noscript && $this->next_tag( array( 'tag_closers' => 'visit' ) ) ) {
			return true;
		}

		// The current element, or a tag without an end, took in the closing tag of NOSCRIPT.
		$this->leaves_noscript = false;
		if ( ! $this->in_noscript ) {
			return false;
		}
		++$this->broken_noscripts;
		return $this->jump( $this->bookmarks['noscript']->start );
	}

	/**
	 * After a tag without an end: go to the next element that the caller looks for.
	 *
	 * @param string $name Tag name in upper case.
	 */
	private function recover( string $name ): bool {
		$from = $this->has_bookmark( 'tag' ) ? $this->bookmarks['tag']->start + 1 : 0;
		while ( $this->paused_at_incomplete_token() && $this->recoveries < self::MAX_RECOVERIES ) {
			++$this->recoveries;
			$offset = stripos( $this->html, '<' . $name, min( $from, strlen( $this->html ) ) );
			if ( false === $offset ) {
				return false;
			}
			if ( $this->jump( $offset ) ) {
				return true;
			}
			$from = $this->bookmarks['jump']->start + 1;
		}
		return false;
	}

	/**
	 * Go to the first tag at or after a position.
	 *
	 * @param int $offset Position in bytes.
	 */
	private function jump( int $offset ): bool {
		$this->bookmarks['jump'] = new \WP_HTML_Span( $offset, 0 );
		return $this->seek( 'jump' ) && ( '#tag' === $this->get_token_type() || $this->next_tag( array( 'tag_closers' => 'visit' ) ) );
	}

	/**
	 * Compare the current tag with the end of the open NOSCRIPT element.
	 */
	private function leave_noscript_at_its_end(): void {
		$this->set_bookmark( 'tag' );
		if ( ! $this->in_noscript ) {
			return;
		}

		$tag = $this->bookmarks['tag'];
		$end = $this->bookmarks['noscript']->start;
		if ( $tag->start >= $end ) {
			// SVG and MathML elements that are still open were only text for the browser.
			$this->in_noscript = false;
			$this->open        = array();
			$this->change_parsing_namespace( 'html' );
		} elseif ( $tag->start + $tag->length > $end ) {
			$this->leaves_noscript = true;
		}
	}

	/**
	 * Follow an opening tag: NOSCRIPT, SVG, MathML and the elements that end them.
	 *
	 * @param string $tag Tag name in upper case.
	 */
	private function open( string $tag ): void {
		$namespace = $this->get_namespace();

		if ( 'html' !== $namespace && ( in_array( $tag, self::ENDS_FOREIGN, true ) || ( 'FONT' === $tag && $this->has_font_attribute() ) ) ) {
			$this->end_foreign_elements();
			return;
		}

		if ( 'NOSCRIPT' === $tag && 'html' === $namespace && ! $this->in_noscript ) {
			if ( 1 === preg_match( '~</noscript[\s/>]~i', $this->html, $match, PREG_OFFSET_CAPTURE, $this->bookmarks['tag']->start ) ) {
				$this->bookmarks['noscript'] = new \WP_HTML_Span( $match[0][1], 0 );
				$this->in_noscript           = true;
				$this->leaves_noscript       = $this->broken_noscripts >= self::MAX_BROKEN_NOSCRIPTS;
			}
			return;
		}

		$inner = null;
		if ( 'SVG' === $tag || 'MATH' === $tag ) {
			$inner = strtolower( $tag );
		} elseif ( in_array( $tag, self::HOLDS_HTML[ $namespace ] ?? array(), true )
			|| ( 'math' === $namespace && 'ANNOTATION-XML' === $tag && in_array( strtolower( $this->get_text( 'encoding' ) ), array( 'text/html', 'application/xhtml+xml' ), true ) )
		) {
			$inner = 'html';
		}
		if ( null !== $inner && ! $this->has_self_closing_flag() ) {
			$this->open[] = array( $tag, $namespace );
			$this->change_parsing_namespace( $inner );
		}
	}

	/**
	 * Follow a closing tag.
	 *
	 * @param string $tag Tag name in upper case.
	 */
	private function close( string $tag ): void {
		if ( 'html' !== $this->get_namespace() && ( 'P' === $tag || 'BR' === $tag ) ) {
			$this->end_foreign_elements();
			return;
		}
		for ( $index = count( $this->open ) - 1; $index >= 0; $index-- ) {
			if ( $this->open[ $index ][0] === $tag ) {
				$this->change_parsing_namespace( $this->open[ $index ][1] );
				$this->open = array_slice( $this->open, 0, $index );
				return;
			}
		}
	}

	/**
	 * Leave the open SVG and MathML elements up to the nearest HTML content.
	 */
	private function end_foreign_elements(): void {
		while ( $this->open && 'html' !== $this->get_namespace() ) {
			$this->change_parsing_namespace( array_pop( $this->open )[1] );
		}
	}

	/**
	 * A FONT element ends SVG and MathML only when it has one of these attributes.
	 */
	private function has_font_attribute(): bool {
		return null !== $this->get_attribute( 'color' ) || null !== $this->get_attribute( 'face' ) || null !== $this->get_attribute( 'size' );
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
	 * The address of the current SCRIPT element. In SVG it is in the attribute "href".
	 */
	public function get_script_address(): string {
		$address = $this->get_text( 'src' );
		if ( '' === $address && 'html' !== $this->get_namespace() ) {
			$address = $this->get_text( 'href' );
			return '' !== $address ? $address : $this->get_text( 'xlink:href' );
		}
		return $address;
	}

	/**
	 * The code of the current SCRIPT element.
	 */
	public function get_script_code(): string {
		if ( 'html' === $this->get_namespace() ) {
			return $this->get_modifiable_text();
		}
		// In SVG and MathML the element is only the opening tag, and the code can hold character references.
		$start = $this->bookmarks['tag']->start + $this->bookmarks['tag']->length;
		$end   = stripos( $this->html, '</script', $start );
		return html_entity_decode( substr( $this->html, $start, false === $end ? null : $end - $start ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	}

	/**
	 * Position and length of the current element in the page. For elements such as IFRAME and SCRIPT this
	 * includes the content and the closing tag. For an element without a closing tag of its own it is the
	 * opening tag, and next_element() goes on directly after it.
	 *
	 * Use this method only when the page is not changed with set_attribute().
	 *
	 * @param int $length Length of the page. A closing tag after it does not count.
	 * @return array{int, int} Start and length in bytes.
	 */
	public function take_element( int $length ): array {
		$tag = $this->bookmarks['tag'];
		if ( ! $this->leaves_noscript && $tag->start + $tag->length <= $length ) {
			return array( $tag->start, $tag->length );
		}

		$opening_tag = '~\G<[a-z][^\s/>]*+(?:[^>=]|=\s*+(?:"[^"]*+"|\'[^\']*+\'|(?!["\'])))*+>~i';
		$end         = 1 === preg_match( $opening_tag, $this->html, $match, 0, $tag->start )
			? $tag->start + strlen( $match[0] )
			: (int) strpos( $this->html, '>', $tag->start ) + 1;

		$this->leaves_noscript = false;
		$this->continue_at     = $end;
		return array( $tag->start, $end - $tag->start );
	}
}
