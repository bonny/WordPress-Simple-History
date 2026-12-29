<?php
/**
 * Minimal stubs for the WordPress AI client (WordPress 7.0+).
 *
 * php-stubs/wordpress-stubs is pinned to 6.9, which predates the AI client.
 * Only what the plugin calls is declared; the prompt builder's fluent methods
 * are magic in core too (documented with @method), so __call stands in for them.
 */

/**
 * @return bool
 */
function wp_supports_ai(): bool {
	return true;
}

/**
 * @return array<string, array<string, mixed>>
 */
function wp_get_connectors(): array {
	return [];
}

/**
 * @param mixed $prompt
 * @return WP_AI_Client_Prompt_Builder
 */
function wp_ai_client_prompt( $prompt = null ): WP_AI_Client_Prompt_Builder {
	return new WP_AI_Client_Prompt_Builder();
}

/**
 * @method self using_system_instruction(string $systemInstruction)
 * @method self using_temperature(float $temperature)
 * @method self using_max_tokens(int $maxTokens)
 * @method self as_json_response(?array<string, mixed> $schema = null)
 * @method bool is_supported_for_text_generation()
 * @method mixed generate_text_result()
 */
class WP_AI_Client_Prompt_Builder {
}
