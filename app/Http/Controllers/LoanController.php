<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreLoanRequest;
use App\Http\Requests\UpdateLoanRequest;
use App\Models\Book;
use App\Models\Loan;
use Illuminate\Http\Request;

class LoanController extends Controller
{
    // GET /api/loans - peminjaman milik user yang login
    public function index(Request $request)
    {
        $loans = $request->user()->loans()->with('book')->latest()->get();

        return response()->json($loans);
    }

    // POST /api/loans - pinjam buku
    public function store(StoreLoanRequest $request)
    {
        $data = $request->validated();
        $book = Book::find($data['book_id']);

        if ($book->stok < 1) {
            return response()->json(['message' => 'Stok buku habis'], 422);
        }

        $book->decrement('stok');

        // user_id otomatis diisi dari user yang login
        $loan = $request->user()->loans()->create([
            'book_id'        => $book->id,
            'tanggal_pinjam' => $data['tanggal_pinjam'],
            'status'         => 'Dipinjam',
        ]);

        return response()->json($loan->load('book'), 201);
    }

    // GET /api/loans/{id}
    public function show(Request $request, $id)
    {
        return response()->json($this->findOwnedLoan($request, $id)->load('book'));
    }

    // PATCH /api/loans/{id} - ubah / kembalikan buku
    public function update(UpdateLoanRequest $request, $id)
    {
        $loan = $this->findOwnedLoan($request, $id);
        $data = $request->validated();

        $statusLama = $loan->status;
        $statusBaru = $data['status'] ?? $statusLama;

        if ($statusLama === 'Dikembalikan' && $statusBaru === 'Dipinjam') {
            return response()->json(
                ['message' => 'Peminjaman yang sudah dikembalikan tidak bisa dipinjam lagi'],
                422
            );
        }

        // Saat dikembalikan: stok buku bertambah, tanggal kembali diisi
        if ($statusLama === 'Dipinjam' && $statusBaru === 'Dikembalikan') {
            $loan->book()->increment('stok');
            $data['tanggal_kembali'] = $data['tanggal_kembali'] ?? now()->toDateString();
        }

        $loan->update($data);

        return response()->json($loan->load('book'));
    }

    // DELETE /api/loans/{id}
    public function destroy(Request $request, $id)
    {
        $loan = $this->findOwnedLoan($request, $id);

        // Jika masih dipinjam, stok dikembalikan dulu
        if ($loan->status === 'Dipinjam') {
            $loan->book()->increment('stok');
        }

        $loan->delete();

        return response()->json(['message' => 'Peminjaman berhasil dihapus']);
    }

    // Cari peminjaman: 404 jika tidak ada, 403 jika bukan milik user
    private function findOwnedLoan(Request $request, $id)
    {
        $loan = Loan::find($id);

        if (! $loan) {
            abort(404, 'Peminjaman tidak ditemukan');
        }

        if ($loan->user_id != $request->user()->id) {
            abort(403, 'Anda tidak memiliki izin untuk peminjaman ini');
        }

        return $loan;
    }
}