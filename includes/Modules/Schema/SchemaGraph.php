<?php
/**
 * Connected Schema.org @graph builder supporting 20+ free schema types and custom JSON-LD.
 *
 * @package VSA\SmartSeoSuite\Modules\Schema
 */

namespace VSA\SmartSeoSuite\Modules\Schema;

use VSA\SmartSeoSuite\Core\Settings;
use VSA\SmartSeoSuite\Core\Variables;
use VSA\SmartSeoSuite\Modules\Breadcrumbs\BreadcrumbsModule;
use VSA\SmartSeoSuite\Modules\SeoAnalyzer\PostMeta;

defined( 'ABSPATH' ) || exit;

/**
 * Class SchemaGraph
 */
final class SchemaGraph {

	/**
	 * Builds the full Schema.org @graph payload for the current request.
	 *
	 * @return array<string, mixed>
	 */
	public static function build() {
		$general     = Settings::get_general();
		$home_url    = trailingslashit( home_url( '/' ) );
		$identity_id = $home_url . '#identity';
		$website_id  = $home_url . '#website';
		$current_url = self::get_current_url();
		$graph       = array();

		// 1. Organization or Person node.
		$graph[] = self::build_identity_node( $general, $home_url, $identity_id );

		// 2. WebSite node with SearchAction.
		$graph[] = array(
			'@type'           => 'WebSite',
			'@id'             => $website_id,
			'url'             => $home_url,
			'name'            => get_bloginfo( 'name' ),
			'description'     => get_bloginfo( 'description' ),
			'publisher'       => array( '@id' => $identity_id ),
			'potentialAction' => array(
				'@type'       => 'SearchAction',
				'target'      => array(
					'@type'       => 'EntryPoint',
					'urlTemplate' => $home_url . '?s={search_term_string}',
				),
				'query-input' => 'required name=search_term_string',
			),
		);

		// 3. BreadcrumbList node (when trail has items and not front page).
		if ( ! is_front_page() ) {
			$trail = BreadcrumbsModule::get_trail();
			if ( count( $trail ) > 1 ) {
				$bc_items = array();
				foreach ( $trail as $idx => $crumb ) {
					$item = array(
						'@type'    => 'ListItem',
						'position' => $idx + 1,
						'name'     => $crumb['label'],
					);
					if ( '' !== $crumb['url'] ) {
						$item['item'] = $crumb['url'];
					}
					$bc_items[] = $item;
				}
				$graph[] = array(
					'@type'           => 'BreadcrumbList',
					'@id'             => $current_url . '#breadcrumb',
					'itemListElement' => $bc_items,
				);
			}
		}

		// 4. WebPage node.
		$webpage = array(
			'@type'      => is_search() ? 'SearchResultsPage' : 'WebPage',
			'@id'        => $current_url . '#webpage',
			'url'        => $current_url,
			'name'       => wp_get_document_title(),
			'isPartOf'   => array( '@id' => $website_id ),
			'about'      => array( '@id' => $identity_id ),
			'inLanguage' => get_bloginfo( 'language' ),
		);

		if ( ! is_front_page() ) {
			$webpage['breadcrumb'] = array( '@id' => $current_url . '#breadcrumb' );
		}

		if ( is_singular() ) {
			$post = get_queried_object();
			if ( $post instanceof \WP_Post ) {
				$webpage['datePublished'] = get_the_date( DATE_W3C, $post );
				$webpage['dateModified']  = get_the_modified_date( DATE_W3C, $post );

				$thumb = get_the_post_thumbnail_url( $post, 'full' );
				if ( $thumb ) {
					$webpage['primaryImageOfPage'] = array(
						'@type' => 'ImageObject',
						'url'   => $thumb,
					);
				}

				$graph[] = $webpage;

				// 5. Singular multi-schema nodes (zero limits, 100% free).
				$schemas = PostMeta::decode_input( get_post_meta( $post->ID, PostMeta::KEY_SCHEMA, true ) );
				if ( empty( $schemas ) || ! is_array( $schemas ) ) {
					$schemas = self::get_default_schemas_for_post( $post );
				}

				foreach ( $schemas as $index => $entry ) {
					if ( ! is_array( $entry ) || empty( $entry['type'] ) ) {
						continue;
					}
					$node = self::build_entry_node( $entry, $post, $current_url, $identity_id, $index );
					if ( ! empty( $node ) ) {
						$graph[] = $node;
					}
				}
			} else {
				$graph[] = $webpage;
			}
		} else {
			$graph[] = $webpage;
		}

		return array(
			'@context' => 'https://schema.org',
			'@graph'   => $graph,
		);
	}

