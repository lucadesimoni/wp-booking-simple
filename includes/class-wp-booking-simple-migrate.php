<?php
/**
 * Migration from Elementor to the block editor (Gutenberg, Spectra, Astra).
 *
 * Converts the Elementor element tree of a page into core block markup. The
 * result uses core blocks only (group, columns, heading, buttons, image ...)
 * plus this plugin's own blocks, so it works in plain Gutenberg, inside Spectra
 * containers and with any theme - headings and buttons pick up Astra's palette
 * and typography on their own.
 *
 * The original page is never touched: the converted content is saved as a new
 * draft next to it, to be reviewed and published by hand. Elements that have
 * no block equivalent are listed and skipped, never silently dropped.
 *
 * Reachable from WP Booking Simple > Migrate to blocks, and from WP-CLI:
 * `wp booking-simple migrate-elementor`.
 *
 * @package WP_Booking_Simple
 * @since 1.26.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * WP_Booking_Simple_Migrate Class
 */
class WP_Booking_Simple_Migrate {

	/**
	 * Elements without a block equivalent, collected during a conversion.
	 *
	 * @var array
	 */
	private $unsupported = array();

	/**
	 * Things converted with a loss (e.g. decorative icons), type => count.
	 *
	 * @var array
	 */
	private $notes = array();

	/**
	 * Whether to build layout with Spectra Blocks (container, buttons, separator).
	 *
	 * @var bool
	 */
	private $spectra = false;

	/**
	 * Nesting depth while converting (1 = a top-level element).
	 *
	 * @var int
	 */
	private $level = 0;

	/**
	 * Hook the admin page, its action and the WP-CLI command.
	 *
	 * @param bool $hooks False for a bare converter (no hooks).
	 */
	public function __construct( $hooks = true ) {
		if ( ! $hooks ) {
			return;
		}
		add_action( 'admin_menu', array( $this, 'add_menu' ), 20 );
		add_action( 'admin_post_wpbsl_migrate_page', array( $this, 'handle_migrate' ) );

		if ( defined( 'WP_CLI' ) && WP_CLI && class_exists( 'WP_CLI' ) ) {
			\WP_CLI::add_command( 'booking-simple migrate-elementor', array( $this, 'cli' ) );
		}
	}

	/* ----------------------------------------------------------------------
	 * Conversion (pure: no WordPress state, so it is unit-testable).
	 * -------------------------------------------------------------------- */

	/**
	 * Convert an Elementor element tree to block markup.
	 *
	 * @param array     $elements Decoded `_elementor_data`.
	 * @param bool|null $spectra  Use Spectra Blocks for sections, hero banners, buttons and
	 *                            separators. Null: when Spectra Blocks is active.
	 * @return array {
	 *     @type string $content     Block markup.
	 *     @type array  $unsupported Widget types that were skipped (type => count).
	 *     @type array  $notes       Conversions that lost something, e.g. icons (type => count).
	 * }
	 */
	public static function convert( $elements, $spectra = null ) {
		$converter = new self( false );
		$converter->spectra = null === $spectra ? self::spectra_available() : (bool) $spectra;
		$converter->unsupported = array();
		$converter->notes       = array();
		$content   = $converter->blocks( (array) $elements );

		return array(
			'content'     => $content,
			'unsupported' => $converter->unsupported,
			'notes'       => $converter->notes,
		);
	}

	/**
	 * Convert a list of sibling elements.
	 *
	 * @param array $elements Elements.
	 * @return string
	 */
	private function blocks( $elements ) {
		$out = array();
		foreach ( $elements as $element ) {
			if ( is_array( $element ) ) {
				$block = $this->element( $element );
				if ( '' !== $block ) {
					$out[] = $block;
				}
			}
		}
		return implode( "\n\n", $out );
	}

	/**
	 * Convert one element.
	 *
	 * @param array $el Element.
	 * @return string
	 */
	private function element( $el ) {
		++$this->level;
		$out = $this->element_inner( $el );
		--$this->level;
		return $out;
	}

