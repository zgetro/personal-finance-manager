<?php

namespace App\Services;

use App\Enums\TransactionType;
use App\Models\Account;
use Illuminate\Support\Carbon;
use Throwable;

class StatementParser
{
    public function __construct(protected TransactionCategorizer $categorizer) {}

    /**
     * @return array{format: string, rows: array<int, array{row_number: int, raw: array<string, string>, normalized: array<string, mixed>|null, error: string|null, status: string}>}
     */
    public function parse(string $path, Account $account): array
    {
        $handle = fopen($path, 'r');

        if ($handle === false) {
            return ['format' => 'csv', 'rows' => []];
        }

        $firstLine = (string) fgets($handle);
        rewind($handle);
        $delimiter = $this->detectDelimiter($firstLine);
        $header = fgetcsv($handle, 0, $delimiter) ?: [];
        $map = $this->mapHeader($header);
        $hasHeader = $this->looksLikeHeader($map);

        if (! $hasHeader) {
            rewind($handle);
        }

        $rows = [];
        $seenFingerprints = [];
        $rowNumber = $hasHeader ? 1 : 0;

        while (($values = fgetcsv($handle, 0, $delimiter)) !== false) {
            $rowNumber++;

            if ($this->isEmptyRow($values)) {
                continue;
            }

            $raw = $hasHeader
                ? $this->combineWithHeader($header, $values)
                : array_combine(
                    array_map(fn (int $i) => 'column_'.($i + 1), array_keys($values)),
                    $values,
                );

            try {
                $normalized = $this->normalize($raw, $map, $account);

                if (isset($seenFingerprints[$normalized['fingerprint']])) {
                    $normalized['duplicate'] = true;
                }

                $seenFingerprints[$normalized['fingerprint']] = true;

                $rows[] = [
                    'row_number' => $rowNumber,
                    'raw' => $raw,
                    'normalized' => $normalized,
                    'error' => null,
                    'status' => 'ready',
                ];
            } catch (Throwable $exception) {
                $rows[] = [
                    'row_number' => $rowNumber,
                    'raw' => $raw,
                    'normalized' => null,
                    'error' => $exception->getMessage(),
                    'status' => 'invalid',
                ];
            }
        }

        fclose($handle);

        return ['format' => 'csv', 'rows' => $rows];
    }

    protected function detectDelimiter(string $line): string
    {
        $counts = [
            ',' => substr_count($line, ','),
            ';' => substr_count($line, ';'),
            "\t" => substr_count($line, "\t"),
        ];

        arsort($counts);

        return (string) array_key_first($counts);
    }

    /**
     * @param  array<int, string|null>  $header
     * @return array<string, int>
     */
    protected function mapHeader(array $header): array
    {
        $map = [];

        foreach ($header as $index => $column) {
            $key = $this->normalizeKey((string) $column);
            $map[$key] = $index;
        }

        return $map;
    }

    /**
     * @param  array<string, int>  $map
     */
    protected function looksLikeHeader(array $map): bool
    {
        $dateKeys = ['date', 'transactiondate', 'valuedate', 'posteddate', 'txndate'];
        $descriptionKeys = ['description', 'narration', 'details', 'particulars', 'memo', 'transaction'];

        $hasDate = count(array_intersect($dateKeys, array_keys($map))) > 0;
        $hasDescription = count(array_intersect($descriptionKeys, array_keys($map))) > 0;

        return $hasDate || $hasDescription;
    }

    /**
     * @param  array<int, string|null>  $header
     * @param  array<int, string|null>  $values
     * @return array<string, string>
     */
    protected function combineWithHeader(array $header, array $values): array
    {
        $raw = [];

        foreach ($header as $index => $column) {
            $key = trim((string) $column) ?: 'column_'.($index + 1);
            $raw[$key] = (string) ($values[$index] ?? '');
        }

        return $raw;
    }