	/**
	 * Builds Organization or Person root identity node.
	 *
	 * @param array<string, mixed> $general     General plugin settings.
	 * @param string               $home_url    Site home URL.
	 * @param string               $identity_id Identity @id URI.
	 * @return array<string, mixed>
	 */
	private static function build_identity_node( array $general, $home_url, $identity_id ) {
		$is_person = 'person' === $general['site_type'];
		$name      = $is_person
			? ( '' !== trim( (string) $general['person_name'] ) ? $general['person_name'] : get_bloginfo( 'name' ) )
			: ( '' !== trim( (string) $general['organization_name'] ) ? $general['organization_name'] : get_bloginfo( 'name' ) );

		$same_as = array();
		foreach ( array( 'social_facebook', 'social_twitter', 'social_youtube', 'social_linkedin' ) as $social_key ) {
			if ( ! empty( $general[ $social_key ] ) ) {
				$same_as[] = $general[ $social_key ];
			}
		}

		$node = array(
			'@type' => $is_person ? 'Person' : 'Organization',
			'@id'   => $identity_id,
			'name'  => $name,
			'url'   => $home_url,
		);

		if ( ! empty( $general['organization_logo'] ) ) {
			$logo_key          = $is_person ? 'image' : 'logo';
			$node[ $logo_key ] = array(
				'@type' => 'ImageObject',
				'url'   => $general['organization_logo'],
			);
		}

		if ( ! empty( $same_as ) ) {
			$node['sameAs'] = $same_as;
		}

		return $node;
	}

	/**
	 * Infers sensible default schema(s) when none are manually configured on a post.
	 *
	 * @param \WP_Post $post Post object.
	 * @return array<int, array<string, mixed>>
	 */
	private static function get_default_schemas_for_post( \WP_Post $post ) {
		if ( 'product' === $post->post_type && function_exists( 'wc_get_product' ) ) {
			return array(
				array(
					'type'   => 'Product',
					'fields' => array(),
				),
			);
		}

		if ( 'post' === $post->post_type ) {
			return array(
				array(
					'type'   => 'Article',
					'fields' => array(
						'subtype' => 'BlogPosting',
					),
				),
			);
		}

		return array();
	}

