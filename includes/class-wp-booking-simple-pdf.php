<?php
/**
 * Small PDF writer for the yearly statement: text, lines and tables on A4
 * pages with the PDF standard font, so no library has to be shipped.
 *
 * @package WP_Booking_Simple
 * @since 1.35.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WP_Booking_Simple_Pdf Class
 */
class WP_Booking_Simple_Pdf {

	const WIDTH  = 595.28;
	const HEIGHT = 841.89;
	const MARGIN = 42;

	/**
	 * Glyph widths (1/1000 em) of the characters 32-255, regular and bold.
	 */
	const WIDTHS = array(
		array( 278, 278, 355, 556, 556, 889, 667, 191, 333, 333, 389, 584, 278, 333, 278, 278, 556, 556, 556, 556, 556, 556, 556, 556, 556, 556, 278, 278, 584, 584, 584, 556, 1015, 667, 667, 722, 722, 667, 611, 778, 722, 278, 500, 667, 556, 833, 722, 778, 667, 778, 722, 667, 611, 722, 667, 944, 667, 667, 611, 278, 278, 278, 469, 556, 333, 556, 556, 500, 556, 556, 278, 556, 556, 222, 222, 500, 222, 833, 556, 556, 556, 556, 333, 500, 278, 556, 500, 722, 500, 500, 500, 334, 260, 334, 584, 350, 556, 350, 222, 556, 333, 1000, 556, 556, 333, 1000, 667, 333, 1000, 350, 611, 350, 350, 222, 222, 333, 333, 350, 556, 1000, 333, 1000, 500, 333, 944, 350, 500, 667, 278, 333, 556, 556, 556, 556, 260, 556, 333, 737, 370, 556, 584, 333, 737, 333, 400, 584, 333, 333, 333, 556, 537, 278, 333, 333, 365, 556, 834, 834, 834, 611, 667, 667, 667, 667, 667, 667, 1000, 722, 667, 667, 667, 667, 278, 278, 278, 278, 722, 722, 778, 778, 778, 778, 778, 584, 778, 722, 722, 722, 722, 667, 667, 611, 556, 556, 556, 556, 556, 556, 889, 500, 556, 556, 556, 556, 278, 278, 278, 278, 556, 556, 556, 556, 556, 556, 556, 584, 611, 556, 556, 556, 556, 500, 556, 500 ),
		array( 278, 333, 474, 556, 556, 889, 722, 238, 333, 333, 389, 584, 278, 333, 278, 278, 556, 556, 556, 556, 556, 556, 556, 556, 556, 556, 333, 333, 584, 584, 584, 611, 975, 722, 722, 722, 722, 667, 611, 778, 722, 278, 556, 722, 611, 833, 722, 778, 667, 778, 722, 667, 611, 722, 667, 944, 667, 667, 611, 333, 278, 333, 584, 556, 333, 556, 611, 556, 611, 556, 333, 611, 611, 278, 278, 556, 278, 889, 611, 611, 611, 611, 389, 556, 333, 611, 556, 778, 556, 556, 500, 389, 280, 389, 584, 350, 556, 350, 278, 556, 500, 1000, 556, 556, 333, 1000, 667, 333, 1000, 350, 611, 350, 350, 278, 278, 500, 500, 350, 556, 1000, 333, 1000, 556, 333, 944, 350, 500, 667, 278, 333, 556, 556, 556, 556, 280, 556, 333, 737, 370, 556, 584, 333, 737, 333, 400, 584, 333, 333, 333, 611, 556, 278, 333, 333, 365, 556, 834, 834, 834, 611, 722, 722, 722, 722, 722, 722, 1000, 722, 667, 667, 667, 667, 278, 278, 278, 278, 722, 722, 778, 778, 778, 778, 778, 584, 778, 722, 722, 722, 722, 667, 667, 611, 556, 556, 556, 556, 556, 556, 889, 556, 556, 556, 556, 556, 278, 278, 278, 278, 611, 611, 611, 611, 611, 611, 611, 584, 611, 611, 611, 611, 611, 556, 611, 556 ),
	);

	/** @var string[] Content of each page. */
	private $pages = array();

	/** @var float Distance of the cursor from the top of the page. */
	private $y = 0;

	/** @var string Document title. */
	private $title;

	/** @var string Text at the left of each footer. */
	private $footer;

