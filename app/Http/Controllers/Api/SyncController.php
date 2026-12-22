<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\SyncBookRequest;
use App\Jobs\SyncBooksJob;
use App\Models\SyncLog;
use App\Services\BookSyncService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Carbon;

class SyncController extends Controller
{
    public function trigger(SyncBookRequest $request, BookSyncService $bookSyncService): JsonResponse
    {
        $validated = $request->validated();
        $query = trim($validated['q']);
        $limit = (int) ($validated['limit'] ?? 10);
        $mode = $validated['mode'] ?? 'sync';
        $asOf = isset($validated['as_of']) ? Carbon::parse($validated['as_of']) : null;

        if ($mode === 'async') {
            SyncBooksJob::dispatch($query, $limit, $asOf?->toIso8601String());

            return response()->json([
                'message' => 'Proses sinkronisasi katalog buku telah dimasukkan ke antrean (queue).',
                'data' => [
                    'query' => $query,
                    'limit' => $limit,
                    'mode' => 'async',
                    'as_of' => $asOf?->toIso8601String(),
                ],
            ], 202);
        }

        $result = $bookSyncService->sync($query, $limit, $asOf, rethrow: false);
        $syncLog = $result['sync_log'];
        $httpStatus = $result['http_status'];

        $message = $httpStatus === 200
            ? 'Sinkronisasi katalog buku selesai.'
            : 'Sinkronisasi katalog buku gagal. Detail tercatat pada sync_logs.';

        return response()->json([
            'message' => $message,
            'data' => [
                'sync_log' => $syncLog,
                'total_skipped' => $result['total_skipped'],
            ],
        ], $httpStatus);
    }

    public function index(): JsonResponse
    {
        $logs = SyncLog::query()
            ->withCount('books')
            ->latest('id')
            ->paginate(15);

        return response()->json([
            'message' => 'Riwayat log sinkronisasi katalog buku berhasil diambil.',
            'data' => $logs,
        ]);
    }

    public function show(SyncLog $syncLog): JsonResponse
    {
        $syncLog->load('books:id,external_id,title,author_name,first_publish_year,synced_at,last_sync_log_id');

        return response()->json([
            'message' => 'Detail log sinkronisasi katalog buku berhasil diambil.',
            'data' => $syncLog,
        ]);
    }
}

