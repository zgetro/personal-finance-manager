<?php

namespace App\Http\Controllers;

use App\Enums\TransactionStatus;
use App\Models\ImportBatch;
use App\Models\RawImportRow;
use App\Models\Transaction;
use App\Services\CurrencyExchange;
use App\Services\StatementParser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class ImportController extends Controller
{
    public function index(Request $request): Response
    {
        $household = $this->household($request);

        $batches = ImportBatch::query()
            ->with(['account', 'user'])
            ->where('household_id', $household->id)
            ->orderByDesc('created_at')
            ->get()
            ->map(fn (ImportBatch $batch) => [
                'id' => $batch->id,
                'filename' => $batch->original_filename,
                'account' => $batch->account->name,
                'account_id' => $batch->account_id,
                'status' => $batch->status,
                'rows_total' => $batch->rows_total,
                'rows_committed' => $batch->rows_committed,
                'rows_duplicate' => $batch->rows_duplicate,
                'rows_failed' => $batch->rows_failed,
                'uploaded_by' => $batch->user->name,
                'created_at' => $batch->created_at->format('d M Y, H:i'),
            ]);

        return Inertia::render('imports/index', [
            'batches' => $batches,
            'accounts' => $this->visibleAccounts($request->user(), $household)
                ->where('status', 'active')
                ->orderBy('name')
                ->get(['id', 'name', 'currency_code']),
        ]);
    }

    public function store(Request $request, StatementParser $parser): RedirectResponse
    {
        $household = $this->household($request);

        $validated = $request->validate([
            'account_id' => ['required', 'integer'],
            'statement' => ['required', 'file', 'mimes:csv,txt', 'max:10240'],
        ]);

        $account = $this->visibleAccounts($request->user(), $household)->whereKey($validated['account_id'])->firstOrFail();
        $file = $request->file('statement');

        $hash = hash_file('sha256', $file->getRealPath());
        $path = $file->storeAs(
            'imports/'.$household->id,
            Str::uuid().'.csv',
            'local',
        );

        abort_if($path === false, 500, 'Unable to store the uploaded statement.');

        $parsed = $parser->parse(Storage::disk('local')->path($path), $account);

        if (count($parsed['rows']) === 0) {
            Storage::disk('local')->delete($path);

            return back()->withErrors([
                'statement' => 'No transaction rows could be read from that file. Check the column headers (date, description, amount or debit/credit).',
            ]);
        }

        $batch = DB::transaction(function () use ($request, $household, $account, $file, $hash, $path, $parsed) {
            $batch = ImportBatch::create([
                'household_id' => $household->id,
                'account_id' => $account->id,
                'user_id' => $request->user()->id,
                'original_filename' => $file->getClientOriginalName(),
                'stored_path' => $path,
                'file_hash' => $hash,
                'format' => $parsed['format'],
                'status' => 'review',
                'rows_total' => count($parsed['rows']),
            ]);

            $existingFingerprints = Transaction::query()
                ->where('account_id', $account->id)
                ->whereNotNull('fingerprint')
                ->pluck('fingerprint')
                ->flip();

            $errors = [];
            $duplicates = 0;
            $invalid = 0;

            foreach ($parsed['rows'] as $row) {
                $status = $row['status'];
                $error = $row['error'];
                $normalized = $row['normalized'];

                if ($normalized !== null && ($normalized['duplicate'] || $existingFingerprints->has($normalized['fingerprint']))) {
                    $status = 'duplicate';
                    $normalized['duplicate'] = true;
                    $duplicates++;
                }

                if ($status === 'invalid') {
                    $invalid++;
                    $errors[] = ['row' => $row['row_number'], 'error' => $error];
                }

                RawImportRow::create([
                    'import_batch_id' => $batch->id,
                    'row_number' => $row['row_number'],
                    'raw_values' => $row['raw'],
                    'normalized' => $normalized,
                    'status' => $status,
                    'error' => $error,
                ]);
            }

            $batch->update([
                'rows_duplicate' => $duplicates,
                'rows_failed' => $invalid,
                'error_report' => $errors ?: null,
            ]);

            return $batch;
        });

        $this->audit($request, 'import.created', $batch, [], [
            'filename' => $batch->original_filename,
            'rows_total' => $batch->rows_total,
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Statement parsed. Review the rows before committing.']);

        return to_route('imports.show', $batch);
    }

    public function show(Request $request, ImportBatch $import): Response
    {
        $household = $this->household($request);
        abort_unless($import->household_id === $household->id, 404);

        $import->load(['account', 'user']);

        $rows = $import->rows()
            ->orderBy('row_number')
            ->get()
            ->map(fn (RawImportRow $row) => [
                'id' => $row->id,
                'row_number' => $row->row_number,
                'status' => $row->status,
                'error' => $row->error,
                'raw' => $row->raw_values,
                'normalized' => $row->normalized,
            ]);

        return Inertia::render('imports/show', [
            'batch' => [
                'id' => $import->id,
                'filename' => $import->original_filename,
                'account' => $import->account->name,
                'account_id' => $import->account_id,
                'status' => $import->status,
                'rows_total' => $import->rows_total,
                'rows_committed' => $import->rows_committed,
                'rows_duplicate' => $import->rows_duplicate,
                'rows_failed' => $import->rows_failed,
                'error_report' => $import->error_report,
                'uploaded_by' => $import->user->name,
                'created_at' => $import->created_at->format('d M Y, H:i'),
                'committed_at' => $import->committed_at?->format('d M Y, H:i'),
                'file_hash' => $import->file_hash,
            ],
            'rows' => $rows,
        ]);
    }

    public function commit(Request $request, ImportBatch $import, CurrencyExchange $exchange): RedirectResponse
    {
        $household = $this->household($request);
        abort_unless($import->household_id === $household->id, 404);

        if ($import->status === 'committed') {
            Inertia::flash('toast', ['type' => 'info', 'message' => 'This import has already been committed.']);

            return to_route('imports.show', $import);
        }

        $account = $import->account;
        $committed = 0;
        $skipped = 0;

        DB::transaction(function () use ($request, $import, $account, $household, $exchange, &$committed, &$skipped) {
            $rows = $import->rows()->where('status', 'ready')->orderBy('row_number')->get();

            foreach ($rows as $row) {
                $normalized = $row->normalized;

                if (! is_array($normalized)) {
                    $skipped++;

                    continue;
                }

                $duplicateExists = Transaction::query()
                    ->where('account_id', $account->id)
                    ->where('fingerprint', $normalized['fingerprint'])
                    ->exists();

                if ($duplicateExists) {
                    $row->update(['status' => 'duplicate']);
                    $skipped++;

                    continue;
                }

                $categoryId = $normalized['category_id'] ?? null;
                $baseAmountMinor = $exchange->convert(
                    $normalized['amount_minor'],
                    $normalized['currency_code'],
                    $household->currency_code,
                ) ?? $normalized['amount_minor'];
                $exchangeRate = $exchange->rate($normalized['currency_code'], $household->currency_code) ?? 1.0;

                $transaction = Transaction::create([
                    'household_id' => $import->household_id,
                    'account_id' => $account->id,
                    'member_id' => $account->member_id,
                    'category_id' => $categoryId,
                    'suggested_category_id' => $categoryId,
                    'import_batch_id' => $import->id,
                    'transaction_date' => $normalized['transaction_date'],
                    'description' => $normalized['description'],
                    'merchant' => $normalized['merchant'] ?? null,
                    'amount_minor' => $normalized['amount_minor'],
                    'base_amount_minor' => $baseAmountMinor,
                    'exchange_rate' => $exchangeRate,
                    'currency_code' => $normalized['currency_code'],
                    'direction' => $normalized['direction'],
                    'type' => $normalized['type'],
                    'status' => $categoryId ? TransactionStatus::Suggested : TransactionStatus::NeedsReview,
                    'suggestion_source' => $normalized['suggestion_source'] ?? null,
                    'suggestion_confidence' => $normalized['suggestion_confidence'] ?? null,
                    'external_reference' => $normalized['reference'] ?? null,
                    'fingerprint' => $normalized['fingerprint'],
                    'created_by' => $request->user()->id,
                ]);

                $row->update([
                    'status' => 'committed',
                    'transaction_id' => $transaction->id,
                ]);

                $committed++;
            }

            $import->update([
                'status' => 'committed',
                'rows_committed' => $committed,
                'rows_duplicate' => $import->rows_duplicate + $skipped,
                'committed_at' => now(),
            ]);
        });

        $this->audit($request, 'import.committed', $import, [], [
            'rows_committed' => $committed,
            'rows_skipped' => $skipped,
        ]);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $committed.' transaction(s) staged for review. '.$skipped.' duplicate row(s) skipped.',
        ]);

        return to_route('transactions.index', ['status' => TransactionStatus::NeedsReview->value]);
    }
}