	/**
	 * Convert one element (see element()).
	 *
	 * @param array $el Element.
	 * @return string
	 */
	private function element_inner( $el ) {
		$type     = isset( $el['elType'] ) ? $el['elType'] : '';
		$children = isset( $el['elements'] ) && is_array( $el['elements'] ) ? $el['elements'] : array();
		$settings = isset( $el['settings'] ) && is_array( $el['settings'] ) ? $el['settings'] : array();

		switch ( $type ) {
			case 'widget':
				return $this->widget( isset( $el['widgetType'] ) ? (string) $el['widgetType'] : '', $settings );

			case 'section':
				return $this->cover( $settings, $this->columns( $children, 'column' ) );

			case 'column':
				return $this->blocks( $children );

			case 'container':
				$row = isset( $settings['flex_direction'] ) && in_array( $settings['flex_direction'], array( 'row', 'row-reverse' ), true );
				if ( $row && count( $children ) > 1 ) {
					return $this->cover( $settings, $this->columns( $children, 'container' ) );
				}
				return $this->cover( $settings, $this->group( $this->blocks( $children ) ) );
		}

		return '';
	}

	/**
	 * The path part of a URL.
	 *
	 * @param string $url URL.
	 * @return string
	 */
	private static function url_path( $url ) {
		$path = function_exists( 'wp_parse_url' ) ? wp_parse_url( $url, PHP_URL_PATH ) : parse_url( $url, PHP_URL_PATH ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url
		return is_string( $path ) ? $path : '';
	}

	/**
	 * A core image block, optionally linked.
	 *
	 * @param string $url  Image URL.
	 * @param int    $id   Attachment ID (0 when unknown).
	 * @param string $link Link target ('' for none).
	 * @return string
	 */
	private function image_block( $url, $id, $link = '' ) {
		$attrs = array();
		if ( $id ) {
			$attrs['id'] = $id;
		}
		$attrs['sizeSlug']        = 'large';
		$attrs['linkDestination'] = '' !== $link ? 'custom' : 'none';
		$img                      = '<img src="' . $url . '" alt=""' . ( $id ? ' class="wp-image-' . $id . '"' : '' ) . '/>';
		if ( '' !== $link ) {
			$img = '<a href="' . $link . '">' . $img . '</a>';
		}
		return '<!-- wp:image ' . self::attrs( $attrs ) . " -->\n<figure class=\"wp-block-image size-large\">" . $img . "</figure>\n<!-- /wp:image -->";
	}

	/**
	 * Wrap a section in a core Cover block when it has a background image.
	 *
	 * @param array  $settings Section settings.
	 * @param string $inner    Inner block markup.
	 * @return string
	 */
	private function cover( $settings, $inner ) {
		$url = isset( $settings['background_image']['url'] ) ? self::url( (string) $settings['background_image']['url'] ) : '';
		if ( '' === $url || '' === trim( $inner ) ) {
			return $inner;
		}
		$id      = isset( $settings['background_image']['id'] ) && (int) $settings['background_image']['id'] > 0 ? (int) $settings['background_image']['id'] : 0;
		$opacity = isset( $settings['background_overlay_opacity']['size'] ) && is_numeric( $settings['background_overlay_opacity']['size'] ) ? (float) $settings['background_overlay_opacity']['size'] : 0.3;
		$dim     = (int) max( 0, min( 100, round( $opacity * 10 ) * 10 ) );
		$attrs   = array( 'url' => $url );
		if ( $id ) {
			$attrs['id'] = $id;
		}
		$attrs += array(
			'dimRatio'  => $dim,
			'textColor' => 'white',
			'layout'    => array( 'type' => 'constrained' ),
		);
		// The Cover is the wrapper: drop the container group() put around its content.
		$open  = '<!-- wp:spectra/container' . $this->root_attrs() . " -->\n";
		$close = "\n<!-- /wp:spectra/container -->";
		if ( $this->spectra && 0 === strpos( $inner, $open ) && substr( $inner, -strlen( $close ) ) === $close ) {
			$inner = substr( $inner, strlen( $open ), -strlen( $close ) );
		}
		$class     = $id ? ' wp-image-' . $id : '';
		// Core numbers the dim class only for multiples of ten other than 0 and 50.
		$dim_class = ( 0 === $dim || 50 === $dim ) ? 'has-background-dim' : "has-background-dim-{$dim} has-background-dim";
		return '<!-- wp:cover ' . self::attrs( $attrs ) . " -->\n<div class=\"wp-block-cover has-white-color has-text-color\"><img class=\"wp-block-cover__image-background{$class}\" alt=\"\" src=\"{$url}\" data-object-fit=\"cover\"/><span aria-hidden=\"true\" class=\"wp-block-cover__background {$dim_class}\"></span><div class=\"wp-block-cover__inner-container\">\n{$inner}\n</div></div>\n<!-- /wp:cover -->";
	}

	/**
	 * A row of sibling elements as core columns.
	 *
	 * @param array  $children Child elements.
	 * @param string $kind     'column' (classic section) or 'container'.
	 * @return string
	 */
	private function columns( $children, $kind ) {
		$cols   = array();
		$inners = array();
		foreach ( $children as $child ) {
			if ( ! is_array( $child ) ) {
				continue;
			}
			$inner = $this->element( $child );
			if ( '' === $inner && empty( $child['elements'] ) ) {
				continue;
			}
			$width = null;
			if ( 'column' === $kind && isset( $child['settings']['_column_size'] ) && is_numeric( $child['settings']['_column_size'] ) ) {
				$width = round( (float) $child['settings']['_column_size'], 2 );
			}
			$cols[]   = $this->column( $inner, $width );
			$inners[] = $inner;
		}

		if ( ! $cols ) {
			return '';
		}
		if ( 1 === count( $cols ) ) {
			// A single column is just a stack of blocks.
			return $this->group( $inners[0] );
		}

		return "<!-- wp:columns -->\n<div class=\"wp-block-columns\">" . implode( '', $cols ) . "</div>\n<!-- /wp:columns -->";
	}

	/**
	 * One core column.
	 *
	 * @param string     $inner Inner block markup.
	 * @param float|null $width Width in percent, or null for equal widths.
	 * @return string
	 */
	private function column( $inner, $width ) {
		$attrs = '';
		$style = '';
		if ( null !== $width && $width > 0 && $width < 100 ) {
			$attrs = ' ' . self::attrs( array( 'width' => $width . '%' ) );
			$style = ' style="flex-basis:' . $width . '%"';
		}
		return "\n<!-- wp:column{$attrs} -->\n<div class=\"wp-block-column\"{$style}>" . ( '' !== $inner ? "\n" . $inner . "\n" : '' ) . "</div>\n<!-- /wp:column -->\n";
	}

	/**
	 * Attribute part of a Spectra container comment: only a top-level container
	 * is marked as the root of its block tree.
	 *
	 * @return string
	 */
	private function root_attrs() {
		return $this->level <= 1 ? ' ' . self::attrs( array( 'isBlockRootParent' => true ) ) : '';
	}

	/**
	 * A core group (stack) around inner blocks.
	 *
	 * @param string $inner Inner block markup.
	 * @return string
	 */
	private function group( $inner ) {
		if ( '' === $inner ) {
			return '';
		}
		if ( $this->spectra ) {
			return '<!-- wp:spectra/container' . $this->root_attrs() . " -->\n" . $inner . "\n<!-- /wp:spectra/container -->";
		}
		return "<!-- wp:group {\"layout\":{\"type\":\"constrained\"}} -->\n<div class=\"wp-block-group\">\n" . $inner . "\n</div>\n<!-- /wp:group -->";
	}

	/**
	 * Convert one widget.
	 *
	 * @param string $type     Widget type.
	 * @param array  $settings Widget settings.
	 * @return string
	 */
	private function widget( $type, $settings ) {
		switch ( $type ) {
			case 'wpbs-booking-form':
			case 'wpbs-booking-calendar':
				$name  = 'wpbs-booking-form' === $type ? 'wp-booking-simple/form' : 'wp-booking-simple/calendar';
				$attrs = array();
				if ( isset( $settings['wpbsl_title'] ) && '' !== trim( (string) $settings['wpbsl_title'] ) ) {
					$attrs['title'] = (string) $settings['wpbsl_title'];
				}
				return '<!-- wp:' . $name . ( $attrs ? ' ' . self::attrs( $attrs ) : '' ) . ' /-->';

			case 'heading':
				$level = isset( $settings['header_size'] ) && preg_match( '/^h([1-6])$/', (string) $settings['header_size'], $m ) ? (int) $m[1] : 2;
				$text  = isset( $settings['title'] ) ? self::kses( (string) $settings['title'] ) : '';
				$attrs = 2 === $level ? '' : ' ' . self::attrs( array( 'level' => $level ) );
				return "<!-- wp:heading{$attrs} -->\n<h{$level} class=\"wp-block-heading\">{$text}</h{$level}>\n<!-- /wp:heading -->";

			case 'text-editor':
				$html = isset( $settings['editor'] ) ? self::kses( (string) $settings['editor'] ) : '';
				return '' === trim( $html ) ? '' : "<!-- wp:freeform -->\n{$html}\n<!-- /wp:freeform -->";

			case 'button':
				$text = isset( $settings['text'] ) ? self::kses( (string) $settings['text'] ) : '';
				$url  = isset( $settings['link']['url'] ) ? self::url( (string) $settings['link']['url'] ) : '';
				if ( $this->spectra ) {
					$attrs = array( 'text' => trim( strip_tags( $text ) ) );
					if ( '' !== $url ) {
						$attrs['linkURL'] = $url;
					}
					return "<!-- wp:spectra/buttons -->\n<!-- wp:spectra/button " . self::attrs( $attrs ) . " /-->\n<!-- /wp:spectra/buttons -->";
				}
				return "<!-- wp:buttons -->\n<div class=\"wp-block-buttons\"><!-- wp:button -->\n<div class=\"wp-block-button\"><a class=\"wp-block-button__link wp-element-button\" href=\"{$url}\">{$text}</a></div>\n<!-- /wp:button --></div>\n<!-- /wp:buttons -->";

			case 'image':
				$url = isset( $settings['image']['url'] ) ? self::url( (string) $settings['image']['url'] ) : '';
				if ( '' === $url ) {
					return '';
				}
				$id   = isset( $settings['image']['id'] ) && is_numeric( $settings['image']['id'] ) && (int) $settings['image']['id'] > 0 ? (int) $settings['image']['id'] : 0;
				$link = isset( $settings['link']['url'] ) && 'custom' === ( isset( $settings['link_to'] ) ? $settings['link_to'] : '' ) ? self::url( (string) $settings['link']['url'] ) : '';
				return $this->image_block( $url, $id, $link );

			case 'spacer':
				$size = isset( $settings['space']['size'] ) && is_numeric( $settings['space']['size'] ) ? max( 0, (int) $settings['space']['size'] ) : 50;
				return "<!-- wp:spacer {\"height\":\"{$size}px\"} -->\n<div style=\"height:{$size}px\" aria-hidden=\"true\" class=\"wp-block-spacer\"></div>\n<!-- /wp:spacer -->";

			case 'image-box':
			case 'icon-box':
				$parts = '';
				$link  = isset( $settings['link']['url'] ) ? self::url( (string) $settings['link']['url'] ) : '';
				$url   = 'image-box' === $type && isset( $settings['image']['url'] ) ? self::url( (string) $settings['image']['url'] ) : '';
				if ( '' !== $url ) {
					$id     = isset( $settings['image']['id'] ) && (int) $settings['image']['id'] > 0 ? (int) $settings['image']['id'] : 0;
					$parts .= $this->image_block( $url, $id, $link ) . "\n\n";
				} elseif ( 'icon-box' === $type ) {
					$this->notes['icon'] = isset( $this->notes['icon'] ) ? $this->notes['icon'] + 1 : 1;
				}
				$title = isset( $settings['title_text'] ) ? self::kses( (string) $settings['title_text'] ) : '';
				$desc  = isset( $settings['description_text'] ) ? self::kses( (string) $settings['description_text'] ) : '';
				if ( '' !== trim( $title ) ) {
					if ( '' !== $link && false === strpos( $title, '<a ' ) ) {
						$title = '<a href="' . $link . '">' . $title . '</a>';
					}
					$parts .= "<!-- wp:heading {\"level\":3} -->\n<h3 class=\"wp-block-heading\">{$title}</h3>\n<!-- /wp:heading -->\n\n";
				}
				if ( '' !== trim( $desc ) ) {
					$parts .= "<!-- wp:paragraph -->\n<p>{$desc}</p>\n<!-- /wp:paragraph -->\n\n";
				}
				return $this->group( trim( $parts ) );

			case 'icon-list':
				$items = '';
				$list  = isset( $settings['icon_list'] ) && is_array( $settings['icon_list'] ) ? $settings['icon_list'] : array();
				foreach ( $list as $item ) {
					$text = isset( $item['text'] ) ? self::kses( (string) $item['text'] ) : '';
					if ( '' === trim( $text ) ) {
						continue;
					}
					$link = isset( $item['link']['url'] ) ? self::url( (string) $item['link']['url'] ) : '';
					if ( '' !== $link ) {
						$text = '<a href="' . $link . '">' . $text . '</a>';
					}
					$items .= "<!-- wp:list-item -->\n<li>{$text}</li>\n<!-- /wp:list-item -->\n";
				}
				return '' === $items ? '' : "<!-- wp:list -->\n<ul class=\"wp-block-list\">{$items}</ul>\n<!-- /wp:list -->";

			case 'image-carousel':
				$figs = '';
				$ids  = array();
				$list = isset( $settings['carousel'] ) && is_array( $settings['carousel'] ) ? $settings['carousel'] : array();
				foreach ( $list as $img ) {
					$url = isset( $img['url'] ) ? self::url( (string) $img['url'] ) : '';
					if ( '' === $url ) {
						continue;
					}
					$id    = isset( $img['id'] ) && (int) $img['id'] > 0 ? (int) $img['id'] : 0;
					$attrs = $id ? ' ' . self::attrs( array( 'id' => $id, 'sizeSlug' => 'large', 'linkDestination' => 'none' ) ) : '';
					$class = $id ? ' class="wp-image-' . $id . '"' : '';
					$figs .= "<!-- wp:image{$attrs} -->\n<figure class=\"wp-block-image size-large\"><img src=\"{$url}\" alt=\"\"{$class}/></figure>\n<!-- /wp:image -->\n";
				}
				return '' === $figs ? '' : "<!-- wp:gallery {\"linkTo\":\"none\"} -->\n<figure class=\"wp-block-gallery has-nested-images columns-default is-cropped\">\n{$figs}</figure>\n<!-- /wp:gallery -->";

			case 'icon':
				$link = isset( $settings['link']['url'] ) ? self::url( (string) $settings['link']['url'] ) : '';
				if ( '' === $link ) {
					$this->notes['icon'] = isset( $this->notes['icon'] ) ? $this->notes['icon'] + 1 : 1;
					return '';
				}
				// An icon that links somewhere is a button in disguise: keep the
				// link, labelled after the file or page it points to.
				$path  = (string) self::url_path( $link );
				$label = trim( preg_replace( '/[-_]+/', ' ', rawurldecode( pathinfo( $path, PATHINFO_FILENAME ) ) ) );
				$label = '' === $label ? $link : $label;
				$label = htmlspecialchars( $label, ENT_QUOTES, 'UTF-8' );
				$this->notes['icon'] = isset( $this->notes['icon'] ) ? $this->notes['icon'] + 1 : 1;
				return "<!-- wp:paragraph -->\n<p><a href=\"{$link}\">{$label}</a></p>\n<!-- /wp:paragraph -->";

			case 'divider':
				if ( $this->spectra ) {
					return '<!-- wp:spectra/separator /-->';
				}
				return "<!-- wp:separator -->\n<hr class=\"wp-block-separator has-alpha-channel-opacity\"/>\n<!-- /wp:separator -->";

			case 'shortcode':
				$code = isset( $settings['shortcode'] ) ? trim( (string) $settings['shortcode'] ) : '';
				return '' === $code ? '' : "<!-- wp:shortcode -->\n{$code}\n<!-- /wp:shortcode -->";

			case 'html':
				$code = isset( $settings['html'] ) ? trim( (string) $settings['html'] ) : '';
				return '' === $code ? '' : "<!-- wp:html -->\n{$code}\n<!-- /wp:html -->";
		}

		$key                       = '' === $type ? 'unknown' : $type;
		$this->unsupported[ $key ] = isset( $this->unsupported[ $key ] ) ? $this->unsupported[ $key ] + 1 : 1;

		// Leave a marker where the element was: invisible on the page, but an
		// HTML block in the editor, so nobody has to remember what was there.
		return "<!-- wp:html -->\n<!-- Elementor widget \"" . str_replace( '-', '_', $key ) . "\" was not converted -->\n<!-- /wp:html -->";
	}

	/**
	 * Whether Spectra Blocks (3.x) is registered with its container block.
	 *
	 * @return bool
	 */
	public static function spectra_available() {
		return class_exists( 'WP_Block_Type_Registry' ) && WP_Block_Type_Registry::get_instance()->is_registered( 'spectra/container' );
	}

	/**
	 * Sanitize HTML (a pass-through where WordPress is not loaded, as in the
	 * standalone tests).
	 *
	 * @param string $html HTML.
	 * @return string
	 */
	private static function kses( $html ) {
		return function_exists( 'wp_kses_post' ) ? wp_kses_post( $html ) : $html;
	}

	/**
	 * Escape a URL (a pass-through where WordPress is not loaded).
	 *
	 * @param string $url URL.
	 * @return string
	 */
	private static function url( $url ) {
		return function_exists( 'esc_url' ) ? esc_url( $url ) : $url;
	}

	/**
	 * Serialize block attributes the way core does (safe inside an HTML comment).
	 *
	 * @param array $attrs Attributes.
	 * @return string
	 */
	public static function attrs( $attrs ) {
		$json = json_encode( $attrs, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		$bs = chr( 92 ); // A backslash, so the escapes below cannot be mangled by tooling.
		return str_replace( array( '--', '<', '>', '&' ), array( $bs . 'u002d' . $bs . 'u002d', $bs . 'u003c', $bs . 'u003e', $bs . 'u0026' ), (string) $json );
	}

	/* ----------------------------------------------------------------------
	 * WordPress side.
	 * -------------------------------------------------------------------- */

	/**
	 * Posts built with Elementor.
	 *
	 * @return array WP_Post objects.
	 */
	public static function elementor_posts() {
		return get_posts(
			array(
				'post_type'      => array( 'page', 'post' ),
				'post_status'    => array( 'publish', 'draft', 'private', 'pending' ),
				'posts_per_page' => 200,
				'meta_key'       => '_elementor_data', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'orderby'        => 'title',
				'order'          => 'ASC',
			)
		);
	}

	/**
	 * The Elementor tree of a post.
	 *
	 * @param int $post_id Post ID.
	 * @return array
	 */
	public static function post_elements( $post_id ) {
		$data = get_post_meta( $post_id, '_elementor_data', true );
		if ( is_string( $data ) ) {
			$data = json_decode( $data, true );
		}
		return is_array( $data ) ? $data : array();
	}

	/**
	 * Save the converted page as a new draft. The original is left alone.
	 *
	 * @param int  $post_id Source post ID.
	 * @param bool $force   Create the draft even when elements were skipped.
	 * @return int|WP_Error New post ID.
	 */
	public static function create_draft( $post_id, $force = false ) {
		$post = get_post( $post_id );
		if ( ! $post ) {
			return new WP_Error( 'wpbsl_missing', __( 'Page not found.', 'wp-booking-simple' ) );
		}

		$result = self::convert( self::post_elements( $post_id ) );
		if ( $result['unsupported'] && ! $force ) {
			return new WP_Error( 'wpbsl_unsupported', __( 'This page uses elements that have no block equivalent.', 'wp-booking-simple' ) );
		}

		$new_id = wp_insert_post(
			array(
				'post_type'    => $post->post_type,
				'post_status'  => 'draft',
				/* translators: %s: page title. */
				'post_title'   => sprintf( __( '%s (blocks)', 'wp-booking-simple' ), $post->post_title ),
				'post_content' => wp_slash( $result['content'] ),
				'post_parent'  => $post->post_parent,
			),
			true
		);
		if ( is_wp_error( $new_id ) ) {
			return $new_id;
		}

		$template = get_post_meta( $post_id, '_wp_page_template', true );
		if ( is_string( $template ) && '' !== $template && 0 !== strpos( $template, 'elementor_' ) ) {
			update_post_meta( $new_id, '_wp_page_template', $template );
		}
		return (int) $new_id;
	}

	/**
	 * Add the submenu page (only worth showing on sites that used Elementor).
	 *
	 * @return void
	 */
	public function add_menu() {
		add_submenu_page(
			'wp-booking-simple',
			__( 'Migrate to blocks', 'wp-booking-simple' ),
			__( 'Migrate to blocks', 'wp-booking-simple' ),
			'edit_pages',
			'wp-booking-simple-migrate',
			array( $this, 'render_page' )
		);
	}

	/**
	 * Render the migration page.
	 *
	 * @return void
	 */
	public function render_page() {
		if ( ! current_user_can( 'edit_pages' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'wp-booking-simple' ) );
		}

		$created = isset( $_GET['wpbsl_created'] ) ? absint( $_GET['wpbsl_created'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$failed  = isset( $_GET['wpbsl_error'] ) ? sanitize_text_field( wp_unslash( $_GET['wpbsl_error'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		echo '<div class="wrap"><h1>' . esc_html__( 'Migrate to blocks', 'wp-booking-simple' ) . '</h1>';
		echo '<p>' . esc_html__( 'Converts pages built with Elementor into block editor pages (Gutenberg, Spectra, Astra). The original page is never changed: the converted page is saved as a new draft that you review and publish yourself. Elements without a block equivalent are listed and left out.', 'wp-booking-simple' ) . '</p>';

		if ( $created ) {
			echo '<div class="notice notice-success"><p>' . esc_html__( 'Draft created.', 'wp-booking-simple' ) . ' <a href="' . esc_url( get_edit_post_link( $created ) ) . '">' . esc_html__( 'Edit the draft', 'wp-booking-simple' ) . '</a></p></div>';
		}
		if ( '' !== $failed ) {
			echo '<div class="notice notice-error"><p>' . esc_html( $failed ) . '</p></div>';
		}

		$posts = self::elementor_posts();
		if ( ! $posts ) {
			echo '<p>' . esc_html__( 'No pages built with Elementor were found.', 'wp-booking-simple' ) . '</p></div>';
			return;
		}

		echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Page', 'wp-booking-simple' ) . '</th><th>' . esc_html__( 'Status', 'wp-booking-simple' ) . '</th><th>' . esc_html__( 'Left out', 'wp-booking-simple' ) . '</th><th></th></tr></thead><tbody>';
		foreach ( $posts as $post ) {
			$result = self::convert( self::post_elements( $post->ID ) );
			$left   = array();
			foreach ( $result['unsupported'] as $widget => $count ) {
				$left[] = $widget . ' × ' . $count;
			}
			echo '<tr><td><a href="' . esc_url( (string) get_edit_post_link( $post->ID ) ) . '">' . esc_html( get_the_title( $post ) ) . '</a></td>';
			echo '<td>' . esc_html( $post->post_status ) . '</td>';
			$lost = isset( $result['notes']['icon'] ) ? ' ' . sprintf(
				/* translators: %d: number of icons. */
				_n( '(%d icon not carried over)', '(%d icons not carried over)', (int) $result['notes']['icon'], 'wp-booking-simple' ),
				(int) $result['notes']['icon']
			) : '';
			echo '<td>' . ( $left ? esc_html( implode( ', ', $left ) ) : '&mdash;' ) . esc_html( $lost ) . '</td><td>';
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
			wp_nonce_field( 'wpbsl_migrate_' . $post->ID );
			echo '<input type="hidden" name="action" value="wpbsl_migrate_page"><input type="hidden" name="post_id" value="' . esc_attr( (string) $post->ID ) . '">';
			if ( $left ) {
				echo '<label><input type="checkbox" name="force" value="1"> ' . esc_html__( 'Convert anyway', 'wp-booking-simple' ) . '</label> ';
			}
			echo '<button class="button button-primary">' . esc_html__( 'Create block draft', 'wp-booking-simple' ) . '</button></form></td></tr>';
		}
		echo '</tbody></table></div>';
	}

	/**
	 * Handle the "Create block draft" button.
	 *
	 * @return void
	 */
	public function handle_migrate() {
		$post_id = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
		check_admin_referer( 'wpbsl_migrate_' . $post_id );
		if ( ! current_user_can( 'edit_pages' ) || ! current_user_can( 'edit_post', $post_id ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'wp-booking-simple' ) );
		}

		$args = array( 'page' => 'wp-booking-simple-migrate' );
		try {
			$new = self::create_draft( $post_id, ! empty( $_POST['force'] ) );
			if ( is_wp_error( $new ) ) {
				$args['wpbsl_error'] = $new->get_error_message();
			} else {
				$args['wpbsl_created'] = $new;
			}
		} catch ( \Throwable $e ) {
			WP_Booking_Simple_Helpers::report_error( 'migrate page', $e );
			$args['wpbsl_error'] = __( 'The page could not be converted.', 'wp-booking-simple' );
		}
		wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * Convert Elementor pages to block drafts.
	 *
	 * ## OPTIONS
	 *
	 * [--post=<id>]
	 * : Only this post. Default: every Elementor page.
	 *
	 * [--apply]
	 * : Create the drafts. Without it the command only reports (dry run).
	 *
	 * [--force]
	 * : Create a draft even when elements had no block equivalent.
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Flags.
	 * @return void
	 */
	public function cli( $args, $assoc_args ) {
		$posts = ! empty( $assoc_args['post'] ) ? array_filter( array( get_post( (int) $assoc_args['post'] ) ) ) : self::elementor_posts();
		foreach ( $posts as $post ) {
			$result = self::convert( self::post_elements( $post->ID ) );
			$left   = $result['unsupported'] ? ' (left out: ' . implode( ', ', array_keys( $result['unsupported'] ) ) . ')' : '';
			if ( empty( $assoc_args['apply'] ) ) {
				\WP_CLI::log( sprintf( '#%d %s%s', $post->ID, $post->post_title, $left ) );
				continue;
			}
			$new = self::create_draft( $post->ID, ! empty( $assoc_args['force'] ) );
			if ( is_wp_error( $new ) ) {
				\WP_CLI::warning( sprintf( '#%d %s: %s%s', $post->ID, $post->post_title, $new->get_error_message(), $left ) );
			} else {
				\WP_CLI::success( sprintf( '#%d -> draft #%d', $post->ID, $new ) );
			}
		}
	}
}
