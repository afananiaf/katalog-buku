<?php

namespace App\Services;

use App\Models\Book;
use App\Models\SyncLog;
use Carbon\CarbonInterface;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class BookSyncService
{
    public function __construct(
        private readonly OpenLibraryService $openLibraryService
    ) {}

    /**
     * @return array{sync_log: SyncLog, total_skipped: int, http_status: int}
     *
     * @throws Throwable
     */
    public function sync(
        string $query,
        int $limit = 10,
        ?CarbonInterface $asOf = null,
        bool $rethrow = false
    ): array {
        $startedAt = Carbon::now();
        $incomingSyncedAt = $asOf !== null ? Carbon::instance($asOf) : $startedAt;

        // Dibuat di luar DB::transaction() agar log tetap tersimpan saat proses gagal
        $syncLog = SyncLog::create([
            'started_at' => $startedAt,
            'total_fetched' => 0,
            'total_inserted' => 0,
            'total_updated' => 0,
        ]);

        $totalFetched = 0;
        $totalInserted = 0;
        $totalUpdated = 0;
        $totalSkipped = 0;
        $transactionCommitted = false;

        try {
            $items = $this->openLibraryService->searchBooks($query, $limit);
            $totalFetched = count($items);

            // Deduplikasi apabila payload API memuat work_key ganda
            $uniqueItems = [];
            foreach ($items as $item) {
                $uniqueItems[$item['external_id']] = $item;
            }

            DB::transaction(function () use (
                $uniqueItems,
                $incomingSyncedAt,
                $syncLog,
                &$totalInserted,
                &$totalUpdated,
                &$totalSkipped
            ): void {
                foreach ($uniqueItems as $item) {
                    $existing = Book::query()
                        ->where('external_id', $item['external_id'])
                        ->lockForUpdate()
                        ->first();

                    if ($existing === null) {
                        Book::create([
                            'external_id' => $item['external_id'],
                            'title' => $item['title'],
                            'author_name' => $item['author_name'],
                            'first_publish_year' => $item['first_publish_year'],
                            'synced_at' => $incomingSyncedAt,
                            'last_sync_log_id' => $syncLog->id,
                        ]);
                        $totalInserted++;

                        continue;
                    }

                    // Last-write-wins berbasis synced_at
                    $localIsOlder = $existing->synced_at === null
                        || $incomingSyncedAt->greaterThan($existing->synced_at);

                    if ($localIsOlder) {
                        $existing->update([
                            'title' => $item['title'],
                            'author_name' => $item['author_name'],
                            'first_publish_year' => $item['first_publish_year'],
                            'synced_at' => $incomingSyncedAt,
                            'last_sync_log_id' => $syncLog->id,
                        ]);
                        $totalUpdated++;
                    } else {
                        $totalSkipped++;
                    }
                }
            });

            $transactionCommitted = true;

            $syncLog->update([
                'finished_at' => Carbon::now(),
                'total_fetched' => $totalFetched,
                'total_inserted' => $totalInserted,
                'total_updated' => $totalUpdated,
                'error_message' => null,
            ]);

            return [
                'sync_log' => $syncLog->fresh(),
                'total_skipped' => $totalSkipped,
                'http_status' => 200,
            ];
        } catch (Throwable $exception) {
            [$httpStatus, $errorMessage] = $this->formatError($exception);

            // Jika transaksi database rollback, counter insert/update wajib 0 agar akurat
            if (! $transactionCommitted) {
                $totalInserted = 0;
                $totalUpdated = 0;
                $totalSkipped = 0;
            }

            Log::error('Sinkronisasi katalog buku gagal.', [
                'sync_log_id' => $syncLog->id,
                'query' => $query,
                'http_status' => $httpStatus,
                'error' => $exception->getMessage(),
            ]);

            $syncLog->update([
                'finished_at' => Carbon::now(),
                'total_fetched' => $totalFetched,
                'total_inserted' => $totalInserted,
                'total_updated' => $totalUpdated,
                'error_message' => $errorMessage,
            ]);

            if ($rethrow) {
                throw $exception;
            }

            return [
                'sync_log' => $syncLog->fresh(),
                'total_skipped' => $totalSkipped,
                'http_status' => $httpStatus,
            ];
        }
    }

    /**
     * @return array{0: int, 1: string}
     */
    private function formatError(Throwable $exception): array
    {
        if ($exception instanceof RequestException) {
            $status = $exception->response->status();
            $bodySnippet = trim(mb_substr($exception->response->body(), 0, 400));
            $message = "HTTP {$status}: " . ($bodySnippet !== '' ? $bodySnippet : $exception->getMessage());

            $mappedStatus = match (true) {
                $status === 429 => 429,
                $status >= 500 => 502,
                default => 502,
            };

            return [$mappedStatus, mb_substr($message, 0, 2000)];
        }

        if ($exception instanceof ConnectionException) {
            return [504, mb_substr('Timeout/Koneksi gagal: ' . $exception->getMessage(), 0, 2000)];
        }

        $safeMessage = config('app.debug')
            ? $exception->getMessage()
            : 'Terjadi kesalahan internal saat sinkronisasi.';

        return [500, mb_substr($safeMessage, 0, 2000)];
    }
}