	/**
	 * Builds a Schema.org JSON-LD node for a configured schema entry.
	 *
	 * @param array<string, mixed> $entry       Schema entry { type, fields, customJson }.
	 * @param \WP_Post             $post        Post object.
	 * @param string               $current_url Canonical/current URL.
	 * @param string               $identity_id Publisher @id URI.
	 * @param int                  $index       Entry index for unique @id.
	 * @return array<string, mixed>
	 */
	private static function build_entry_node( array $entry, \WP_Post $post, $current_url, $identity_id, $index ) {
		$type   = (string) $entry['type'];
		$fields = isset( $entry['fields'] ) && is_array( $entry['fields'] ) ? $entry['fields'] : array();
		$ctx    = array( 'post' => $post );

		$title = ! empty( $fields['name'] ) ? Variables::replace( (string) $fields['name'], $ctx ) : get_the_title( $post );
		$desc  = ! empty( $fields['description'] ) ? Variables::replace( (string) $fields['description'], $ctx ) : Variables::replace( '%excerpt%', $ctx );
		$image = ! empty( $fields['image'] ) ? (string) $fields['image'] : (string) get_the_post_thumbnail_url( $post, 'full' );

		$author_user = get_userdata( (int) $post->post_author );
		$author_name = $author_user instanceof \WP_User ? $author_user->display_name : get_bloginfo( 'name' );

		$node_id = $current_url . '#schema-' . sanitize_key( $type ) . '-' . ( $index + 1 );

		switch ( $type ) {
			case 'Article':
				$subtype = ! empty( $fields['subtype'] ) && in_array( $fields['subtype'], array( 'Article', 'BlogPosting', 'NewsArticle' ), true )
					? $fields['subtype']
					: 'Article';
				$node    = array(
					'@type'            => $subtype,
					'@id'              => $node_id,
					'headline'         => ! empty( $fields['headline'] ) ? Variables::replace( (string) $fields['headline'], $ctx ) : $title,
					'description'      => $desc,
					'datePublished'    => get_the_date( DATE_W3C, $post ),
					'dateModified'     => get_the_modified_date( DATE_W3C, $post ),
					'author'           => array(
						'@type' => 'Person',
						'name'  => $author_name,
						'url'   => $author_user instanceof \WP_User ? get_author_posts_url( $author_user->ID ) : home_url( '/' ),
					),
					'publisher'        => array( '@id' => $identity_id ),
					'mainEntityOfPage' => array( '@id' => $current_url . '#webpage' ),
				);
				if ( '' !== $image ) {
					$node['image'] = $image;
				}
				return $node;

			case 'Book':
				return array_filter(
					array(
						'@type'       => 'Book',
						'@id'         => $node_id,
						'name'        => $title,
						'description' => $desc,
						'author'      => array(
							'@type' => 'Person',
							'name'  => ! empty( $fields['author'] ) ? (string) $fields['author'] : $author_name,
						),
						'isbn'        => ! empty( $fields['isbn'] ) ? (string) $fields['isbn'] : null,
						'bookEdition' => ! empty( $fields['edition'] ) ? (string) $fields['edition'] : null,
						'url'         => $current_url,
					)
				);

			case 'Course':
				return array_filter(
					array(
						'@type'       => 'Course',
						'@id'         => $node_id,
						'name'        => $title,
						'description' => $desc,
						'provider'    => array(
							'@type' => 'Organization',
							'name'  => ! empty( $fields['provider'] ) ? (string) $fields['provider'] : get_bloginfo( 'name' ),
							'url'   => home_url( '/' ),
						),
						'courseMode'  => ! empty( $fields['courseMode'] ) ? (string) $fields['courseMode'] : 'online',
					)
				);

			case 'Dataset':
				return array_filter(
					array(
						'@type'       => 'Dataset',
						'@id'         => $node_id,
						'name'        => $title,
						'description' => $desc,
						'license'     => ! empty( $fields['license'] ) ? (string) $fields['license'] : null,
						'creator'     => array( '@id' => $identity_id ),
						'url'         => $current_url,
					)
				);

			case 'Event':
				$event = array(
					'@type'               => 'Event',
					'@id'                 => $node_id,
					'name'                => $title,
					'description'         => $desc,
					'startDate'           => ! empty( $fields['startDate'] ) ? (string) $fields['startDate'] : get_the_date( DATE_W3C, $post ),
					'eventAttendanceMode' => ! empty( $fields['attendanceMode'] ) ? (string) $fields['attendanceMode'] : 'https://schema.org/OnlineEventAttendanceMode',
					'organizer'           => array( '@id' => $identity_id ),
				);
				if ( ! empty( $fields['endDate'] ) ) {
					$event['endDate'] = (string) $fields['endDate'];
				}
				if ( ! empty( $fields['location'] ) ) {
					$event['location'] = array(
						'@type' => 'Place',
						'name'  => (string) $fields['location'],
					);
				}
				if ( isset( $fields['price'] ) && '' !== (string) $fields['price'] ) {
					$event['offers'] = array(
						'@type'         => 'Offer',
						'price'         => (string) $fields['price'],
						'priceCurrency' => ! empty( $fields['currency'] ) ? (string) $fields['currency'] : 'USD',
						'url'           => $current_url,
					);
				}
				return $event;

			case 'FAQPage':
				$items = isset( $fields['items'] ) && is_array( $fields['items'] ) ? $fields['items'] : array();
				$main  = array();
				foreach ( $items as $qa ) {
					if ( empty( $qa['question'] ) || empty( $qa['answer'] ) ) {
						continue;
					}
					$main[] = array(
						'@type'          => 'Question',
						'name'           => (string) $qa['question'],
						'acceptedAnswer' => array(
							'@type' => 'Answer',
							'text'  => (string) $qa['answer'],
						),
					);
				}
				if ( empty( $main ) ) {
					return array();
				}
				return array(
					'@type'      => 'FAQPage',
					'@id'        => $node_id,
					'mainEntity' => $main,
				);

			case 'FactCheck':
				return array(
					'@type'         => 'ClaimReview',
					'@id'           => $node_id,
					'url'           => $current_url,
					'claimReviewed' => ! empty( $fields['claimReviewed'] ) ? (string) $fields['claimReviewed'] : $title,
					'author'        => array( '@id' => $identity_id ),
					'reviewRating'  => array(
						'@type'         => 'Rating',
						'ratingValue'   => ! empty( $fields['ratingValue'] ) ? (string) $fields['ratingValue'] : '5',
						'bestRating'    => '5',
						'worstRating'   => '1',
						'alternateName' => ! empty( $fields['alternateName'] ) ? (string) $fields['alternateName'] : 'True',
					),
				);

			case 'HowTo':
				$steps_raw = isset( $fields['steps'] ) && is_array( $fields['steps'] ) ? $fields['steps'] : array();
				$steps     = array();
				foreach ( $steps_raw as $step ) {
					if ( empty( $step['name'] ) && empty( $step['text'] ) ) {
						continue;
					}
					$steps[] = array_filter(
						array(
							'@type' => 'HowToStep',
							'name'  => ! empty( $step['name'] ) ? (string) $step['name'] : null,
							'text'  => ! empty( $step['text'] ) ? (string) $step['text'] : '',
						)
					);
				}
				return array_filter(
					array(
						'@type'       => 'HowTo',
						'@id'         => $node_id,
						'name'        => $title,
						'description' => $desc,
						'totalTime'   => ! empty( $fields['totalTime'] ) ? (string) $fields['totalTime'] : null,
						'step'        => $steps,
					)
				);

			case 'JobPosting':
				return array_filter(
					array(
						'@type'              => 'JobPosting',
						'@id'                => $node_id,
						'title'              => $title,
						'description'        => $desc,
						'datePosted'         => get_the_date( 'Y-m-d', $post ),
						'validThrough'       => ! empty( $fields['validThrough'] ) ? (string) $fields['validThrough'] : null,
						'employmentType'     => ! empty( $fields['employmentType'] ) ? (string) $fields['employmentType'] : 'FULL_TIME',
						'hiringOrganization' => array(
							'@type' => 'Organization',
							'name'  => ! empty( $fields['organization'] ) ? (string) $fields['organization'] : get_bloginfo( 'name' ),
						),
						'jobLocation'        => ! empty( $fields['location'] ) ? array(
							'@type'   => 'Place',
							'address' => (string) $fields['location'],
						) : null,
					)
				);

			case 'LocalBusiness':
				return array_filter(
					array(
						'@type'        => 'LocalBusiness',
						'@id'          => $node_id,
						'name'         => $title,
						'url'          => $current_url,
						'telephone'    => ! empty( $fields['telephone'] ) ? (string) $fields['telephone'] : null,
						'priceRange'   => ! empty( $fields['priceRange'] ) ? (string) $fields['priceRange'] : null,
						'openingHours' => ! empty( $fields['openingHours'] ) ? (string) $fields['openingHours'] : null,
						'address'      => ! empty( $fields['address'] ) ? array(
							'@type'         => 'PostalAddress',
							'streetAddress' => (string) $fields['address'],
						) : null,
						'image'        => '' !== $image ? $image : null,
					)
				);

			case 'Movie':
				return array_filter(
					array(
						'@type'       => 'Movie',
						'@id'         => $node_id,
						'name'        => $title,
						'description' => $desc,
						'director'    => ! empty( $fields['director'] ) ? array(
							'@type' => 'Person',
							'name'  => (string) $fields['director'],
						) : null,
						'dateCreated' => ! empty( $fields['dateCreated'] ) ? (string) $fields['dateCreated'] : null,
						'image'       => '' !== $image ? $image : null,
					)
				);

			case 'Music':
				return array_filter(
					array(
						'@type'       => ! empty( $fields['subtype'] ) && 'MusicGroup' === $fields['subtype'] ? 'MusicGroup' : 'MusicRecording',
						'@id'         => $node_id,
						'name'        => $title,
						'description' => $desc,
						'byArtist'    => ! empty( $fields['artist'] ) ? array(
							'@type' => 'MusicGroup',
							'name'  => (string) $fields['artist'],
						) : null,
					)
				);

			case 'Person':
				return array_filter(
					array(
						'@type'       => 'Person',
						'@id'         => $node_id,
						'name'        => $title,
						'description' => $desc,
						'jobTitle'    => ! empty( $fields['jobTitle'] ) ? (string) $fields['jobTitle'] : null,
						'url'         => ! empty( $fields['url'] ) ? (string) $fields['url'] : $current_url,
						'image'       => '' !== $image ? $image : null,
					)
				);

			case 'PodcastEpisode':
				return array_filter(
					array(
						'@type'           => 'PodcastEpisode',
						'@id'             => $node_id,
						'name'            => $title,
						'description'     => $desc,
						'episodeNumber'   => ! empty( $fields['episodeNumber'] ) ? (string) $fields['episodeNumber'] : null,
						'associatedMedia' => ! empty( $fields['audioUrl'] ) ? array(
							'@type'      => 'MediaObject',
							'contentUrl' => (string) $fields['audioUrl'],
						) : null,
						'partOfSeries'    => ! empty( $fields['seriesName'] ) ? array(
							'@type' => 'PodcastSeries',
							'name'  => (string) $fields['seriesName'],
						) : null,
					)
				);

			case 'Product':
				return self::build_product_node( $fields, $post, $current_url, $node_id, $title, $desc, $image );

			case 'Recipe':
				return array_filter(
					array(
						'@type'              => 'Recipe',
						'@id'                => $node_id,
						'name'               => $title,
						'description'        => $desc,
						'prepTime'           => ! empty( $fields['prepTime'] ) ? (string) $fields['prepTime'] : null,
						'cookTime'           => ! empty( $fields['cookTime'] ) ? (string) $fields['cookTime'] : null,
						'recipeYield'        => ! empty( $fields['yield'] ) ? (string) $fields['yield'] : null,
						'recipeIngredient'   => ! empty( $fields['ingredients'] ) ? array_filter( array_map( 'trim', explode( "\n", (string) $fields['ingredients'] ) ) ) : null,
						'recipeInstructions' => ! empty( $fields['instructions'] ) ? (string) $fields['instructions'] : null,
						'image'              => '' !== $image ? $image : null,
					)
				);

			case 'Restaurant':
				return array_filter(
					array(
						'@type'         => 'Restaurant',
						'@id'           => $node_id,
						'name'          => $title,
						'servesCuisine' => ! empty( $fields['cuisine'] ) ? (string) $fields['cuisine'] : null,
						'telephone'     => ! empty( $fields['telephone'] ) ? (string) $fields['telephone'] : null,
						'priceRange'    => ! empty( $fields['priceRange'] ) ? (string) $fields['priceRange'] : null,
						'address'       => ! empty( $fields['address'] ) ? (string) $fields['address'] : null,
						'image'         => '' !== $image ? $image : null,
					)
				);

			case 'Service':
				return array_filter(
					array(
						'@type'       => 'Service',
						'@id'         => $node_id,
						'name'        => $title,
						'description' => $desc,
						'serviceType' => ! empty( $fields['serviceType'] ) ? (string) $fields['serviceType'] : $title,
						'provider'    => array( '@id' => $identity_id ),
						'areaServed'  => ! empty( $fields['areaServed'] ) ? (string) $fields['areaServed'] : null,
					)
				);

			case 'SoftwareApplication':
				$soft = array(
					'@type'               => 'SoftwareApplication',
					'@id'                 => $node_id,
					'name'                => $title,
					'description'         => $desc,
					'operatingSystem'     => ! empty( $fields['os'] ) ? (string) $fields['os'] : 'Windows, macOS, Linux, Web',
					'applicationCategory' => ! empty( $fields['category'] ) ? (string) $fields['category'] : 'EducationalApplication',
				);
				if ( isset( $fields['price'] ) && '' !== (string) $fields['price'] ) {
					$soft['offers'] = array(
						'@type'         => 'Offer',
						'price'         => (string) $fields['price'],
						'priceCurrency' => ! empty( $fields['currency'] ) ? (string) $fields['currency'] : 'USD',
					);
				}
				return $soft;

			case 'VideoObject':
				return array_filter(
					array(
						'@type'        => 'VideoObject',
						'@id'          => $node_id,
						'name'         => $title,
						'description'  => $desc,
						'thumbnailUrl' => ! empty( $fields['thumbnailUrl'] ) ? (string) $fields['thumbnailUrl'] : ( '' !== $image ? $image : null ),
						'uploadDate'   => ! empty( $fields['uploadDate'] ) ? (string) $fields['uploadDate'] : get_the_date( DATE_W3C, $post ),
						'duration'     => ! empty( $fields['duration'] ) ? (string) $fields['duration'] : null,
						'contentUrl'   => ! empty( $fields['contentUrl'] ) ? (string) $fields['contentUrl'] : null,
						'embedUrl'     => ! empty( $fields['embedUrl'] ) ? (string) $fields['embedUrl'] : null,
					)
				);

			case 'Custom':
				$custom = isset( $entry['customJson'] ) ? $entry['customJson'] : null;
				if ( is_string( $custom ) ) {
					$custom = json_decode( $custom, true );
				}
				if ( is_array( $custom ) && ! empty( $custom['@type'] ) ) {
					unset( $custom['@context'] );
					if ( empty( $custom['@id'] ) ) {
						$custom['@id'] = $node_id;
					}
					return $custom;
				}
				return array();
		}

		return array();
	}