	/** @var string Accent color as a PDF "r g b" triple. */
	private $accent;

	/**
	 * Start a document.
	 *
	 * @param string $title  Document title.
	 * @param string $footer Footer text.
	 * @param string $accent Accent color (#rrggbb).
	 */
	public function __construct( $title, $footer, $accent = '#1d2327' ) {
		$this->title  = $title;
		$this->footer = $footer;
		$this->accent = self::rgb( $accent );
		$this->add_page();
	}

	/**
	 * Hex color as a PDF triple.
	 *
	 * @param string $hex Color.
	 * @return string
	 */
	private static function rgb( $hex ) {
		if ( ! preg_match( '/^#[0-9a-f]{6}$/i', (string) $hex ) ) {
			$hex = '#1d2327';
		}

		return implode(
			' ',
			array_map(
				static function ( $part ) {
					return self::num( hexdec( $part ) / 255, 3 );
				},
				str_split( substr( $hex, 1 ), 2 )
			)
		);
	}

	/**
	 * Number with a decimal point, whatever the server's locale.
	 *
	 * @param float $n        Number.
	 * @param int   $decimals Decimals.
	 * @return string
	 */
	private static function num( $n, $decimals = 2 ) {
		return number_format( (float) $n, $decimals, '.', '' );
	}

	/**
	 * Convert UTF-8 text to the encoding of the standard font.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function encode( $text ) {
		// Some languages group digits with a narrow space the font lacks.
		$text = str_replace( array( "\u{202F}", "\u{2009}", "\u{2212}" ), array( "\u{00A0}", "\u{00A0}", '-' ), (string) $text );
		$text = preg_replace( '/[\x00-\x1F\x7F]+/', ' ', $text );
		$out  = function_exists( 'iconv' ) ? @iconv( 'UTF-8', 'Windows-1252//TRANSLIT', $text ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged

		if ( false === $out && function_exists( 'mb_convert_encoding' ) ) {
			$out = mb_convert_encoding( $text, 'Windows-1252', 'UTF-8' );
		}

		return false === $out ? preg_replace( '/[^\x20-\x7E]+/', '?', $text ) : $out;
	}

	/**
	 * Width of encoded text in points.
	 *
	 * @param string $encoded Encoded text.
	 * @param float  $size    Font size.
	 * @param bool   $bold    Bold.
	 * @return float
	 */
	private static function text_width( $encoded, $size, $bold ) {
		$sum    = 0;
		$widths = self::WIDTHS[ $bold ? 1 : 0 ];

		for ( $i = 0, $n = strlen( $encoded ); $i < $n; $i++ ) {
			$code = ord( $encoded[ $i ] ) - 32;
			$sum += isset( $widths[ $code ] ) ? $widths[ $code ] : 0;
		}

		return $sum * $size / 1000;
	}

	/**
	 * Shorten encoded text until it fits.
	 *
	 * @param string $encoded Encoded text.
	 * @param float  $max     Width in points.
	 * @param float  $size    Font size.
	 * @param bool   $bold    Bold.
	 * @return string
	 */
	private static function fit( $encoded, $max, $size, $bold ) {
		if ( self::text_width( $encoded, $size, $bold ) <= $max ) {
			return $encoded;
		}

		while ( '' !== $encoded && self::text_width( $encoded . "\x85", $size, $bold ) > $max ) {
			$encoded = (string) substr( $encoded, 0, -1 );
		}

		return rtrim( $encoded ) . "\x85";
	}

	/**
	 * Start a new page.
	 */
	private function add_page() {
		$this->pages[] = '';
		$this->y       = self::MARGIN;
	}

	/**
	 * Move to a new page unless this much height is left.
	 *
	 * @param float $height Height in points.
	 * @return bool Whether a page was added.
	 */
	private function need( $height ) {
		if ( $this->y + $height <= self::HEIGHT - self::MARGIN - 22 ) {
			return false;
		}

		$this->add_page();

		return true;
	}

