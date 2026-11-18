<?php

declare(strict_types=1);

namespace CodeLingo\Services\Judge;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;

/** Talks to a self-hosted Judge0 server (see spec section 7.10). */
final class Judge0Client implements JudgeClientInterface
{
    private const BATCH_SIZE = 20;      // Judge0's default maximum batch size
    private const POLL_SECONDS = 25;    // how long we wait for results in total
    private const POLL_PAUSE_US = 300000;

    private Client $http;

    public function __construct(string $baseUrl, string $token, ?Client $http = null)
    {
        $headers = ['Accept' => 'application/json'];
        if ($token !== '') {
            $headers['X-Auth-Token'] = $token;
        }

        $this->http = $http ?? new Client([
            'base_uri'        => rtrim($baseUrl, '/') . '/',
            'timeout'         => 15,
            'connect_timeout' => 5,
            'http_errors'     => false,
            'headers'         => $headers,
        ]);
    }

    public function runMany(string $sourceCode, int $languageId, array $stdins, array $limits): array
    {
        $results = [];

        foreach (array_chunk($stdins, self::BATCH_SIZE) as $chunk) {
            foreach ($this->runBatch($sourceCode, $languageId, $chunk, $limits) as $result) {
                $results[] = $result;
            }
        }

        return $results;
    }

    /**
     * Sends one batch and waits for every result.
     *
     * @param list<string> $stdins
     * @return list<array<string,mixed>>
     */
    private function runBatch(string $sourceCode, int $languageId, array $stdins, array $limits): array
    {
        $submissions = [];
        foreach ($stdins as $stdin) {
            $submissions[] = [
                'language_id'     => $languageId,
                'source_code'     => base64_encode($sourceCode),
                'stdin'           => base64_encode($stdin),
                'cpu_time_limit'  => (float) $limits['cpu_time_limit'],
                'wall_time_limit' => (float) $limits['wall_time_limit'],
                'memory_limit'    => (int) $limits['memory_limit'],
                'max_file_size'   => 64, // KB of output a program may write
            ];
        }

        $created = $this->request('POST', 'submissions/batch', [
            'query' => ['base64_encoded' => 'true'],
            'json'  => ['submissions' => $submissions],
        ]);

        $tokens = [];
        foreach ($created as $entry) {
            if (!is_array($entry) || !isset($entry['token']) || !is_string($entry['token'])) {
                throw new JudgeUnavailableException('The code checker refused the submission batch.');
            }
            $tokens[] = $entry['token'];
        }
        if (count($tokens) !== count($stdins)) {
            throw new JudgeUnavailableException('The code checker accepted the wrong number of submissions.');
        }

        // Ask for the results until every submission has finished (Judge0 status 1 and 2 mean "not yet").
        $deadline = microtime(true) + self::POLL_SECONDS;
        do {
            usleep(self::POLL_PAUSE_US);

            $data = $this->request('GET', 'submissions/batch', [
                'query' => ['tokens' => implode(',', $tokens), 'base64_encoded' => 'true'],
            ]);

            $byToken = [];
            foreach (($data['submissions'] ?? []) as $row) {
                if (is_array($row) && isset($row['token'])) {
                    $byToken[$row['token']] = $row;
                }
            }

            $finished = true;
            foreach ($tokens as $token) {
                if (!isset($byToken[$token]) || (int) ($byToken[$token]['status']['id'] ?? 0) < 3) {
                    $finished = false;
                    break;
                }
            }
        } while (!$finished && microtime(true) < $deadline);

        if (!$finished) {
            throw new JudgeUnavailableException('Timed out waiting for the code checker.');
        }

        $ordered = [];
        foreach ($tokens as $token) {
            $ordered[] = $this->normalise($byToken[$token]);
        }

        return $ordered;
    }

    /** One Judge0 result in the shape the rest of the app uses. */
    private function normalise(array $row): array
    {
        return [
            'status_id'      => (int) ($row['status']['id'] ?? 0),
            'stdout'         => self::decode($row['stdout'] ?? null),
            'stderr'         => self::decode($row['stderr'] ?? null),
            'compile_output' => self::decode($row['compile_output'] ?? null),
            'message'        => self::decode($row['message'] ?? null),
            'time_ms'        => isset($row['time']) ? (int) round(((float) $row['time']) * 1000) : null,
            'memory_kb'      => isset($row['memory']) ? (int) $row['memory'] : null,
        ];
    }

    /** Judge0 sends base64 text with line breaks in it. */
    private static function decode(mixed $value): string
    {
        if (!is_string($value) || $value === '') {
            return '';
        }
        $decoded = base64_decode(str_replace(["\r", "\n"], '', $value));

        return $decoded === false ? '' : $decoded;
    }

    /** @return array<mixed> */
    private function request(string $method, string $uri, array $options): array
    {
        try {
            $response = $this->http->request($method, $uri, $options);
        } catch (GuzzleException $e) {
            throw new JudgeUnavailableException('Cannot reach the code checker: ' . $e->getMessage(), 0, $e);
        }

        $status = $response->getStatusCode();
        if ($status < 200 || $status >= 300) {
            throw new JudgeUnavailableException("The code checker answered with HTTP $status.");
        }

        $data = json_decode((string) $response->getBody(), true);
        if (!is_array($data)) {
            throw new JudgeUnavailableException('The code checker sent an unreadable answer.');
        }

        return $data;
    }
}