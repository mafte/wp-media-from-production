<?php
/**
 * Plugin Name: BE Media from Production
 * Plugin URI:  http://www.github.com/billerickson/be-media-from-production
 * Description: Uses local media when it's available, and uses the production server for rest.
 * Requires at least: 6.2
 * Author:      Bill Erickson
 * Author URI:  http://www.billerickson.net
 * Version:     1.12.0
 * Text Domain: be-media-from-production
 * Domain Path: languages
 *
 * BE Media from Production is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 2 of the License, or
 * any later version.
 *
 * BE Media from Production is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with BE Media from Production. If not, see <http://www.gnu.org/licenses/>.
 *
 * @package    BE_Media_From_Production
 * @author     Bill Erickson
 * @since      1.0.0
 * @license    GPL-2.0+
 */

// Exit if accessed directly
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Main Class
 * @since 1.0.0
 * @package BE_Media_From_Production
 */
class BE_Media_From_Production {

	/**
	 * Production URL
	 *
	 * @since 1.0.0
	 * @var string
	 */
	public $production_url = '';

	/**
	 * Holds list of upload directories
	 * Can set manually here, or allow function below to automatically create it
	 *
	 * @since 1.0.0
	 * @var array
	 */
	public $directories = array();

	/**
	 * Start Month
	 *
	 * @since 1.0.0
	 * @var int
	 */
	public $start_month = false;

	/**
	 * Start Year
	 *
	 * @since 1.0.0
	 * @var int
	 */
	public $start_year = false;

	/**
	 * Primary constructor.
	 *
	 * @since 1.0.0
	 */
	function __construct() {

		// Update Image URLs
		add_filter( 'wp_get_attachment_image_src',        array( $this, 'image_src'              )        );
		add_filter( 'wp_calculate_image_srcset',          array( $this, 'image_srcset'           ), 99    );
		add_filter( 'wp_get_attachment_image_attributes', array( $this, 'image_attr'             ), 99    );
		add_filter( 'wp_prepare_attachment_for_js',       array( $this, 'image_js'               ), 10, 3 );
		add_filter( 'wp_content_img_tag',       	      array( $this, 'image_tag'              ), 10, 3 );
		add_filter( 'the_content',                        array( $this, 'image_content'          )        );
		add_filter( 'wp_get_attachment_url',              array( $this, 'update_image_url'       )        );
		add_filter( 'get_avatar',                         array( $this, 'image_content'          )        );

		// Plugin updates
		add_action( 'init', array( $this, 'updates' ) );

	}

	/**
	 * Modify Main Image URL
	 *
	 * @since 1.0.0
	 * @param array $image
	 * @return array $image
	 */
	function image_src( $image ) {

		if( isset( $image[0] ) )
			$image[0] = $this->update_image_url( $image[0] );
		return $image;

	}

	/**
	 * Modify Image Sources
	 *
	 * @since 1.10.0
	 * @param array|false $srcset
	 * @return array|false $srcset
	 */
	function image_srcset( $srcset ) {
		if( isset( $srcset ) && $srcset !== false ) {
			foreach( $srcset as $i => $src ) {
				$srcset[ $i ]['url'] = $this->update_image_url( $src['url'] );
			}
		}

		return $srcset;
	}

	/**
	 * Modify Image Attributes
	 *
	 * @since 1.0.0
	 * @param array $attr
	 * @return array $attr
	 */
	function image_attr( $attr ) {

		if ( isset( $attr['srcset'] ) && ! empty( esc_url( $this->get_production_url() ) ) ) {
			$uploads = wp_upload_dir( null, false );
			$attr['srcset'] = $this->update_srcset( $attr['srcset'], $uploads['baseurl'] );
		}
		return $attr;

	}

	/**
	 * Modify Image for Javascript
	 * Primarily used for media library
	 *
	 * @since 1.3.0
	 * @param array      $response   Array of prepared attachment data
	 * @param int|object $attachment Attachment ID or object
	 * @param array      $meta       Array of attachment metadata
	 * @return array     $response   Modified attachment data
	 */
	function image_js( $response, $attachment, $meta ) {

		if( isset( $response['url'] ) )
			$response['url'] = $this->update_image_url( $response['url'] );

		if ( isset( $response['sizes'] ) && is_array( $response['sizes'] ) ) {
			foreach( $response['sizes'] as &$size ) {
				if ( isset( $size['url'] ) ) {
					$size['url'] = $this->update_image_url( $size['url'] );
				}
			}
			unset( $size );
		}

		return $response;
	}