	/**
	 * Builds Product schema with automatic WooCommerce data sync when present.
	 *
	 * @param array<string, mixed> $fields      Manual overrides.
	 * @param \WP_Post             $post        Post object.
	 * @param string               $current_url URL.
	 * @param string               $node_id     @id.
	 * @param string               $title       Resolved title.
	 * @param string               $desc        Resolved description.
	 * @param string               $image       Image URL.
	 * @return array<string, mixed>
	 */
	private static function build_product_node( array $fields, \WP_Post $post, $current_url, $node_id, $title, $desc, $image ) {
		$sku          = ! empty( $fields['sku'] ) ? (string) $fields['sku'] : '';
		$price        = isset( $fields['price'] ) ? (string) $fields['price'] : '';
		$currency     = ! empty( $fields['currency'] ) ? (string) $fields['currency'] : '';
		$availability = ! empty( $fields['availability'] ) ? (string) $fields['availability'] : 'https://schema.org/InStock';
		$brand        = ! empty( $fields['brand'] ) ? (string) $fields['brand'] : get_bloginfo( 'name' );
		$rating_val   = ! empty( $fields['ratingValue'] ) ? (string) $fields['ratingValue'] : '';
		$review_count = ! empty( $fields['reviewCount'] ) ? (int) $fields['reviewCount'] : 0;

		if ( 'product' === $post->post_type && function_exists( 'wc_get_product' ) ) {
			$product = wc_get_product( $post->ID );
			if ( $product ) {
				if ( '' === $sku ) {
					$sku = (string) $product->get_sku();
				}
				if ( '' === $price ) {
					$price = (string) $product->get_price();
				}
				if ( '' === $currency && function_exists( 'get_woocommerce_currency' ) ) {
					$currency = (string) get_woocommerce_currency();
				}
				$availability = $product->is_in_stock() ? 'https://schema.org/InStock' : 'https://schema.org/OutOfStock';
				if ( '' === $rating_val && $product->get_review_count() > 0 ) {
					$rating_val   = (string) $product->get_average_rating();
					$review_count = (int) $product->get_review_count();
				}
			}
		}

		if ( '' === $currency ) {
			$currency = 'USD';
		}

		$node = array(
			'@type'       => 'Product',
			'@id'         => $node_id,
			'name'        => $title,
			'description' => $desc,
			'brand'       => array(
				'@type' => 'Brand',
				'name'  => $brand,
			),
		);

		if ( '' !== $sku ) {
			$node['sku'] = $sku;
		}
		if ( '' !== $image ) {
			$node['image'] = $image;
		}
		if ( '' !== $price ) {
			$node['offers'] = array(
				'@type'         => 'Offer',
				'price'         => $price,
				'priceCurrency' => $currency,
				'availability'  => $availability,
				'url'           => $current_url,
			);
		}
		if ( '' !== $rating_val && $review_count > 0 ) {
			$node['aggregateRating'] = array(
				'@type'       => 'AggregateRating',
				'ratingValue' => $rating_val,
				'reviewCount' => $review_count,
			);
		}

		return $node;
	}