	/**
	 * Draw one line of text.
	 *
	 * @param float  $x     Left edge (right edge with $align "right").
	 * @param float  $y     Baseline from the top.
	 * @param string $text  Text.
	 * @param float  $size  Font size.
	 * @param bool   $bold  Bold.
	 * @param string $color PDF color triple.
	 * @param string $align left|right.
	 * @param float  $max   Largest width (0 = any).
	 */
	private function put( $x, $y, $text, $size, $bold = false, $color = '0.114 0.137 0.153', $align = 'left', $max = 0 ) {
		$encoded = self::encode( $text );
		$encoded = $max > 0 ? self::fit( $encoded, $max, $size, $bold ) : $encoded;
		$x       = 'right' === $align ? $x - self::text_width( $encoded, $size, $bold ) : $x;

		$this->pages[ count( $this->pages ) - 1 ] .= sprintf(
			"BT %s rg /F%d %s Tf %s %s Td (%s) Tj ET\n",
			$color,
			$bold ? 2 : 1,
			self::num( $size ),
			self::num( $x ),
			self::num( self::HEIGHT - $y ),
			strtr( $encoded, array( '\\' => '\\\\', '(' => '\\(', ')' => '\\)' ) )
		);
	}

	/**
	 * Draw a filled rectangle.
	 *
	 * @param float  $x      Left.
	 * @param float  $y      Top.
	 * @param float  $w      Width.
	 * @param float  $h      Height.
	 * @param string $color  PDF color triple.
	 */
	private function box( $x, $y, $w, $h, $color ) {
		$this->pages[ count( $this->pages ) - 1 ] .= sprintf( "%s rg %s %s %s %s re f\n", $color, self::num( $x ), self::num( self::HEIGHT - $y - $h ), self::num( $w ), self::num( $h ) );
	}

	/**
	 * Title block at the top of the document.
	 *
	 * @param string $title    Title.
	 * @param string $subtitle Line above it.
	 */
	public function header( $title, $subtitle ) {
		$this->put( self::MARGIN, $this->y + 10, $subtitle, 10, false, '0.392 0.412 0.439' );
		$this->put( self::MARGIN, $this->y + 36, $title, 22, true );
		$this->box( self::MARGIN, $this->y + 48, 46, 2.5, $this->accent );
		$this->y += 72;
	}

	/**
	 * A row of key figures.
	 *
	 * @param array $figures Label => value.
	 */
	public function figures( $figures ) {
		$gap   = 8;
		$width = ( self::WIDTH - 2 * self::MARGIN + $gap ) / count( $figures ) - $gap;
		$x     = self::MARGIN;

		foreach ( $figures as $label => $value ) {
			$this->box( $x, $this->y, $width, 44, '0.965 0.965 0.969' );
			$this->put( $x + 9, $this->y + 16, $label, 8, false, '0.392 0.412 0.439', 'left', $width - 14 );
			$this->put( $x + 9, $this->y + 33, $value, 12, true, '0.114 0.137 0.153', 'left', $width - 14 );
			$x += $width + $gap;
		}

		$this->y += 58;
	}

	/**
	 * A section heading, kept together with the lines that follow.
	 *
	 * @param string $text Heading.
	 * @param string $note Small explanation ('' for none).
	 */
	public function heading( $text, $note = '' ) {
		$this->need( 92 );
		$this->y += 16;
		$this->put( self::MARGIN, $this->y + 11, $text, 13, true );
		$this->y += 20;

		if ( '' !== $note ) {
			$this->note( $note );
		}
	}

	/**
	 * Small grey text, wrapped.
	 *
	 * @param string $text Text.
	 */
	public function note( $text ) {
		$max  = self::WIDTH - 2 * self::MARGIN;
		$line = '';

		foreach ( array_merge( explode( ' ', $text ), array( null ) ) as $word ) {
			$next = trim( $line . ' ' . $word );

			if ( null === $word || self::text_width( self::encode( $next ), 8.5, false ) > $max ) {
				$this->need( 12 );
				$this->put( self::MARGIN, $this->y + 9, $line, 8.5, false, '0.392 0.412 0.439' );
				$this->y += 12;
				$next     = (string) $word;
			}
			$line = $next;
		}

		$this->y += 2;
	}