	/**
	 * Modify Image Tags
	 *
	 * @since 1.7.0
	 * @param string $filtered_image Full img tag with attributes that will replace the source img tag.
	 * @param string $context        Additional context, like the current filter name or the function name from where this was called.
	 * @param int    $attachment_id  The image attachment ID. May be 0 in case the image is not an attachment.
	 */
	function image_tag( $filtered_image, $context, $attachment_id ) {
		return $this->image_content( $filtered_image );
	}

	/**
	 * Modify Images in Content
	 *
	 * @since 1.2.0
	 * @param string $content
	 * @return string $content
	 */
	function image_content( $content ) {
		if ( ! is_string( $content ) || '' === $content || empty( esc_url( $this->get_production_url() ) ) ) {
			return $content;
		}

		$processor = new WP_HTML_Tag_Processor( $content );
		$uploads = wp_upload_dir( null, false );
		$attributes = array( 'src', 'srcset', 'href', 'poster', 'data-src', 'data-srcset', 'data-lazy-src', 'data-original', 'data-large_image', 'data-thumb' );

		while ( $processor->next_tag() ) {
			foreach ( $attributes as $attribute ) {
				$value = $processor->get_attribute( $attribute );

				if ( ! is_string( $value ) || '' === $value ) {
					continue;
				}

				if ( 'srcset' === $attribute || 'data-srcset' === $attribute ) {
					$updated_value = $this->update_srcset( $value, $uploads['baseurl'] );
				} else {
					$updated_value = false === $this->url_path_relative_to_base( $value, $uploads['baseurl'] )
						? $value
						: $this->update_image_url( $value );
				}

				if ( $updated_value !== $value ) {
					$processor->set_attribute( $attribute, $updated_value );
				}
			}
		}

		return $processor->get_updated_html();
	}

	/**
	 * Update source URLs in a srcset attribute without changing its descriptors.
	 *
	 * @param string $srcset
	 * @return string
	 */
	function update_srcset( $srcset, $base_url ) {
		return preg_replace_callback(
			'~https?://[^\s]+~i',
			function( $match ) use ( $base_url ) {
				$url = $match[0];
				$separator = '';

				if ( preg_match( '/,+$/', $url, $trailing_commas ) ) {
					$separator = $trailing_commas[0];
					$url = substr( $url, 0, -strlen( $separator ) );
				}

				if ( false === $this->url_path_relative_to_base( $url, $base_url ) ) {
					return $match[0];
				}

				return $this->update_image_url( $url ) . $separator;
			},
			$srcset
		);
	}

	/**
	 * Convert a URL to a local filename
	 *
	 * @since 1.4.0
	 * @param string $url
	 * @return string $local_filename
	 */
	function local_filename( $url ) {
		$upload_locations = wp_upload_dir( null, false );
		$relative_path = $this->url_path_relative_to_base( $url, $upload_locations['baseurl'] );

		if ( false === $relative_path ) {
			return '';
		}

		if ( '' === $relative_path ) {
			return '';
		}

		$relative_path = wp_normalize_path( rawurldecode( $relative_path ) );
		$path_segments = explode( '/', $relative_path );

		if ( false !== strpos( $relative_path, "\0" ) || in_array( '..', $path_segments, true ) ) {
			return '';
		}

		$base_directory = untrailingslashit( wp_normalize_path( $upload_locations['basedir'] ) );
		$filename = wp_normalize_path( $base_directory . '/' . ltrim( $relative_path, '/' ) );

		if ( 0 !== strpos( $filename, trailingslashit( $base_directory ) ) ) {
			return '';
		}

		return $filename;
	}

