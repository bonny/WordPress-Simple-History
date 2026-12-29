<?php
/**
 * An AI provider for tests: one text model, no requests.
 *
 * Loaded only on WordPress 7.0+, where the interfaces exist.
 */

use WordPress\AiClient\Providers\Contracts\ModelMetadataDirectoryInterface;
use WordPress\AiClient\Providers\Contracts\ProviderAvailabilityInterface;
use WordPress\AiClient\Providers\Contracts\ProviderInterface;
use WordPress\AiClient\Providers\DTO\ProviderMetadata;
use WordPress\AiClient\Providers\Enums\ProviderTypeEnum;
use WordPress\AiClient\Providers\Models\Contracts\ModelInterface;
use WordPress\AiClient\Providers\Models\DTO\ModelConfig;
use WordPress\AiClient\Providers\Models\DTO\ModelMetadata;
use WordPress\AiClient\Providers\Models\DTO\SupportedOption;
use WordPress\AiClient\Providers\Models\Enums\CapabilityEnum;
use WordPress\AiClient\Providers\Models\Enums\OptionEnum;

class Ask_Log_Fake_AI_Provider implements ProviderInterface {
	/** @var bool Whether the provider says it has a working key. */
	public static $is_configured = false;

	public static function metadata(): ProviderMetadata {
		return new ProviderMetadata( 'sh-fake', 'Fake', ProviderTypeEnum::cloud() );
	}

	public static function model( string $modelId, ?ModelConfig $modelConfig = null ): ModelInterface {
		throw new RuntimeException( 'The fake provider answers no prompts.' );
	}

	public static function availability(): ProviderAvailabilityInterface {
		return new class() implements ProviderAvailabilityInterface {
			public function isConfigured(): bool {
				return Ask_Log_Fake_AI_Provider::$is_configured;
			}
		};
	}

	public static function modelMetadataDirectory(): ModelMetadataDirectoryInterface {
		return new class() implements ModelMetadataDirectoryInterface {
			public function listModelMetadata(): array {
				return [
					new ModelMetadata(
						'fake-1',
						'Fake 1',
						[ CapabilityEnum::textGeneration() ],
						[
							new SupportedOption( OptionEnum::systemInstruction() ),
							new SupportedOption( OptionEnum::maxTokens() ),
							new SupportedOption( OptionEnum::outputMimeType() ),
							new SupportedOption( OptionEnum::outputSchema() ),
							new SupportedOption( OptionEnum::inputModalities() ),
							new SupportedOption( OptionEnum::outputModalities() ),
						]
					),
				];
			}

			public function hasModelMetadata( string $modelId ): bool {
				return $modelId === 'fake-1';
			}

			public function getModelMetadata( string $modelId ): ModelMetadata {
				return $this->listModelMetadata()[0];
			}
		};
	}
}
