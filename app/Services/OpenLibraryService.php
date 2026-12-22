<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class OpenLibraryService
{
    /**
     * Mengambil dan menormalisasi daftar buku dari Open Library Search API.
     *
     * @return array<int, array{external_id: string, title: string, author_name: ?string, first_publish_year: ?int}>
     *
     * @throws ConnectionException|RequestException
     */
    public function searchBooks(string $query, int $limit = 10): array
    {
        $baseUrl = rtrim((string) config('services.open_library.base_url'), '/');
        $timeout = (int) config('services.open_library.timeout', 15);
        $connectTimeout = (int) config('services.open_library.connect_timeout', 5);
        $maxAttempts = max(1, (int) config('services.open_library.max_attempts', 4));
        $userAgent = (string) config('services.open_library.user_agent');

        $url = "{$baseUrl}/search.json";
        $params = [
            'q' => $query,
            'limit' => $limit,
            'fields' => 'key,title,author_name,first_publish_year',
        ];

        for ($attempt = 1; $attempt <= $maxAttempts; $attempt++) {
            try {
                $response = Http::withHeaders([
                    'Accept' => 'application/json',
                    'User-Agent' => $userAgent,
                ])
                    ->connectTimeout($connectTimeout)
                    ->timeout($timeout)
                    ->get($url, $params);

                if ($response->successful()) {
                    $docs = $response->json('docs', []);

                    return is_array($docs) ? $this->normalizeDocs($docs) : [];
                }

                // Retry khusus HTTP 429 (rate limit) dan 5xx (gangguan server sementara)
                if ($this->shouldRetryStatus($response->status()) && $attempt < $maxAttempts) {
                    $delaySeconds = $this->calculateBackoffSeconds($attempt, $response);

                    Log::warning('Open Library API sementara gagal, menjadwalkan retry.', [
                        'status' => $response->status(),
                        'attempt' => $attempt,
                        'delay_seconds' => $delaySeconds,
                        'query' => $query,
                    ]);

                    sleep($delaySeconds);

                    continue;
                }

                $response->throw();
            } catch (ConnectionException $exception) {
                if ($attempt < $maxAttempts) {
                    $delaySeconds = $this->calculateBackoffSeconds($attempt);

                    Log::warning('Koneksi ke Open Library timeout, melakukan retry.', [
                        'attempt' => $attempt,
                        'delay_seconds' => $delaySeconds,
                        'message' => $exception->getMessage(),
                    ]);

                    sleep($delaySeconds);

                    continue;
                }

                throw $exception;
            }
        }

        return [];
    }

    private function shouldRetryStatus(int $status): bool
    {
        return $status === 429 || $status >= 500;
    }

    private function calculateBackoffSeconds(int $attempt, ?Response $response = null): int
    {
        if ($response !== null) {
            $retryAfter = trim($response->header('Retry-After'));

            if ($retryAfter !== '' && is_numeric($retryAfter)) {
                return min(max((int) $retryAfter, 1), 30);
            }

            if ($retryAfter !== '') {
                $retryTimestamp = strtotime($retryAfter);
                if ($retryTimestamp !== false) {
                    $seconds = $retryTimestamp - time();
                    if ($seconds > 0) {
                        return min($seconds, 30);
                    }
                }
            }
        }

        return min(2 ** ($attempt - 1), 30);
    }

    /**
     * @param  array<int, mixed>  $docs
     * @return array<int, array{external_id: string, title: string, author_name: ?string, first_publish_year: ?int}>
     */
    private function normalizeDocs(array $docs): array
    {
        $normalized = [];

        foreach ($docs as $doc) {
            if (! is_array($doc)) {
                continue;
            }

            $externalId = trim(strip_tags((string) ($doc['key'] ?? '')));
            $title = trim(strip_tags((string) ($doc['title'] ?? '')));

            if ($externalId === '' || $title === '') {
                continue;
            }

            $authorName = null;
            if (! empty($doc['author_name']) && is_array($doc['author_name'])) {
                $authors = array_values(array_filter(array_map(
                    static fn ($name): string => trim(strip_tags((string) $name)),
                    $doc['author_name']
                )));

                if ($authors !== []) {
                    $authorName = mb_substr(implode(', ', $authors), 0, 255);
                }
            }

            $publishYear = null;
            if (isset($doc['first_publish_year']) && is_numeric($doc['first_publish_year'])) {
                $year = (int) $doc['first_publish_year'];
                if ($year >= 1 && $year <= 9999) {
                    $publishYear = $year;
                }
            }

            $normalized[] = [
                'external_id' => mb_substr($externalId, 0, 100),
                'title' => mb_substr($title, 0, 255),
                'author_name' => $authorName,
                'first_publish_year' => $publishYear,
            ];
        }

        return $normalized;
    }
}
