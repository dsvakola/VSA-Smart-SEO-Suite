<?php
/**
 * Optional BYOK Content AI Module (Google Gemini & OpenAI).
 *
 * @package VSA\SmartSeoSuite\Modules\ContentAi
 */

namespace VSA\SmartSeoSuite\Modules\ContentAi;

use VSA\SmartSeoSuite\Core\ModuleInterface;
use VSA\SmartSeoSuite\Core\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Class ContentAiModule
 */
final class ContentAiModule implements ModuleInterface {

	/**
	 * Returns module ID.
	 *
	 * @return string
	 */
	public function get_id() {
		return 'content_ai';
	}

	/**
	 * Returns module display name.
	 *
	 * @return string
	 */
	public function get_name() {
		return __( 'Content AI (Optional BYOK)', 'vsa-smart-seo-suite' );
	}

	/**
	 * Returns module description.
	 *
	 * @return string
	 */
	public function get_description() {
		return __( 'Bring your own Google Gemini or OpenAI API key for AI SEO titles, meta descriptions, FAQs, and outlines.', 'vsa-smart-seo-suite' );
	}

	/**
	 * Returns category key.
	 *
	 * @return string
	 */
	public function get_category() {
		return 'integrations';
	}

	/**
	 * Disabled by default (opt-in BYOK).
	 *
	 * @return bool
	 */
	public function is_default_enabled() {
		return false;
	}

	/**
	 * Boots module (REST endpoint checks module status & user capabilities).
	 *
	 * @return void
	 */
	public function boot() {
		// Server-side REST proxy is registered in RestApi and gated by is_module_enabled('content_ai').
	}

