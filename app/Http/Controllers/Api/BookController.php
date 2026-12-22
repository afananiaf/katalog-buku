<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreBookRequest;
use App\Http\Requests\UpdateBookRequest;
use App\Models\Book;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class BookController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $search = trim((string) $request->query('search', ''));
        $perPage = min(max((int) $request->query('per_page', 15), 1), 100);

        $books = Book::query()
            ->with('lastSyncLog:id,started_at,finished_at')
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($subQuery) use ($search) {
                    $subQuery->where('title', 'like', "%{$search}%")
                        ->orWhere('author_name', 'like', "%{$search}%")
                        ->orWhere('external_id', 'like', "%{$search}%");
                });
            })
            ->latest('updated_at')
            ->paginate($perPage);

        return response()->json([
            'message' => 'Daftar katalog buku berhasil diambil.',
            'data' => $books,
        ]);
    }

    public function store(StoreBookRequest $request): JsonResponse
    {
        $data = $request->validated();
        $data['synced_at'] = isset($data['synced_at'])
            ? Carbon::parse($data['synced_at'])
            : Carbon::now();

        $book = Book::create($data);

        return response()->json([
            'message' => 'Data katalog buku lokal berhasil ditambahkan.',
            'data' => $book,
        ], 201);
    }

    public function show(Book $book): JsonResponse
    {
        $book->load('lastSyncLog:id,started_at,finished_at,total_fetched,total_inserted,total_updated');

        return response()->json([
            'message' => 'Detail katalog buku berhasil diambil.',
            'data' => $book,
        ]);
    }

    public function update(UpdateBookRequest $request, Book $book): JsonResponse
    {
        $data = $request->validated();
        // Perbarui synced_at agar perubahan lokal menang atas sync lama
        $data['synced_at'] = Carbon::now();

        $book->update($data);

        return response()->json([
            'message' => 'Data katalog buku lokal berhasil diperbarui.',
            'data' => $book->fresh(),
        ]);
    }

    public function destroy(Book $book): JsonResponse
    {
        $book->delete();

        return response()->json([
            'message' => 'Data katalog buku berhasil dihapus.',
        ]);
    }
}
