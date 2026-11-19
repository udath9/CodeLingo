<?php

declare(strict_types=1);

namespace CodeLingo\Services\Ai;

/** Tries the main AI; if it is busy or down, tries the backup. The rest of the app sees just one AI. */
final class FallbackAi implements AiClientInterface
{
    private string $lastModel;

    public function __construct(private AiClientInterface $primary, private AiClientInterface $backup)
    {
        $this->lastModel = $primary->model();
    }

    public function isConfigured(): bool
    {
        return $this->primary->isConfigured() || $this->backup->isConfigured();
    }

    /** The model that answered last, so the log shows who really wrote each hint. */
    public function model(): string
    {
        return $this->lastModel;
    }

    public function generate(string $systemPrompt, string $userMessage, array $options = []): array
    {
        try {
            $out = $this->primary->generate($systemPrompt, $userMessage, $options);
            $this->lastModel = $this->primary->model();

            return $out;
        } catch (AiUnavailableException $e) {
            error_log('The main AI failed, trying the backup: ' . $e->getMessage());
        }

        $out = $this->backup->generate($systemPrompt, $userMessage, $options); // if this fails too, the error goes up
        $this->lastModel = $this->backup->model();

        return $out;
    }
}