	/**
	 * Generates SEO suggestions using user's configured Gemini or OpenAI key.
	 *
	 * @param string $task    'titles', 'description', 'faqs', or 'outline'.
	 * @param string $title   Post title.
	 * @param string $keyword Focus keyword.
	 * @param string $snippet Plain content excerpt (trimmed).
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function generate_suggestion( $task, $title, $keyword, $snippet ) {
		if ( ! Settings::is_module_enabled( 'content_ai' ) ) {
			return new \WP_Error(
				'vsa_seo_ai_disabled',
				__( 'Enable the Content AI (Optional BYOK) module in VSA Smart SEO Dashboard first.', 'vsa-smart-seo-suite' ),
				array( 'status' => 403 )
			);
		}

		$cfg      = Settings::get_integrations();
		$provider = 'openai' === $cfg['ai_provider'] ? 'openai' : 'gemini';
		$prompt   = self::build_prompt( $task, $title, $keyword, $snippet );

		if ( 'gemini' === $provider ) {
			$key = trim( (string) $cfg['gemini_api_key'] );
			if ( '' === $key ) {
				return new \WP_Error(
					'vsa_seo_missing_key',
					__( 'Add your Google Gemini API key under VSA Smart SEO > Content AI (BYOK).', 'vsa-smart-seo-suite' ),
					array( 'status' => 400 )
				);
			}
			$model = '' !== trim( (string) $cfg['gemini_model'] ) ? trim( (string) $cfg['gemini_model'] ) : 'gemini-3.5-flash-lite';
			if ( 'gemini-2.5-flash' === $model ) {
				$model = 'gemini-3.5-flash-lite';
			}
			$endpoint = sprintf(
				// phpcs:ignore PluginCheck.CodeAnalysis.AIProvider.DirectIntegration -- Opt-in BYOK Gemini integration supporting WP 6.2+ without external provider plugins.
				'https://generativelanguage.googleapis.com/v1beta/models/%s:generateContent',
				rawurlencode( $model )
			);
			$response = wp_remote_post(
				$endpoint,
				array(
					'timeout' => 20,
					'headers' => array(
						'Content-Type'   => 'application/json',
						'x-goog-api-key' => $key,
					),
					'body'    => wp_json_encode(
						array(
							'contents' => array(
								array(
									'parts' => array(
										array( 'text' => $prompt ),
									),
								),
							),
						)
					),
				)
			);

			if ( is_wp_error( $response ) ) {
				return $response;
			}
			$code = (int) wp_remote_retrieve_response_code( $response );
			$body = json_decode( (string) wp_remote_retrieve_body( $response ), true );
			if ( $code < 200 || $code >= 300 || empty( $body['candidates'][0]['content']['parts'][0]['text'] ) ) {
				$err_msg = ! empty( $body['error']['message'] ) ? (string) $body['error']['message'] : __( 'Gemini API returned an error.', 'vsa-smart-seo-suite' );
				return new \WP_Error( 'vsa_seo_gemini_error', $err_msg, array( 'status' => 502 ) );
			}

			return array(
				'provider' => 'gemini',
				'text'     => self::plain_text( (string) $body['candidates'][0]['content']['parts'][0]['text'] ),
			);
		}

		// OpenAI provider.
		$key = trim( (string) $cfg['openai_api_key'] );
		if ( '' === $key ) {
			return new \WP_Error(
				'vsa_seo_missing_key',
				__( 'Add your OpenAI API key under VSA Smart SEO > Content AI (BYOK).', 'vsa-smart-seo-suite' ),
				array( 'status' => 400 )
			);
		}

		$model    = '' !== trim( (string) $cfg['openai_model'] ) ? trim( (string) $cfg['openai_model'] ) : 'gpt-4o-mini';
		$response = wp_remote_post(
			// phpcs:ignore PluginCheck.CodeAnalysis.AIProvider.DirectIntegration -- Opt-in BYOK OpenAI integration supporting WP 6.2+ without external provider plugins.
			'https://api.openai.com/v1/chat/completions',
			array(
				'timeout' => 20,
				'headers' => array(
					'Content-Type'  => 'application/json',
					'Authorization' => 'Bearer ' . $key,
				),
				'body'    => wp_json_encode(
					array(
						'model'    => $model,
						'messages' => array(
							array(
								'role'    => 'system',
								'content' => 'You are an expert WordPress SEO strategist. Return concise, practical output.',
							),
							array(
								'role'    => 'user',
								'content' => $prompt,
							),
						),
					)
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		$body = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		if ( $code < 200 || $code >= 300 || empty( $body['choices'][0]['message']['content'] ) ) {
			$err_msg = ! empty( $body['error']['message'] ) ? (string) $body['error']['message'] : __( 'OpenAI API returned an error.', 'vsa-smart-seo-suite' );
			return new \WP_Error( 'vsa_seo_openai_error', $err_msg, array( 'status' => 502 ) );
		}

		return array(
			'provider' => 'openai',
			'text'     => self::plain_text( (string) $body['choices'][0]['message']['content'] ),
		);
	}

	/**
	 * Builds task-specific prompt.
	 *
	 * @param string $task    Task slug.
	 * @param string $title   Post title.
	 * @param string $keyword Focus keyword.
	 * @param string $snippet Excerpt snippet.
	 * @return string
	 */
	/**
	 * Converts Markdown-style model output into clean plain text that can be pasted straight into a post.
	 *
	 * @param string $text Raw model output.
	 * @return string
	 */
	public static function plain_text( $text ) {
		$text  = str_replace( array( "\r\n", "\r" ), "\n", (string) $text );
		$lines = explode( "\n", $text );
		$out   = array();
		foreach ( $lines as $line ) {
			$trim = trim( $line );
			if ( preg_match( '/^([-*_]\s*){3,}$/', $trim ) ) {
				continue; // Horizontal rule.
			}
			$line  = preg_replace( '/^\s{0,3}#{1,6}\s*/', '', $line );          // Heading markers.
			$line  = preg_replace( '/^(\s*)[*+]\s+/', '$1- ', (string) $line );  // Bullets.
			$line  = preg_replace( '/(\*\*|__)(.+?)\1/u', '$2', (string) $line ); // Bold.
			$line  = preg_replace( '/(?<![\w*])\*(?!\s)([^*]+?)\*(?![\w*])/u', '$1', (string) $line ); // Italic.
			$line  = preg_replace( '/`([^`]*)`/', '$1', (string) $line );          // Inline code.
			$out[] = rtrim( (string) $line );
		}
		$text = implode( "\n", $out );
		$text = preg_replace( "/\n{3,}/", "\n\n", $text );
		return trim( (string) $text );
	}

	/**
	 * Builds the prompt sent to the AI provider.
	 *
	 * @param string $task    Task key.
	 * @param string $title   Post title.
	 * @param string $keyword Focus keyword.
	 * @param string $snippet Content snippet.
	 * @return string
	 */
	private static function build_prompt( $task, $title, $keyword, $snippet ) {
		$rules = "Reply with plain text only: no Markdown, no # headings, no asterisks, no horizontal rules and no introduction or closing remarks.\n\n";
		$ctx   = "Title: {$title}\nFocus Keyword: {$keyword}\nContent Snippet: " . substr( $snippet, 0, 800 );

		switch ( $task ) {
			case 'titles':
				return $rules . "Suggest 5 engaging SEO titles (each under 60 characters) incorporating the focus keyword naturally.\n\n{$ctx}";
			case 'description':
				return $rules . "Write 3 compelling meta descriptions (each 135-155 characters) incorporating the focus keyword naturally.\n\n{$ctx}";
			case 'faqs':
				return $rules . "Generate 4 helpful FAQ Question & Answer pairs (Q: / A:) relevant to this article.\n\n{$ctx}";
			default:
				return $rules . "Create a clear H2/H3 SEO article outline for this topic.\n\n{$ctx}";
		}
	}
}
