<?php
/**
 * Builds the schema of a page as one connected Schema.org graph.
 *
 * @package VSA\SmartSeoSuite\Modules\Schema
 */

namespace VSA\SmartSeoSuite\Modules\Schema;

use VSA\SmartSeoSuite\Core\PostImages;
use VSA\SmartSeoSuite\Core\Settings;
use VSA\SmartSeoSuite\Core\Variables;
use VSA\SmartSeoSuite\Modules\Breadcrumbs\BreadcrumbsModule;
use VSA\SmartSeoSuite\Modules\SeoAnalyzer\PostMeta;
use VSA\SmartSeoSuite\Modules\TitlesMeta\TitlesMetaModule;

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
		$has_breadcrumb = false;
		if ( ! is_front_page() ) {
			$trail = BreadcrumbsModule::get_trail();
			if ( count( $trail ) > 1 ) {
				$has_breadcrumb = true;
				$bc_items       = array();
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
			'inLanguage' => get_bloginfo( 'language' ),
		);
		if ( is_front_page() ) {
			$webpage['about'] = array( '@id' => $identity_id );
		}
		if ( $has_breadcrumb ) {
			$webpage['breadcrumb'] = array( '@id' => $current_url . '#breadcrumb' );
		}

		if ( is_singular() ) {
			$post = get_queried_object();
			if ( $post instanceof \WP_Post ) {
				$webpage['datePublished'] = get_the_date( DATE_W3C, $post );
				$webpage['dateModified']  = get_the_modified_date( DATE_W3C, $post );

				$picture = PostImages::get_main( $post )['url'];
				if ( '' !== $picture ) {
					$webpage['primaryImageOfPage'] = array(
						'@type' => 'ImageObject',
						'url'   => $picture,
					);
				}

				$graph[] = $webpage;

				// 5. What the page is about.
				foreach ( self::get_schemas_for_post( $post ) as $index => $entry ) {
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

		$node = array(
			'@type' => $is_person ? 'Person' : 'Organization',
			'@id'   => $identity_id,
			'name'  => $name,
			'url'   => $home_url,
		);

		// The logo of a theme is no picture of a person.
		$logo = $is_person ? (string) $general['organization_logo'] : Settings::get_logo_url();
		if ( '' !== $logo ) {
			$node[ $is_person ? 'image' : 'logo' ] = array(
				'@type' => 'ImageObject',
				'url'   => $logo,
			);
		}

		$profiles = Settings::get_profiles();
		if ( $profiles ) {
			$node['sameAs'] = $profiles;
		}

		return $node;
	}

	/**
	 * Returns the schemas chosen for a post together with the default one. An FAQ or a video is an addition
	 * to the article or product on the page, so the default is left out only if the same kind was chosen.
	 *
	 * @param \WP_Post $post Post object.
	 * @return array<int, array<string, mixed>>
	 */
	private static function get_schemas_for_post( \WP_Post $post ) {
		$chosen = array();
		$kinds  = array();
		// The answers and texts typed for a password-protected post must stay hidden.
		if ( ! post_password_required( $post ) ) {
			foreach ( PostMeta::decode_input( get_post_meta( $post->ID, PostMeta::KEY_SCHEMA, true ) ) as $entry ) {
				if ( ! is_array( $entry ) || empty( $entry['type'] ) ) {
					continue;
				}
				$chosen[] = $entry;
				$kinds[]  = (string) $entry['type'];
				if ( 'Custom' === $entry['type'] && isset( $entry['customJson'] ) ) {
					$custom = PostMeta::decode_input( $entry['customJson'] );
					$kinds  = array_merge( $kinds, isset( $custom['@type'] ) ? array_map( 'strval', (array) $custom['@type'] ) : array() );
				}
			}
		}

		foreach ( self::get_default_schemas_for_post( $post ) as $default ) {
			$same = 'Article' === $default['type'] ? array( 'Article', 'BlogPosting', 'NewsArticle' ) : array( $default['type'], 'ProductGroup' );
			if ( ! array_intersect( $same, $kinds ) ) {
				array_unshift( $chosen, $default );
			}
		}
		return $chosen;
	}

	/**
	 * Returns the schema that suits the post type.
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

		$title = ! empty( $fields['name'] ) ? Variables::replace( (string) $fields['name'], $ctx ) : Variables::plain_title( $post );
		$desc  = ! empty( $fields['description'] ) ? Variables::replace( (string) $fields['description'], $ctx ) : Variables::replace( '%excerpt%', $ctx );
		$image = ! empty( $fields['image'] ) ? (string) $fields['image'] : PostImages::get_main( $post )['url'];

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
						'@type'             => 'Course',
						'@id'               => $node_id,
						'name'              => $title,
						'description'       => $desc,
						'provider'          => array(
							'@type' => 'Organization',
							'name'  => ! empty( $fields['provider'] ) ? (string) $fields['provider'] : get_bloginfo( 'name' ),
							'url'   => home_url( '/' ),
						),
						'hasCourseInstance' => array(
							'@type'      => 'CourseInstance',
							'courseMode' => ! empty( $fields['courseMode'] ) ? (string) $fields['courseMode'] : 'online',
						),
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
				$place = isset( $fields['location'] ) ? trim( (string) $fields['location'] ) : '';
				$link  = preg_match( '#^https?://#i', $place ) ? $place : '';
				// Without a venue, or with an address on the web, the event takes place online.
				$online = '' === $place || '' !== $link || 'online' === strtolower( $place );
				$event  = array(
					'@type'               => 'Event',
					'@id'                 => $node_id,
					'name'                => $title,
					'description'         => $desc,
					'startDate'           => ! empty( $fields['startDate'] ) ? self::iso_date( $fields['startDate'] ) : get_the_date( DATE_W3C, $post ),
					'eventAttendanceMode' => $online ? 'https://schema.org/OnlineEventAttendanceMode' : 'https://schema.org/OfflineEventAttendanceMode',
					'location'            => $online
						? array(
							'@type' => 'VirtualLocation',
							'url'   => '' !== $link ? $link : $current_url,
						)
						: array(
							'@type'   => 'Place',
							'name'    => $place,
							'address' => array(
								'@type'         => 'PostalAddress',
								'streetAddress' => $place,
							),
						),
					'organizer'           => array( '@id' => $identity_id ),
				);
				if ( ! empty( $fields['endDate'] ) ) {
					$event['endDate'] = self::iso_date( $fields['endDate'] );
				}
				if ( '' !== $image ) {
					$event['image'] = $image;
				}
				if ( isset( $fields['price'] ) && '' !== (string) $fields['price'] ) {
					$event['offers'] = self::offer_node( $fields, $current_url );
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
				$verdict = array();
				if ( ! empty( $fields['ratingValue'] ) ) {
					$verdict = array(
						'ratingValue' => (string) $fields['ratingValue'],
						'bestRating'  => '5',
						'worstRating' => '1',
					);
				}
				if ( ! empty( $fields['alternateName'] ) ) {
					$verdict['alternateName'] = (string) $fields['alternateName'];
				}
				return array_filter(
					array(
						'@type'         => 'ClaimReview',
						'@id'           => $node_id,
						'url'           => $current_url,
						'claimReviewed' => ! empty( $fields['claimReviewed'] ) ? (string) $fields['claimReviewed'] : $title,
						'author'        => array( '@id' => $identity_id ),
						'reviewRating'  => $verdict ? array( '@type' => 'Rating' ) + $verdict : null,
					)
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
				if ( empty( $steps ) ) {
					return array();
				}
				return array_filter(
					array(
						'@type'       => 'HowTo',
						'@id'         => $node_id,
						'name'        => $title,
						'description' => $desc,
						'totalTime'   => self::iso_duration( $fields['totalTime'] ?? '' ),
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
						'validThrough'       => ! empty( $fields['validThrough'] ) ? self::iso_date( $fields['validThrough'] ) : null,
						'employmentType'     => ! empty( $fields['employmentType'] ) ? (string) $fields['employmentType'] : 'FULL_TIME',
						'hiringOrganization' => array(
							'@type' => 'Organization',
							'name'  => ! empty( $fields['organization'] ) ? (string) $fields['organization'] : get_bloginfo( 'name' ),
						),
						'jobLocation'        => ! empty( $fields['location'] ) ? array(
							'@type'   => 'Place',
							'address' => array(
								'@type'           => 'PostalAddress',
								'addressLocality' => (string) $fields['location'],
							),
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
						'dateCreated' => ! empty( $fields['dateCreated'] ) ? self::iso_date( $fields['dateCreated'] ) : null,
						'image'       => '' !== $image ? $image : null,
					)
				);

			case 'Music':
				$is_group = ! empty( $fields['subtype'] ) && 'MusicGroup' === $fields['subtype'];
				return array_filter(
					array(
						'@type'       => $is_group ? 'MusicGroup' : 'MusicRecording',
						'@id'         => $node_id,
						'name'        => $title,
						'description' => $desc,
						'byArtist'    => ! $is_group && ! empty( $fields['artist'] ) ? array(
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
				$typed = self::read_product_fields( $fields, $post, $current_url );
				// Google reports a product without a price and without ratings as an error.
				if ( self::is_described_by_woocommerce( $post ) || ( ! isset( $typed['offers'] ) && ! isset( $typed['aggregateRating'] ) ) ) {
					return array();
				}
				return $typed + array_filter(
					array(
						'@type'       => 'Product',
						'@id'         => $node_id,
						'name'        => $title,
						'description' => $desc,
						'url'         => $current_url,
						'image'       => $image,
						'brand'       => self::brand_node( get_bloginfo( 'name' ) ),
					)
				);

			case 'Recipe':
				return array_filter(
					array(
						'@type'              => 'Recipe',
						'@id'                => $node_id,
						'name'               => $title,
						'description'        => $desc,
						'prepTime'           => self::iso_duration( $fields['prepTime'] ?? '' ),
						'cookTime'           => self::iso_duration( $fields['cookTime'] ?? '' ),
						'recipeYield'        => ! empty( $fields['yield'] ) ? (string) $fields['yield'] : null,
						'recipeIngredient'   => self::read_lines( $fields['ingredients'] ?? '' ),
						'recipeInstructions' => array_map(
							static function ( $line ) {
								return array(
									'@type' => 'HowToStep',
									'text'  => $line,
								);
							},
							self::read_lines( $fields['instructions'] ?? '' )
						),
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
						'address'       => ! empty( $fields['address'] ) ? array(
							'@type'         => 'PostalAddress',
							'streetAddress' => (string) $fields['address'],
						) : null,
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
				return array_filter(
					array(
						'@type'               => 'SoftwareApplication',
						'@id'                 => $node_id,
						'name'                => $title,
						'description'         => $desc,
						'operatingSystem'     => (string) ( $fields['os'] ?? '' ),
						'applicationCategory' => (string) ( $fields['category'] ?? '' ),
						'offers'              => isset( $fields['price'] ) && '' !== (string) $fields['price'] ? self::offer_node( $fields, $current_url ) : null,
						'aggregateRating'     => self::rating_node( $fields ),
						'image'               => $image,
					)
				);

			case 'VideoObject':
				return array_filter(
					array(
						'@type'        => 'VideoObject',
						'@id'          => $node_id,
						'name'         => $title,
						'description'  => $desc,
						'thumbnailUrl' => ! empty( $fields['thumbnailUrl'] ) ? (string) $fields['thumbnailUrl'] : ( '' !== $image ? $image : null ),
						'uploadDate'   => ! empty( $fields['uploadDate'] ) ? self::iso_date( $fields['uploadDate'] ) : get_the_date( DATE_W3C, $post ),
						'duration'     => self::iso_duration( $fields['duration'] ?? '', true ),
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
	 * Whether WooCommerce prints the data of a product. It leaves out a product that has neither a price nor ratings.
	 *
	 * @param \WP_Post $post Post.
	 * @return bool
	 */
	private static function is_described_by_woocommerce( \WP_Post $post ) {
		$product = 'product' === $post->post_type && function_exists( 'wc_get_product' ) ? wc_get_product( $post->ID ) : null;
		return $product && ( '' !== (string) $product->get_price() || $product->get_rating_count() > 0 );
	}

	/**
	 * Adds to the data of a WooCommerce product what WooCommerce does not know: what was typed in the SEO box, and
	 * the name of the site as the brand if the product has none.
	 *
	 * @param array<string, mixed> $markup Data that WooCommerce has put together.
	 * @param \WP_Post             $post   Product.
	 * @return array<string, mixed>
	 */
	public static function complete_product( array $markup, \WP_Post $post ) {
		$url    = self::get_current_url();
		$markup = $markup + array( 'brand' => self::brand_node( get_bloginfo( 'name' ) ) );
		foreach ( self::get_schemas_for_post( $post ) as $entry ) {
			if ( 'Product' === $entry['type'] ) {
				$typed = self::read_product_fields( (array) ( $entry['fields'] ?? array() ), $post, $url );
				if ( isset( $typed['offers'] ) && ! empty( $markup['offers'][0]['availability'] ) && empty( $entry['fields']['availability'] ) ) {
					$typed['offers']['availability'] = $markup['offers'][0]['availability'];
				}
				$markup = array_merge( $markup, $typed );
			}
		}
		$markup['mainEntityOfPage'] = array( '@id' => $url . '#webpage' );
		return $markup;
	}

	/**
	 * Returns the data of a product that was typed in the SEO box.
	 *
	 * @param array<string, mixed> $fields      Fields of the form.
	 * @param \WP_Post             $post        Post.
	 * @param string               $current_url Address of the page.
	 * @return array<string, mixed>
	 */
	private static function read_product_fields( array $fields, \WP_Post $post, $current_url ) {
		$data = array();
		foreach ( array( 'name', 'description', 'sku' ) as $key ) {
			if ( ! empty( $fields[ $key ] ) ) {
				$data[ $key ] = Variables::replace( (string) $fields[ $key ], array( 'post' => $post ) );
			}
		}
		if ( ! empty( $fields['brand'] ) ) {
			$data['brand'] = self::brand_node( (string) $fields['brand'] );
		}
		if ( isset( $fields['price'] ) && '' !== (string) $fields['price'] ) {
			$data['offers']                 = self::offer_node( $fields, $current_url );
			$data['offers']['availability'] = ! empty( $fields['availability'] ) ? (string) $fields['availability'] : 'https://schema.org/InStock';
		}
		$rating = self::rating_node( $fields );
		if ( $rating ) {
			$data['aggregateRating'] = $rating;
		}
		return $data;
	}

	/**
	 * Builds a brand.
	 *
	 * @param string $name Name.
	 * @return array<string, string>
	 */
	private static function brand_node( $name ) {
		return array(
			'@type' => 'Brand',
			'name'  => $name,
		);
	}

	/**
	 * Builds an offer from a typed price.
	 *
	 * @param array<string, mixed> $fields Fields of the form.
	 * @param string               $url    Address where the offer is found.
	 * @return array<string, string>
	 */
	private static function offer_node( array $fields, $url ) {
		return array(
			'@type'         => 'Offer',
			'price'         => (string) $fields['price'],
			'priceCurrency' => ! empty( $fields['currency'] ) ? strtoupper( (string) $fields['currency'] ) : self::default_currency(),
			'url'           => $url,
		);
	}

	/**
	 * Builds the average rating, or nothing if the rating or the number of ratings is missing.
	 *
	 * @param array<string, mixed> $fields Fields of the form.
	 * @return array<string, mixed>
	 */
	private static function rating_node( array $fields ) {
		$count = isset( $fields['reviewCount'] ) ? absint( $fields['reviewCount'] ) : 0;
		if ( empty( $fields['ratingValue'] ) || $count < 1 ) {
			return array();
		}
		return array(
			'@type'       => 'AggregateRating',
			'ratingValue' => (string) $fields['ratingValue'],
			'reviewCount' => $count,
		);
	}

	/**
	 * Returns the currency of the shop, for prices typed without a currency.
	 *
	 * @return string
	 */
	private static function default_currency() {
		return function_exists( 'get_woocommerce_currency' ) ? (string) get_woocommerce_currency() : 'USD';
	}

	/**
	 * Writes a date typed by the user in the ISO 8601 form that search engines read. A time without a time
	 * zone is a time in the time zone of the site.
	 *
	 * @param mixed $value Date typed by the user.
	 * @return string
	 */
	private static function iso_date( $value ) {
		$value = trim( (string) $value );
		$date  = '' !== $value ? date_create( $value, wp_timezone() ) : false;
		if ( ! $date ) {
			return $value;
		}
		return $date->format( preg_match( '/\d:\d\d/', $value ) ? DATE_W3C : 'Y-m-d' );
	}

	/**
	 * Writes a length of time typed by the user, such as "1 hour 30 minutes", in the ISO 8601 form that search
	 * engines read. A number alone means minutes.
	 *
	 * @param mixed $value    Text typed by the user.
	 * @param bool  $is_video Whether "5:30" means minutes and seconds instead of hours and minutes.
	 * @return string Empty if the text names no length of time.
	 */
	private static function iso_duration( $value, $is_video = false ) {
		$value = strtolower( trim( (string) $value ) );
		if ( preg_match( '/^p(?=.)(?:\d+[ymwd])*(?:t(?:\d+(?:\.\d+)?[hms])+)?$/', $value ) ) {
			return strtoupper( $value );
		}

		$seconds = 0;
		if ( is_numeric( $value ) ) {
			$seconds = 60 * (float) $value;
		} elseif ( preg_match( '/^\d+(?::\d{1,2}){1,2}$/', $value ) ) {
			$parts = array_map( 'intval', explode( ':', $value ) );
			if ( 2 === count( $parts ) ) {
				$parts = $is_video ? array( 0, $parts[0], $parts[1] ) : array( $parts[0], $parts[1], 0 );
			}
			$seconds = HOUR_IN_SECONDS * $parts[0] + MINUTE_IN_SECONDS * $parts[1] + $parts[2];
		} else {
			$units = array(
				'd' => DAY_IN_SECONDS,
				'h' => HOUR_IN_SECONDS,
				'm' => MINUTE_IN_SECONDS,
				's' => 1,
			);
			preg_match_all( '/(\d+(?:[.,]\d+)?)\s*(?:days?|d|hours?|hrs?|h|minutes?|mins?|m|seconds?|secs?|s)(?![a-z])/', $value, $found, PREG_SET_ORDER );
			foreach ( $found as $part ) {
				$unit     = substr( ltrim( $part[0], '0123456789., ' ), 0, 1 );
				$seconds += (float) str_replace( ',', '.', $part[1] ) * $units[ $unit ];
			}
		}

		$seconds = (int) round( $seconds );
		if ( $seconds < 1 ) {
			return '';
		}
		$days = intdiv( $seconds, DAY_IN_SECONDS );
		$time = '';
		foreach (
			array(
				'H' => intdiv( $seconds % DAY_IN_SECONDS, HOUR_IN_SECONDS ),
				'M' => intdiv( $seconds % HOUR_IN_SECONDS, MINUTE_IN_SECONDS ),
				'S' => $seconds % MINUTE_IN_SECONDS,
			) as $unit => $count
		) {
			$time .= $count > 0 ? $count . $unit : '';
		}
		return 'P' . ( $days > 0 ? $days . 'D' : '' ) . ( '' !== $time ? 'T' . $time : '' );
	}

	/**
	 * Splits a text into its lines, without empty lines, bullets and numbers of steps.
	 *
	 * @param mixed $text Text typed by the user.
	 * @return array<int, string>
	 */
	private static function read_lines( $text ) {
		$lines = array_map(
			static function ( $line ) {
				return trim( (string) preg_replace( '/^\s*(?:\d{1,2}[.)]\s+|[-*\x{2022}]\s+)/u', '', $line ) );
			},
			explode( "\n", (string) $text )
		);
		return array_values( array_diff( $lines, array( '' ) ) );
	}

	/**
	 * Returns the address that anchors the nodes: the canonical URL, or else the requested address.
	 *
	 * @return string
	 */
	private static function get_current_url() {
		$canonical = TitlesMetaModule::get_canonical_url();
		if ( '' !== $canonical ) {
			return $canonical;
		}
		if ( is_search() ) {
			return get_search_link();
		}
		global $wp;
		return home_url( user_trailingslashit( '/' . ( isset( $wp->request ) ? $wp->request : '' ) ) );
	}
}
