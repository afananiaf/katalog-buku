<?php

namespace App\Jobs;

use App\Services\BookSyncService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Throwable;

class SyncBooksJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public function __construct(
        public readonly string $query,
        public readonly int $limit = 10,
        public readonly ?string $asOfIso = null
    ) {}

    /**
     * @return array<int, int>
     */
    public function backoff(): array
    {
        return [5, 15, 30];
    }

    public function handle(BookSyncService $bookSyncService): void
    {
        $asOf = $this->asOfIso !== null ? Carbon::parse($this->asOfIso) : null;

        $bookSyncService->sync($this->query, $this->limit, $asOf, rethrow: true);
    }

    public function failed(Throwable $exception): void
    {
        Log::error('SyncBooksJob gagal setelah seluruh percobaan retry.', [
            'query' => $this->query,
            'limit' => $this->limit,
            'error' => $exception->getMessage(),
        ]);
    }
}