	/**
	 * A table; its head is repeated on every page.
	 *
	 * @param array $columns List of array( label, width share, 'left'|'right'|'bar' ).
	 * @param array $rows    Rows of cell texts.
	 * @param array $total   Cells of the total row (empty for none).
	 */
	public function table( $columns, $rows, $total = array() ) {
		$space = self::WIDTH - 2 * self::MARGIN;
		$share = array_sum( array_column( $columns, 1 ) );
		$line  = function ( $cells, $bold, $color, $size ) use ( $columns, $space, $share ) {
			$x = self::MARGIN;

			foreach ( $columns as $i => $column ) {
				$width = $column[1] / $share * $space;
				$right = 'right' === $column[2];
				if ( 'bar' === $column[2] ) {
					// A number from 0 to 1 as a bar; the head has text here.
					if ( isset( $cells[ $i ] ) && is_numeric( $cells[ $i ] ) && $cells[ $i ] > 0 ) {
						$this->box( $x + 4, $this->y + 6, max( 1, ( $width - 8 ) * min( 1, $cells[ $i ] ) ), 6, $this->accent );
					}
					$x += $width;
					continue;
				}
				$this->put( $right ? $x + $width - 4 : $x + 4, $this->y + 12, isset( $cells[ $i ] ) ? $cells[ $i ] : '', $size, $bold, $color, $column[2], $width - 8 );
				$x += $width;
			}

			$this->y += 17;
		};
		$head = function () use ( $line, $columns, $space ) {
			$this->box( self::MARGIN, $this->y, $space, 17, '0.965 0.965 0.969' );
			$line( array_column( $columns, 0 ), true, '0.235 0.263 0.290', 8 );
		};

		$this->need( 51 );
		$head();

		foreach ( $rows as $row ) {
			if ( $this->need( 17 ) ) {
				$head();
			}
			$line( $row, false, '0.114 0.137 0.153', 8.5 );
			$this->box( self::MARGIN, $this->y, $space, 0.5, '0.878 0.882 0.890' );
		}

		if ( $total ) {
			if ( $this->need( 19 ) ) {
				$head();
			}
			$this->box( self::MARGIN, $this->y, $space, 1, $this->accent );
			$this->y += 1;
			$line( $total, true, '0.114 0.137 0.153', 8.5 );
		}
	}

	/**
	 * The finished file.
	 *
	 * @return string
	 */
	public function output() {
		$count   = count( $this->pages );
		$objects = array(
			1 => '<< /Type /Catalog /Pages 2 0 R >>',
			3 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',
			4 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>',
			5 => '<< /Title (' . strtr( self::encode( $this->title ), array( '\\' => '\\\\', '(' => '\\(', ')' => '\\)' ) ) . ') /Producer (WP Booking Simple) >>',
		);
		$kids    = array();
		$pages   = $this->pages;

		foreach ( $pages as $i => $unused ) {
			// Footer, drawn last because it names the number of pages.
			$this->pages = array_slice( $pages, 0, $i + 1 );
			$this->put( self::MARGIN, self::HEIGHT - 28, $this->footer, 8, false, '0.392 0.412 0.439', 'left', 420 );
			$this->put( self::WIDTH - self::MARGIN, self::HEIGHT - 28, ( $i + 1 ) . ' / ' . $count, 8, false, '0.392 0.412 0.439', 'right' );

			$stream = $this->pages[ $i ];
			$filter = '';
			if ( function_exists( 'gzcompress' ) ) {
				$stream = gzcompress( $stream );
				$filter = ' /Filter /FlateDecode';
			}

			$page                 = 6 + 2 * $i;
			$kids[]               = $page . ' 0 R';
			$objects[ $page ]     = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 ' . self::num( self::WIDTH ) . ' ' . self::num( self::HEIGHT ) . '] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents ' . ( $page + 1 ) . ' 0 R >>';
			$objects[ $page + 1 ] = '<< /Length ' . strlen( $stream ) . $filter . " >>\nstream\n" . $stream . "\nendstream";
		}

		$this->pages = $pages;
		$objects[2]  = '<< /Type /Pages /Kids [' . implode( ' ', $kids ) . '] /Count ' . $count . ' >>';
		ksort( $objects );

		$pdf  = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
		$xref = "0000000000 65535 f \n";

		foreach ( $objects as $id => $body ) {
			$xref .= sprintf( "%010d 00000 n \n", strlen( $pdf ) );
			$pdf  .= $id . " 0 obj\n" . $body . "\nendobj\n";
		}

		return $pdf . "xref\n0 " . ( count( $objects ) + 1 ) . "\n" . $xref . 'trailer << /Size ' . ( count( $objects ) + 1 ) . " /Root 1 0 R /Info 5 0 R >>\nstartxref\n" . strlen( $pdf ) . "\n%%EOF\n";
	}
}
