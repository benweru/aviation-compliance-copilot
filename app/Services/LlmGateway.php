<?php

namespace App\Services;

use Closure;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Log;
use Laravel\Ai\Embeddings;
use Throwable;

use function Laravel\Ai\agent;

/**
 * The single door to the AI model. Every AI call in AvCo goes through here, so:
 *  - the provider and model are chosen in one place (config/avco.php),
 *  - the app keeps working when there is no key ("offline" = rule checks only),
 *  - no call ever gets tools: the model can only return text/JSON, never act.
 */
class LlmGateway
{
    public ?Throwable $lastEmbedFailure = null;

    public function provider(): string
    {
        return config('avco.llm.provider');
    }

    public function isOnline(): bool
    {
        if (config('avco.llm.offline')) {
            return false;
        }

        return filled(config('ai.providers.'.$this->provider().'.key'));
    }

    public function modeLabel(): string
    {
        return $this->isOnline() ? 'AI live ('.ucfirst($this->provider()).')' : 'AI offline, rule checks only';
    }

    public function lastEmbedFailure(): ?Throwable
    {
        return $this->lastEmbedFailure;
    }

    /**
     * Embeds texts for semantic search. Returns null when offline or on failure.
     *
     * @param  list<string>  $texts
     * @return list<list<float>>|null
     */
    public function embed(array $texts): ?array
    {
        if (! $this->isOnline() || $texts === []) {
            return null;
        }

        try {
            $vectors = [];
            foreach (array_chunk($texts, 50) as $chunk) {
                $response = Embeddings::for($chunk)
                    ->dimensions(config('avco.llm.embedding_dimensions'))
                    ->timeout(config('avco.llm.timeout'))
                    ->generate($this->provider(), config('avco.llm.embedding_model'));

                array_push($vectors, ...$response->embeddings);
            }

            $this->lastEmbedFailure = null;

            return $vectors;
        } catch (Throwable $e) {
            $this->lastEmbedFailure = $e;
            Log::warning('AvCo embeddings failed', ['error' => $e->getMessage()]);

            return null;
        }
    }

    /**
     * Asks the model for JSON that matches $schema. No tools are passed, ever.
     * Returns null when offline or when the call fails; callers must then fall back.
     * Callers must still validate the returned array: model output is untrusted.
     *
     * @param  Closure(JsonSchema): array  $schema
     * @param  array<int, mixed>  $attachments  laravel/ai File objects (images, PDFs)
     * @return array<string, mixed>|null
     */
    public function structured(string $instructions, string $prompt, Closure $schema, array $attachments = []): ?array
    {
        if (! $this->isOnline()) {
            return null;
        }

        try {
            $response = agent(instructions: $instructions, schema: $schema)
                ->prompt(
                    $prompt,
                    attachments: $attachments,
                    provider: $this->provider(),
                    model: config('avco.llm.text_model'),
                    timeout: config('avco.llm.timeout'),
                );

            return $response->structured ?? null;
        } catch (Throwable $e) {
            // Never log the prompt: it can contain applicant data.
            Log::warning('AvCo structured AI call failed', ['error' => $e->getMessage()]);

            return null;
        }
    }
}
