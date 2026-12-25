<?php
/**
 * Content AI: suggestions from Google Gemini or OpenAI, with the key of the site owner.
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
	 * Boots module (REST endpoint checks module status & user capabilities).
	 *
	 * @return void
	 */
	public function boot() {
		// Server-side REST proxy is registered in RestApi and gated by is_module_enabled('content_ai').
	}

	/**
	 * Asks the provider chosen by the site owner for suggestions, with the owner's own key.
	 *
	 * @param string $task    'titles', 'description', 'faqs', or 'outline'.
	 * @param string $title   Post title.
	 * @param string $keyword Focus keyword.
	 * @param string $snippet First part of the post as plain text.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function generate_suggestion( $task, $title, $keyword, $snippet ) {
		if ( ! Settings::is_module_enabled( 'content_ai' ) ) {
			return new \WP_Error(
				'vsa_seo_ai_disabled',
				__( 'The Content AI module is off. You can switch it on under VSA Smart SEO > Dashboard.', 'vsa-smart-seo-suite' ),
				array( 'status' => 403 )
			);
		}

		$settings = Settings::get_integrations();
		$provider = 'openai' === $settings['ai_provider'] ? 'openai' : 'gemini';
		$key      = trim( (string) $settings[ $provider . '_api_key' ] );
		if ( '' === $key ) {
			return new \WP_Error(
				'vsa_seo_missing_key',
				'openai' === $provider
					? __( 'No OpenAI key is saved yet. Add yours under VSA Smart SEO > Content AI.', 'vsa-smart-seo-suite' )
					: __( 'No Google Gemini key is saved yet. Add yours under VSA Smart SEO > Content AI.', 'vsa-smart-seo-suite' ),
				array( 'status' => 400 )
			);
		}

		$prompt = self::build_prompt( $task, $title, $keyword, $snippet );
		$text   = 'openai' === $provider
			? self::ask_openai( $key, (string) $settings['openai_model'], $prompt )
			: self::ask_gemini( $key, (string) $settings['gemini_model'], $prompt );
		if ( is_wp_error( $text ) ) {
			return $text;
		}

		return array(
			'provider' => $provider,
			'text'     => self::plain_text( $text ),
		);
	}

	/**
	 * Sends a prompt to Google Gemini.
	 *
	 * @param string $key    API key.
	 * @param string $model  Model name.
	 * @param string $prompt Prompt.
	 * @return string|\WP_Error Text of the answer.
	 */
	private static function ask_gemini( $key, $model, $prompt ) {
		$body = self::post_json(
			'Google Gemini',
			// phpcs:ignore PluginCheck.CodeAnalysis.AIProvider.DirectIntegration -- Opt-in, with the site owner's own key; the WordPress AI Client needs WordPress 7.0, this plugin supports 6.2.
			'https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode( $model ) . ':generateContent',
			array( 'x-goog-api-key' => $key ),
			array(
				'contents' => array( array( 'parts' => array( array( 'text' => $prompt ) ) ) ),
				'store'    => false,
			)
		);
		if ( is_wp_error( $body ) ) {
			return $body;
		}

		$text = '';
		foreach ( (array) ( $body['candidates'][0]['content']['parts'] ?? array() ) as $part ) {
			if ( empty( $part['thought'] ) && isset( $part['text'] ) && is_string( $part['text'] ) ) {
				$text .= $part['text'];
			}
		}
		if ( '' === trim( $text ) ) {
			return self::no_text( 'Google Gemini', $body['promptFeedback']['blockReason'] ?? ( $body['candidates'][0]['finishReason'] ?? '' ) );
		}
		return $text;
	}

	/**
	 * Sends a prompt to OpenAI.
	 *
	 * @param string $key    API key.
	 * @param string $model  Model name.
	 * @param string $prompt Prompt.
	 * @return string|\WP_Error Text of the answer.
	 */
	private static function ask_openai( $key, $model, $prompt ) {
		$request = array(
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
			'store'    => false,
		);
		if ( Settings::DEFAULT_OPENAI_MODEL === $model ) {
			// Short texts need little reasoning. Other models may not know this setting.
			$request['reasoning_effort'] = 'low';
		}

		$body = self::post_json(
			'OpenAI',
			// phpcs:ignore PluginCheck.CodeAnalysis.AIProvider.DirectIntegration -- Opt-in, with the site owner's own key; the WordPress AI Client needs WordPress 7.0, this plugin supports 6.2.
			'https://api.openai.com/v1/chat/completions',
			array( 'Authorization' => 'Bearer ' . $key ),
			$request
		);
		if ( is_wp_error( $body ) ) {
			return $body;
		}

		$message = (array) ( $body['choices'][0]['message'] ?? array() );
		if ( ! isset( $message['content'] ) || ! is_string( $message['content'] ) || '' === trim( $message['content'] ) ) {
			return self::no_text( 'OpenAI', $message['refusal'] ?? ( $body['choices'][0]['finish_reason'] ?? '' ) );
		}
		return $message['content'];
	}

	/**
	 * Posts JSON to a provider and returns its decoded answer.
	 *
	 * Problems get the status 424, not 502 or 504: some hosts and proxies replace pages with those codes by a page of
	 * their own, and the message of the provider would never reach the writer.
	 *
	 * @param string                $service Name of the service, for messages.
	 * @param string                $url     Address.
	 * @param array<string, string> $headers Headers with the key.
	 * @param array<string, mixed>  $data    Request.
	 * @return array<string, mixed>|\WP_Error
	 */
	private static function post_json( $service, $url, array $headers, array $data ) {
		$response = wp_remote_post(
			$url,
			array(
				'timeout' => 45,
				'headers' => array( 'Content-Type' => 'application/json' ) + $headers,
				'body'    => (string) wp_json_encode( $data ),
			)
		);
		if ( is_wp_error( $response ) ) {
			return new \WP_Error(
				'vsa_seo_ai_unreachable',
				/* translators: 1: name of the AI service, 2: technical reason. */
				sprintf( __( '%1$s could not be reached: %2$s', 'vsa-smart-seo-suite' ), $service, $response->get_error_message() ),
				array( 'status' => 424 )
			);
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$body = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		if ( $code < 200 || $code >= 300 || ! is_array( $body ) ) {
			$reason = is_array( $body ) && isset( $body['error']['message'] ) && is_string( $body['error']['message'] ) ? $body['error']['message'] : 'HTTP ' . $code;
			return new \WP_Error(
				'vsa_seo_ai_error',
				/* translators: 1: name of the AI service, 2: message of the service. */
				sprintf( __( '%1$s returned an error: %2$s', 'vsa-smart-seo-suite' ), $service, sanitize_text_field( $reason ) ),
				array( 'status' => 424 )
			);
		}
		return $body;
	}

	/**
	 * Error for an answer that holds no text, for example because the request was blocked.
	 *
	 * @param string $service Name of the service.
	 * @param mixed  $reason  Reason given by the service.
	 * @return \WP_Error
	 */
	private static function no_text( $service, $reason ) {
		return new \WP_Error(
			'vsa_seo_ai_empty',
			/* translators: 1: name of the AI service, 2: reason given by the service. */
			sprintf( __( '%1$s returned no text. Reason given: %2$s', 'vsa-smart-seo-suite' ), $service, is_string( $reason ) && '' !== $reason ? sanitize_text_field( $reason ) : '-' ),
			array( 'status' => 424 )
		);
	}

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
		$ctx   = "Title: {$title}\nFocus Keyword: {$keyword}\nContent Snippet: " . mb_substr( $snippet, 0, 800 );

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