	/**
	 * Resolves canonical or current request URL for @id anchoring.
	 *
	 * @return string
	 */
	private static function get_current_url() {
		if ( is_singular() ) {
			$post = get_queried_object();
			if ( $post instanceof \WP_Post ) {
				$custom = (string) get_post_meta( $post->ID, PostMeta::KEY_CANONICAL, true );
				return '' !== $custom ? $custom : (string) get_permalink( $post );
			}
		}
		if ( is_front_page() ) {
			return trailingslashit( home_url( '/' ) );
		}
		if ( is_search() ) {
			return get_search_link();
		}
		$is_paged = absint( get_query_var( 'paged' ) ) > 1;
		if ( ! $is_paged && ( is_category() || is_tag() || is_tax() ) ) {
			$link = get_term_link( get_queried_object() );
			if ( ! is_wp_error( $link ) ) {
				return $link;
			}
		}
		if ( ! $is_paged && is_home() ) {
			$blog_page_id = (int) get_option( 'page_for_posts' );
			if ( $blog_page_id ) {
				return (string) get_permalink( $blog_page_id );
			}
		}
		// Same trailing slash rule as the canonical URL, so both name one address.
		global $wp;
		return home_url( user_trailingslashit( '/' . ( isset( $wp->request ) ? $wp->request : '' ) ) );
	}
}
