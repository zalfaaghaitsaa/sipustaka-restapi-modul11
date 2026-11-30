<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreBookRequest;
use App\Http\Requests\UpdateBookRequest;
use App\Models\Book;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BookController extends Controller
{
    private const FIELDS = ['judul', 'penulis', 'penerbit', 'tahun_terbit', 'stok'];

    // GET /api/books - semua buku
    public function index(): JsonResponse
    {
        return response()->json(Book::latest()->get());
    }

    // POST /api/books - tambah buku (boleh dengan cover)
    public function store(StoreBookRequest $request): JsonResponse
    {
        $data = $request->safe()->only(self::FIELDS);

        if ($request->hasFile('cover')) {
            $data = [...$data, ...$this->storeCover($request->file('cover'))];
        }

        $book = Book::create($data);

        return response()->json($book, 201);
    }

    // GET /api/books/{id} - satu buku
    public function show($id): JsonResponse
    {
        return response()->json($this->findBook($id));
    }

    // PATCH /api/books/{id} - ubah buku
    // Jika mengirim cover, gunakan POST + field _method=PATCH
    public function update(UpdateBookRequest $request, $id): JsonResponse
    {
        $book = $this->findBook($id);
        $data = $request->safe()->only(self::FIELDS);

        if ($request->hasFile('cover')) {
            // Ganti cover lama dengan yang baru
            $this->deleteCover($book);
            $data = [...$data, ...$this->storeCover($request->file('cover'))];
        } elseif ($request->boolean('remove_cover')) {
            // Hapus cover tanpa mengganti
            $this->deleteCover($book);
            $data = [...$data, 'cover_path' => null, 'cover_name' => null];
        }

        $book->update($data);

        return response()->json($book);
    }

    // DELETE /api/books/{id} - hapus buku beserta covernya
    public function destroy($id): JsonResponse
    {
        $book = $this->findBook($id);
        $this->deleteCover($book);
        $book->delete();

        return response()->json(['message' => 'Buku berhasil dihapus']);
    }

    // GET /api/books/{id}/cover - membuka cover
    public function cover($id): StreamedResponse
    {
        $book = $this->findBook($id);

        if (! $book->cover_path || ! Storage::disk('local')->exists($book->cover_path)) {
            abort(404, 'Cover tidak ditemukan');
        }

        return Storage::disk('local')->response($book->cover_path, $book->cover_name, [], 'inline');
    }

    // Mencari buku, jika tidak ada kirim 404
    private function findBook($id): Book
    {
        $book = Book::find($id);

        if (! $book) {
            abort(404, 'Buku tidak ditemukan');
        }

        return $book;
    }

    // Simpan cover ke storage/app/private/covers
    private function storeCover(UploadedFile $file): array
    {
        return [
            'cover_path' => $file->store('covers', 'local'),
            'cover_name' => $file->getClientOriginalName(),
        ];
    }

    // Hapus cover lama dari storage (jika ada)
    private function deleteCover(Book $book): void
    {
        if ($book->cover_path) {
            Storage::disk('local')->delete($book->cover_path);
        }
    }
}