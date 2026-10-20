<?php

namespace App\Services\Ai;

use App\Contracts\AiTutorProvider;
use App\Exceptions\AiTutorProviderException;
use Illuminate\Contracts\Container\Container;

final class AiTutorProviderRegistry
{
    /** @var array<string, AiTutorProvider> */
    private array $instances = [];

    public function __construct(private readonly Container $container, private readonly array $definitions) {}

    public function current(): AiTutorProvider
    {
        if (! config('ai.enabled', false)) {
            throw new AiTutorProviderException('AI tutoring is not enabled.', 'disabled');
        }

        $key = config('ai.provider');
        if (! is_string($key) || $key === '') {
            throw new AiTutorProviderException('No AI provider has been selected.', 'not_configured');
        }
        if (! is_string(config('ai.model')) || trim((string) config('ai.model')) === '') {
            throw new AiTutorProviderException('No model has been configured for the selected AI provider.', 'model_not_configured');
        }
        $definition = $this->definitions[$key] ?? null;
        if (! is_array($definition) || ! ($definition['enabled'] ?? false)) {
            throw new AiTutorProviderException('The selected AI provider is not enabled.', 'provider_disabled');
        }
        if (isset($this->instances[$key])) return $this->instances[$key];

        $adapter = $definition['adapter'] ?? null;
        if (! is_string($adapter) || ! class_exists($adapter)) {
            throw new AiTutorProviderException('The selected AI provider adapter is not configured.', 'invalid_configuration');
        }
        $provider = $this->container->make($adapter);
        if (! $provider instanceof AiTutorProvider || $provider->key() !== $key) {
            throw new AiTutorProviderException('The AI provider adapter does not match its configured key.', 'invalid_adapter');
        }

        return $this->instances[$key] = $provider;
    }
}