	/**
	 * Return a URL path relative to a base URL when both share an origin and path boundary.
	 *
	 * @param string $url
	 * @param string $base_url
	 * @return string|false
	 */
	function url_path_relative_to_base( $url, $base_url ) {
		$url_parts = wp_parse_url( $url );
		$base_parts = wp_parse_url( $base_url );

		if ( ! is_array( $url_parts ) || ! is_array( $base_parts ) || empty( $url_parts['host'] ) || empty( $base_parts['host'] ) ) {
			return false;
		}

		$url_scheme = isset( $url_parts['scheme'] ) ? strtolower( $url_parts['scheme'] ) : '';
		$base_scheme = isset( $base_parts['scheme'] ) ? strtolower( $base_parts['scheme'] ) : '';
		$url_port = isset( $url_parts['port'] ) ? $url_parts['port'] : ( 'https' === $url_scheme ? 443 : 80 );
		$base_port = isset( $base_parts['port'] ) ? $base_parts['port'] : ( 'https' === $base_scheme ? 443 : 80 );

		if ( strtolower( $url_parts['host'] ) !== strtolower( $base_parts['host'] ) || $url_port !== $base_port ) {
			return false;
		}

		if ( ! in_array( $url_scheme, array( 'http', 'https' ), true ) || ! in_array( $base_scheme, array( 'http', 'https' ), true ) ) {
			return false;
		}

		$url_path = isset( $url_parts['path'] ) ? $url_parts['path'] : '/';
		$base_path = untrailingslashit( isset( $base_parts['path'] ) ? $base_parts['path'] : '' );

		if ( '' !== $base_path && 0 !== strpos( $url_path, $base_path ) ) {
			return false;
		}

		$relative_path = '' === $base_path ? $url_path : substr( $url_path, strlen( $base_path ) );

		if ( '' !== $relative_path && '/' !== substr( $relative_path, 0, 1 ) ) {
			return false;
		}

		return ltrim( $relative_path, '/' );
	}

	/**
	 * Determine if local image exists
	 *
	 * @since 1.4.0
	 * @param string $url
	 * @return boolean
	 */
	function local_image_exists( $url ) {
		$filename = $this->local_filename( $url );
		return '' !== $filename && file_exists( $filename );
	}

	/**
	 * Update Image URL
	 *
	 * @since 1.0.0
	 * @param string $image_url
	 * @return string $image_url
	 */
	function update_image_url( $image_url ) {

		if( ! $image_url )
			return $image_url;

		$production_url = esc_url( $this->get_production_url() );
		if( empty( $production_url ) )
			return $image_url;

		/**
		 * Filters the home/site URL of the local website.
		 *
		 * @param string $local_site_url The result of the site_url() function.
		 * @return string Updated local site URL.
		 */
		$site_url = apply_filters( 'be_media_from_production_local_site_url', site_url() );
		$relative_path = $this->url_path_relative_to_base( $image_url, $site_url );
		$uploads = wp_upload_dir( null, false );
		$upload_relative_path = $this->url_path_relative_to_base( $image_url, $uploads['baseurl'] );

		if ( false === $relative_path && false === $upload_relative_path ) {
			return $image_url;
		}

		if ( $this->local_image_exists( $image_url ) ) {
			return $image_url;
		}

		if ( false === $relative_path ) {
			return $image_url;
		}

		$image_parts = wp_parse_url( $image_url );
		$production_parts = wp_parse_url( $production_url );

		if ( ! is_array( $image_parts ) || ! is_array( $production_parts ) || empty( $production_parts['host'] ) || ! isset( $production_parts['scheme'] ) || ! in_array( strtolower( $production_parts['scheme'] ), array( 'http', 'https' ), true ) ) {
			return $image_url;
		}

		$production_base = rtrim( $production_url, '/' );
		$updated_url = $production_base . ( empty( $relative_path ) ? '' : '/' . $relative_path );

		if ( isset( $image_parts['query'] ) ) {
			$updated_url .= '?' . $image_parts['query'];
		}

		if ( isset( $image_parts['fragment'] ) ) {
			$updated_url .= '#' . $image_parts['fragment'];
		}

		return $updated_url;
	}

	/**
	 * Return the production URL
	 *
	 * First, this method checks if constant `BE_MEDIA_FROM_PRODUCTION_URL`
	 * exists and non-empty. Than applies a filter `be_media_from_production_url`.
	 *
	 * @since 1.5.0
	 * @return string
	 */
	public function get_production_url() {
		$production_url = $this->production_url;
		if ( defined( 'BE_MEDIA_FROM_PRODUCTION_URL' ) && BE_MEDIA_FROM_PRODUCTION_URL ) {
			$production_url = BE_MEDIA_FROM_PRODUCTION_URL;
		}

		return apply_filters( 'be_media_from_production_url', $production_url );
	}

	/**
	 * Plugin updates via GitHub
	 */
	public function updates() {
		require dirname( __FILE__ ) . '/updater/plugin-update-checker.php';

		$myUpdateChecker = YahnisElsts\PluginUpdateChecker\v5\PucFactory::buildUpdateChecker(
			'https://github.com/billerickson/be-media-from-production',
			__FILE__,
			'be-media-from-production',
			12,
			'',
			__FILE__
		);

		//Set the branch that contains the stable release.
		$myUpdateChecker->setBranch('master');
	}

}

new BE_Media_From_Production;
