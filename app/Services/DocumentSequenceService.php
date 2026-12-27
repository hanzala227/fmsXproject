<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use App\Models\Invoice;

class DocumentSequenceService
{
    /**
     * Generate a new concurrency-safe, gap-free sequence number for an invoice/DN/CN.
     * Format: PREFIX-NNNNNN-L (e.g., INV-000001-A, DN-000001-A, CN-000001-A).
     *
     * "Same original transaction" definition:
     * same company + document type + parent shipment (polymorphic parent) + bill-to party.
     *
     * The first group saved for that key gets the next main number and letter A.
     * Later groups for the same key reuse the main number and take the next letter.
     * A completely new key gets main number + 1 and letter A.
     *
     * @param int $companyId
     * @param string|null $sourceType e.g., 'App\Models\OceanImport'
     * @param int|null $sourceId e.g., 5
     * @param string $docType e.g., 'INV', 'DN', 'CN', 'BILL'
     * @param int|null $billToId e.g., 202
     * @return array [ 'main_no' => string, 'main_sequence_no' => string, 'group_letter' => string, 'invoice_no' => string ]
     */
    public function generateSequence(
        int $companyId,
        ?string $sourceType = null,
        ?int $sourceId = null,
        string $docType = 'INV',
        ?int $billToId = null
    ): array {
        $docType = strtoupper(trim($docType ?: 'INV'));

        return DB::transaction(function () use ($companyId, $sourceType, $sourceId, $docType, $billToId) {

            // 1. Check if an invoice of this type already exists for the "same original transaction":
            // same company + document type + parent shipment (polymorphic parent) + bill-to party
            if (!empty($sourceType) && !empty($sourceId) && !empty($billToId)) {
                $existingGroup = Invoice::withoutGlobalScopes()
                    ->withTrashed()
                    ->where('company_id', $companyId)
                    ->where('document_type', $docType)
                    ->where('invoiceable_type', $sourceType)
                    ->where('invoiceable_id', $sourceId)
                    ->where('bill_to_id', $billToId)
                    ->whereNotNull('main_no')
                    ->where('invoice_no', '!=', 'DRAFT')
                    ->lockForUpdate()
                    ->first();

                if ($existingGroup && !empty($existingGroup->main_no)) {
                    $mainNo = $existingGroup->main_no;
                    $mainSequenceNo = $existingGroup->main_sequence_no ?: ($docType . '-' . $mainNo);

                    // Find all letters ever used for this main_no (including cancelled, rejected, voided, soft-deleted)
                    // Rule 7: Cancelled or rejected documents keep their number with void status, and number/letter are never reused.
                    $usedLetters = Invoice::withoutGlobalScopes()
                        ->withTrashed()
                        ->where('company_id', $companyId)
                        ->where('document_type', $docType)
                        ->where('main_no', $mainNo)
                        ->pluck('group_letter')
                        ->filter()
                        ->map(fn($l) => strtoupper(trim((string) $l)))
                        ->all();

                    if (!empty($usedLetters)) {
                        usort($usedLetters, function ($a, $b) {
                            if (strlen($a) !== strlen($b)) {
                                return strlen($a) <=> strlen($b);
                            }
                            return strcmp($a, $b);
                        });
                        $highestUsed = end($usedLetters);
                        $candidateLetter = $this->incrementLetter($highestUsed);
                    } else {
                        $candidateLetter = 'A';
                    }

                    // Double-check no database collision on this specific letter
                    while (Invoice::withoutGlobalScopes()->withTrashed()
                        ->where('company_id', $companyId)
                        ->where('document_type', $docType)
                        ->where('main_no', $mainNo)
                        ->where('group_letter', $candidateLetter)
                        ->exists()
                    ) {
                        $candidateLetter = $this->incrementLetter($candidateLetter);
                    }

                    $fullInvoiceNo = "{$mainSequenceNo}-{$candidateLetter}";

                    return [
                        'main_no' => $mainNo,
                        'main_sequence_no' => $mainSequenceNo,
                        'group_letter' => $candidateLetter,
                        'invoice_no' => $fullInvoiceNo,
                    ];
                }
            }

            // 2. Completely new transaction key: allocate next gap-free main number + letter A
            // Row-level lock on document_sequences row for this company and document_type
            $sequence = DB::table('document_sequences')
                ->where('company_id', $companyId)
                ->where('document_type', $docType)
                ->lockForUpdate()
                ->first();

            if (!$sequence) {
                try {
                    DB::table('document_sequences')->insertOrIgnore([
                        'company_id' => $companyId,
                        'document_type' => $docType,
                        'current_number' => 0,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                } catch (\Throwable $e) {
                    // Handled gracefully for concurrent inserts
                }

                $sequence = DB::table('document_sequences')
                    ->where('company_id', $companyId)
                    ->where('document_type', $docType)
                    ->lockForUpdate()
                    ->first();
            }

            // Find highest existing numeric main_no in invoices for this company & docType
            $maxExistingMainNo = 0;
            $highestRow = Invoice::withoutGlobalScopes()
                ->withTrashed()
                ->where('company_id', $companyId)
                ->where('document_type', $docType)
                ->whereNotNull('main_no')
                ->orderByRaw('CAST(main_no AS UNSIGNED) DESC')
                ->first();

            if ($highestRow && is_numeric($highestRow->main_no)) {
                $maxExistingMainNo = (int) $highestRow->main_no;
            }

            $currentNumber = max((int) ($sequence->current_number ?? 0), $maxExistingMainNo);

            // Increment sequentially and ensure gap-free and zero collision
            do {
                $currentNumber++;
                $mainNo = str_pad((string) $currentNumber, 6, '0', STR_PAD_LEFT);
                $mainSequenceNo = $docType . '-' . $mainNo;
                $groupLetter = 'A';
                $fullInvoiceNo = "{$mainSequenceNo}-{$groupLetter}";

                $exists = Invoice::withoutGlobalScopes()
                    ->withTrashed()
                    ->where('company_id', $companyId)
                    ->where('document_type', $docType)
                    ->where(function ($q) use ($mainNo, $fullInvoiceNo) {
                        $q->where('main_no', $mainNo)
                          ->orWhere('invoice_no', $fullInvoiceNo);
                    })
                    ->exists();
            } while ($exists);

            if ($sequence && isset($sequence->id)) {
                DB::table('document_sequences')
                    ->where('id', $sequence->id)
                    ->update([
                        'current_number' => $currentNumber,
                        'updated_at' => now(),
                    ]);
            } else {
                DB::table('document_sequences')->updateOrInsert(
                    ['company_id' => $companyId, 'document_type' => $docType],
                    ['current_number' => $currentNumber, 'updated_at' => now()]
                );
            }

            return [
                'main_no' => $mainNo,
                'main_sequence_no' => $mainSequenceNo,
                'group_letter' => $groupLetter,
                'invoice_no' => $fullInvoiceNo,
            ];
        });
    }

    /**
     * Increment a single or multi-character alphabetical string.
     * e.g., A -> B, Z -> AA, AA -> AB, AZ -> BA
     */
    public function incrementLetter(string $letter): string
    {
        $letter = strtoupper(trim($letter));
        if (empty($letter)) {
            return 'A';
        }
        return ++$letter;
    }

    /**
     * Generate standard short Booking No. (File No.) for shipments with atomic pessimistic row locking.
     * Format: PREFIX-YYMM##### (e.g. MOE-261100001, MOI-261100001, MAE-261100001, MAI-261100001)
     */
    public static function generateBookingNo(string $prefix, string $modelClass, ?int $companyId = null): string
    {
        $ym = date('ym');
        $prefix = strtoupper(trim($prefix));
        $seqKey = "FILE_{$prefix}_{$ym}";
        $pattern = $prefix . '-' . $ym . '%';
        $cid = $companyId ?? auth()->user()?->company_id ?? 1;

        return DB::transaction(function () use ($prefix, $modelClass, $ym, $seqKey, $pattern, $cid) {
            $usesSoftDeletes = in_array(\Illuminate\Database\Eloquent\SoftDeletes::class, class_uses_recursive($modelClass), true);
            $baseQuery = fn() => $usesSoftDeletes
                ? $modelClass::withoutGlobalScopes()->withTrashed()
                : $modelClass::withoutGlobalScopes();

            // Atomic row-level lock on document_sequences row for this sequence key and company
            $sequence = DB::table('document_sequences')
                ->where('company_id', $cid)
                ->where('document_type', $seqKey)
                ->lockForUpdate()
                ->first();

            if (!$sequence) {
                // Initialize from existing maximum in database
                $records = $baseQuery()->where('file_no', 'like', $pattern)->pluck('file_no');
                $maxSeq = 0;
                foreach ($records as $fileNo) {
                    if (preg_match('/^' . preg_quote($prefix, '/') . '-' . $ym . '(\d{4,5})$/', $fileNo, $matches)) {
                        $seq = (int) $matches[1];
                        if ($seq > $maxSeq) {
                            $maxSeq = $seq;
                        }
                    }
                }

                try {
                    DB::table('document_sequences')->insertOrIgnore([
                        'company_id' => $cid,
                        'document_type' => $seqKey,
                        'current_number' => $maxSeq,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                } catch (\Throwable $e) {
                    // Handled gracefully for concurrent inserts
                }

                $sequence = DB::table('document_sequences')
                    ->where('company_id', $cid)
                    ->where('document_type', $seqKey)
                    ->lockForUpdate()
                    ->first();
            }

            $currentNumber = (int) ($sequence->current_number ?? 0);

            do {
                $currentNumber++;
                $proposed = sprintf('%s-%s%05d', $prefix, $ym, $currentNumber);
            } while ($baseQuery()->where('file_no', $proposed)->exists());

            if ($sequence && isset($sequence->id)) {
                DB::table('document_sequences')
                    ->where('id', $sequence->id)
                    ->update([
                        'current_number' => $currentNumber,
                        'updated_at' => now(),
                    ]);
            } else {
                DB::table('document_sequences')->updateOrInsert(
                    ['company_id' => $cid, 'document_type' => $seqKey],
                    ['current_number' => $currentNumber, 'updated_at' => now()]
                );
            }

            return $proposed;
        });
    }

    /**
     * Generate a simple atomic, sequential number for warehouse documents.
     * Format: PREFIX-000001 (e.g. WR-000001, WS-000001).
     * Keeps existing and API-supplied numbers; only generates when called.
     */
    public static function generateNumber(string $prefix, string $modelClass, string $column, ?int $companyId = null): string
    {
        $prefix = strtoupper(trim($prefix));
        $cid = $companyId ?? auth()->user()?->company_id ?? 1;
        $seqKey = $prefix;

        return \Illuminate\Support\Facades\DB::transaction(function () use ($prefix, $modelClass, $column, $cid, $seqKey) {
            $usesSoftDeletes = in_array(\Illuminate\Database\Eloquent\SoftDeletes::class, class_uses_recursive($modelClass), true);
            $baseQuery = fn() => $usesSoftDeletes
                ? $modelClass::withoutGlobalScopes()->withTrashed()
                : $modelClass::withoutGlobalScopes();

            $sequence = \Illuminate\Support\Facades\DB::table('document_sequences')
                ->where('company_id', $cid)
                ->where('document_type', $seqKey)
                ->lockForUpdate()
                ->first();

            if (!$sequence) {
                $records = $baseQuery()->where($column, 'like', $prefix . '-%')->pluck($column);
                $maxSeq = 0;
                foreach ($records as $no) {
                    if (preg_match('/^' . preg_quote($prefix, '/') . '-(\d+)$/', $no, $matches)) {
                        $seq = (int) $matches[1];
                        if ($seq > $maxSeq) {
                            $maxSeq = $seq;
                        }
                    }
                }

                try {
                    \Illuminate\Support\Facades\DB::table('document_sequences')->insertOrIgnore([
                        'company_id' => $cid,
                        'document_type' => $seqKey,
                        'current_number' => $maxSeq,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                } catch (\Throwable $e) {
                    // Handled gracefully for concurrent inserts
                }

                $sequence = \Illuminate\Support\Facades\DB::table('document_sequences')
                    ->where('company_id', $cid)
                    ->where('document_type', $seqKey)
                    ->lockForUpdate()
                    ->first();
            }

            $currentNumber = (int) ($sequence->current_number ?? 0);

            do {
                $currentNumber++;
                $proposed = sprintf('%s-%06d', $prefix, $currentNumber);
            } while ($baseQuery()->where($column, $proposed)->exists());

            if ($sequence && isset($sequence->id)) {
                \Illuminate\Support\Facades\DB::table('document_sequences')
                    ->where('id', $sequence->id)
                    ->update([
                        'current_number' => $currentNumber,
                        'updated_at' => now(),
                    ]);
            } else {
                \Illuminate\Support\Facades\DB::table('document_sequences')->updateOrInsert(
                    ['company_id' => $cid, 'document_type' => $seqKey],
                    ['current_number' => $currentNumber, 'updated_at' => now()]
                );
            }

            return $proposed;
        });
    }
}