    /**
     * @param  array<int, string|null>  $values
     */
    protected function isEmptyRow(array $values): bool
    {
        foreach ($values as $value) {
            if (trim((string) $value) !== '') {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  array<string, string>  $raw
     * @param  array<string, int>  $map
     * @return array<string, mixed>
     */
    protected function normalize(array $raw, array $map, Account $account): array
    {
        $values = [];

        foreach ($raw as $key => $value) {
            $values[$this->normalizeKey((string) $key)] = $value;
        }

        $date = $this->firstValue($values, ['date', 'transactiondate', 'valuedate', 'posteddate', 'txndate']);
        $description = $this->firstValue($values, ['description', 'narration', 'details', 'particulars', 'memo', 'transaction']);
        $merchant = $this->firstValue($values, ['merchant', 'payee', 'vendor']);
        $reference = $this->firstValue($values, ['reference', 'refno', 'chequeno', 'transactionid', 'utr']);
        $balance = $this->firstValue($values, ['balance', 'closingbalance']);

        if ($date === null) {
            throw new \RuntimeException('Missing transaction date.');
        }

        $parsedDate = $this->parseDate($date);

        if (! $parsedDate) {
            throw new \RuntimeException('Unrecognised date "'.$date.'".');
        }

        if ($description === null || trim($description) === '') {
            $description = 'Imported transaction';
        }

        $debit = $this->parseAmount($this->firstValue($values, ['debit', 'withdrawal', 'withdrawalamt', 'dr']));
        $credit = $this->parseAmount($this->firstValue($values, ['credit', 'deposit', 'depositamt', 'cr']));
        $amount = $this->parseAmount($this->firstValue($values, ['amount', 'transactionamount', 'value']));

        if ($debit !== null && $debit !== 0) {
            $direction = 'debit';
            $amountMinor = abs($debit);
        } elseif ($credit !== null && $credit !== 0) {
            $direction = 'credit';
            $amountMinor = abs($credit);
        } elseif ($amount !== null && $amount !== 0) {
            $direction = $amount < 0 ? 'debit' : 'credit';
            $amountMinor = abs($amount);
        } else {
            throw new \RuntimeException('Missing or zero amount.');
        }

        $currency = $account->currency_code;
        $type = $direction === 'credit' ? TransactionType::Income : TransactionType::Expense;
        $suggestion = $this->categorizer->suggest($account->household, $description, $merchant, $type);
        $fingerprint = $this->fingerprint($account, $parsedDate, $amountMinor, $direction, $description);

        return [
            'transaction_date' => $parsedDate->toDateString(),
            'description' => trim($description),
            'merchant' => $merchant ? trim($merchant) : null,
            'amount_minor' => $amountMinor,
            'currency_code' => $currency,
            'direction' => $direction,
            'type' => $type->value,
            'reference' => $reference,
            'balance_minor' => $balance !== null ? $this->parseAmount($balance) : null,
            'fingerprint' => $fingerprint,
            'category_id' => $suggestion['category_id'],
            'suggestion_confidence' => $suggestion['confidence'],
            'suggestion_source' => $suggestion['source'],
            'suggestion_reason' => $suggestion['reason'],
            'duplicate' => false,
        ];
    }

    /**
     * @param  array<string, string>  $values
     * @param  array<int, string>  $keys
     */
    protected function firstValue(array $values, array $keys): ?string
    {
        foreach ($keys as $key) {
            if (isset($values[$key]) && trim((string) $values[$key]) !== '') {
                return trim((string) $values[$key]);
            }
        }

        return null;
    }

    protected function parseAmount(?string $value): ?int
    {
        if ($value === null || trim($value) === '') {
            return null;
        }

        $negative = str_contains($value, '(') && str_contains($value, ')')
            || str_starts_with(trim($value), '-');

        $cleaned = preg_replace('/[^0-9.]/', '', $value);

        if ($cleaned === '' || $cleaned === '.') {
            return null;
        }

        $minor = (int) round(((float) $cleaned) * 100);

        return $negative ? -$minor : $minor;
    }

    protected function parseDate(string $value): ?Carbon
    {
        $value = trim($value);

        if (is_numeric($value) && (int) $value > 20000 && (int) $value < 60000) {
            return Carbon::create(1899, 12, 30)->addDays((int) $value);
        }

        $formats = ['Y-m-d', 'd/m/Y', 'd-m-Y', 'd-M-Y', 'd M Y', 'm/d/Y', 'Y/m/d', 'd.m.Y'];

        foreach ($formats as $format) {
            try {
                $date = Carbon::createFromFormat('!'.$format, $value);

                if ($date !== false) {
                    return $date;
                }
            } catch (Throwable) {
                continue;
            }
        }

        try {
            return Carbon::parse($value);
        } catch (Throwable) {
            return null;
        }
    }

    protected function fingerprint(Account $account, Carbon $date, int $amountMinor, string $direction, string $description): string
    {
        $normalizedDescription = strtolower(preg_replace('/\s+/', ' ', trim($description)) ?? $description);

        return sha1(implode('|', [
            $account->id,
            $date->toDateString(),
            $amountMinor,
            $direction,
            $normalizedDescription,
        ]));
    }

    protected function normalizeKey(string $key): string
    {
        return strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $key) ?? $key);
    }
}
