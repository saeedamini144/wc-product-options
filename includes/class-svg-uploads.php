<?php
namespace WCPO;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Rebuild uploaded SVGs from a small, static graphics allowlist. */
class SVG_Uploads {
	public static function init() {
		add_filter( 'wp_handle_upload_prefilter', array( __CLASS__, 'sanitize_upload' ) );
		add_filter( 'wp_handle_sideload_prefilter', array( __CLASS__, 'sanitize_upload' ) );
	}

	public static function sanitize_upload( $file ) {
		if ( ! preg_match( '/\.svg$/i', $file['name'] ) && 'image/svg+xml' !== ( $file['type'] ?? '' ) ) {
			return $file;
		}
		if ( ! empty( $file['error'] ) ) {
			return $file;
		}
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
			$file['error'] = __( 'You are not allowed to upload SVG files.', 'wcpo' );
			return $file;
		}
		$clean = self::read_clean( $file['tmp_name'] );
		if ( is_wp_error( $clean ) ) {
			$file['error'] = $clean->get_error_message();
		} elseif ( strlen( $clean ) !== file_put_contents( $file['tmp_name'], $clean ) ) {
			$file['error'] = __( 'The SVG file could not be sanitized.', 'wcpo' );
		} else {
			$file['size'] = strlen( $clean );
			$file['type'] = 'image/svg+xml';
		}
		return $file;
	}

	private static function read_clean( $file ) {
		if ( ! is_readable( $file ) || filesize( $file ) > 1048576 ) {
			return new \WP_Error( 'wcpo_svg', __( 'The SVG file must be readable and no larger than 1 MB.', 'wcpo' ) );
		}
		return self::sanitize( (string) file_get_contents( $file ) );
	}

	public static function is_safe_file( $file ) {
		$clean = self::read_clean( $file );
		// Only sanitized files may bypass WordPress's SVG MIME detection.
		return ! is_wp_error( $clean ) && hash_equals( $clean, (string) file_get_contents( $file ) );
	}

	public static function sanitize( $xml ) {
		$error = new \WP_Error( 'wcpo_svg', __( 'The SVG file is invalid or contains unsupported content.', 'wcpo' ) );
		if ( ! class_exists( '\DOMDocument' ) || '' === trim( $xml ) || strlen( $xml ) > 1048576 || preg_match( '/<!\s*(DOCTYPE|ENTITY)/i', $xml ) ) {
			return $error;
		}
		$previous = libxml_use_internal_errors( true );
		$source = new \DOMDocument();
		$loaded = $source->loadXML( $xml, LIBXML_NONET );
		libxml_clear_errors();
		libxml_use_internal_errors( $previous );
		if ( ! $loaded || $source->doctype || ! $source->documentElement || 'svg' !== $source->documentElement->localName || ! in_array( $source->documentElement->namespaceURI, array( null, '', 'http://www.w3.org/2000/svg' ), true ) ) {
			return $error;
		}
		$target = new \DOMDocument( '1.0', 'UTF-8' );
		$count = 0;
		try {
			$root = self::copy_element( $source->documentElement, $target, $count, 0 );
		} catch ( \RuntimeException $exception ) {
			return $error;
		}
		$target->appendChild( $root );
		return $target->saveXML();
	}

	private static function copy_element( $node, $target, &$count, $depth ) {
		if ( ++$count > 10000 || $depth > 64 ) {
			throw new \RuntimeException( 'SVG too complex' );
		}
		$tags = array( 'svg', 'g', 'path', 'rect', 'circle', 'ellipse', 'line', 'polyline', 'polygon', 'defs', 'linearGradient', 'radialGradient', 'stop', 'clipPath', 'mask', 'pattern', 'title', 'desc', 'text', 'tspan', 'symbol', 'use' );
		if ( ! in_array( $node->localName, $tags, true ) || ! in_array( $node->namespaceURI, array( null, '', 'http://www.w3.org/2000/svg' ), true ) ) {
			return null;
		}
		$copy = $target->createElementNS( 'http://www.w3.org/2000/svg', $node->localName );
		$attributes = array( 'id', 'viewBox', 'width', 'height', 'x', 'y', 'x1', 'x2', 'y1', 'y2', 'cx', 'cy', 'r', 'rx', 'ry', 'd', 'points', 'fill', 'fill-opacity', 'fill-rule', 'stroke', 'stroke-width', 'stroke-linecap', 'stroke-linejoin', 'stroke-miterlimit', 'stroke-dasharray', 'stroke-dashoffset', 'stroke-opacity', 'opacity', 'transform', 'preserveAspectRatio', 'offset', 'stop-color', 'stop-opacity', 'gradientUnits', 'gradientTransform', 'spreadMethod', 'fx', 'fy', 'fr', 'clip-path', 'clip-rule', 'clipPathUnits', 'mask', 'maskUnits', 'maskContentUnits', 'patternUnits', 'patternContentUnits', 'patternTransform', 'font-size', 'font-family', 'font-weight', 'text-anchor', 'dominant-baseline', 'dx', 'dy', 'rotate', 'lengthAdjust', 'textLength' );
		foreach ( $node->attributes as $attribute ) {
			$value = trim( $attribute->value );
			if ( 'style' === $attribute->name && ! $attribute->namespaceURI ) {
				$styles = array();
				foreach ( explode( ';', $value ) as $declaration ) {
					$pair = explode( ':', $declaration, 2 );
					if ( 2 !== count( $pair ) ) { continue; }
					$property = strtolower( trim( $pair[0] ) );
					$css_value = trim( $pair[1] );
					if ( in_array( $property, array( 'fill', 'fill-opacity', 'fill-rule', 'stroke', 'stroke-width', 'stroke-linecap', 'stroke-linejoin', 'stroke-miterlimit', 'stroke-dasharray', 'stroke-dashoffset', 'stroke-opacity', 'opacity', 'stop-color', 'stop-opacity', 'font-size', 'font-family', 'font-weight', 'text-anchor' ), true ) && self::safe_value( $css_value ) ) {
						$styles[] = $property . ':' . $css_value;
					}
				}
				if ( $styles ) { $copy->setAttribute( 'style', implode( ';', $styles ) ); }
				continue;
			}
			if ( 'href' === $attribute->localName && in_array( $attribute->namespaceURI, array( null, '', 'http://www.w3.org/1999/xlink' ), true ) && preg_match( '/^#[a-zA-Z_][\w.:-]*$/D', $value ) ) {
				$copy->setAttribute( 'href', $value );
				continue;
			}
			if ( $attribute->namespaceURI || ! in_array( $attribute->name, $attributes, true ) || ! self::safe_value( $value ) ) {
				continue;
			}
			$copy->setAttribute( $attribute->name, $value );
		}
		foreach ( $node->childNodes as $child ) {
			if ( $child instanceof \DOMElement ) {
				$element = self::copy_element( $child, $target, $count, $depth + 1 );
				if ( $element ) {
					$copy->appendChild( $element );
				}
			} elseif ( ( $child instanceof \DOMText || $child instanceof \DOMCdataSection ) && in_array( $node->localName, array( 'title', 'desc', 'text', 'tspan' ), true ) ) {
				$copy->appendChild( $target->createTextNode( $child->textContent ) );
			}
		}
		return $copy;
	}

	private static function safe_value( $value ) {
		if ( preg_match( '/[\\\\<>\x00-\x1f]|javascript\s*:|data\s*:|expression\s*\(|@/i', $value ) ) {
			return false;
		}
		return ! preg_match( '/url\s*\(/i', $value ) || preg_match( '/^url\(\s*#[a-zA-Z_][\w.:-]*\s*\)$/D', $value );
	}
}
