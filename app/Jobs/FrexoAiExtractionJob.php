<?php

namespace App\Jobs;

use App\Models\Company;
use App\Models\FrexoAi\ExtractionRun;
use App\Models\User;
use App\Services\FrexoAi\Observability\FrexoAiLogger;
use App\Services\FrexoAi\Pipeline\StagedExtractionPipeline;
use App\Services\FrexoAiCreditService;
use Exception;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Http\UploadedFile;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

class FrexoAiExtractionJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public string $runUuid;
    public int $companyId;
    public int $userId;
    public string $module;
    public array $storedFileMeta;

    public int $timeout = 180;
    public int $tries = 2;

    public function __construct(
        string $runUuid,
        int $companyId,
        int $userId,
        string $module,
        array $storedFileMeta
    ) {
        $this->runUuid = $runUuid;
        $this->companyId = $companyId;
        $this->userId = $userId;
        $this->module = $module;
        $this->storedFileMeta = $storedFileMeta;
    }

    public function handle(): void
    {
        $run = ExtractionRun::where('uuid', $this->runUuid)
            ->where('company_id', $this->companyId)
            ->first();

        if (!$run) {
            Log::error("FrexoAiExtractionJob: Run record {$this->runUuid} not found for company {$this->companyId}");
            return;
        }

        // Authenticate tenant context for thread safety
        $user = User::find($this->userId);
        if ($user) {
            Auth::setUser($user);
        }

        $run->update([
            'status' => 'PROCESSING',
            'processing_summary' => array_merge($run->processing_summary ?? [], [
                'stage' => 'ingest',
                'progress' => 20,
                'started_at' => now()->toIso8601String(),
            ]),
        ]);

        $uploadedFiles = [];
        try {
            foreach ($this->storedFileMeta as $meta) {
                if (file_exists($meta['path'])) {
                    $uploadedFiles[] = new UploadedFile(
                        $meta['path'],
                        $meta['name'],
                        $meta['mime'] ?? null,
                        null,
                        true // test mode to allow non-HTTP uploaded file
                    );
                }
            }

            if (empty($uploadedFiles)) {
                throw new Exception('No uploaded files were found on disk for processing.');
            }

            $run->update([
                'processing_summary' => array_merge($run->processing_summary ?? [], [
                    'stage' => 'extracting',
                    'progress' => 45,
                ]),
            ]);

            $pipeline = app(StagedExtractionPipeline::class);
            $result = $pipeline->execute($uploadedFiles, $this->module);

            $run->update([
                'processing_summary' => array_merge($run->processing_summary ?? [], [
                    'stage' => 'reconciling',
                    'progress' => 85,
                ]),
            ]);

            // Credit deduction
            $creditInfo = null;
            if (config('frexo_ai.billing.enabled', true)) {
                try {
                    $creditService = app(FrexoAiCreditService::class);
                    $usage = $pipeline->getLastUsage();
                    $tokens = (int) ($usage['total_tokens'] ?? 0);
                    $creditsToDeduct = $tokens > 0 
                        ? (float) ($tokens / max(1, config('frexo_ai.billing.tokens_per_credit', 100)))
                        : (float) count($uploadedFiles);

                    $creditService->deductCredits(
                        $this->companyId,
                        $creditsToDeduct,
                        "Frexo AI {$this->module} async extraction run {$this->runUuid}",
                        $this->userId
                    );

                    $creditInfo = [
                        'tokens_used' => $tokens,
                        'credits_deducted' => $creditsToDeduct,
                        'remaining_credits' => $creditService->getCompanyCredits($this->companyId),
                    ];
                } catch (\Throwable $e) {
                    Log::warning("FrexoAi credit deduction failed: " . $e->getMessage());
                }
            }

            // Save completed run
            $run->update([
                'status' => 'COMPLETED',
                'processing_summary' => [
                    'stage' => 'completed',
                    'progress' => 100,
                    'completed_at' => now()->toIso8601String(),
                    'result' => $result->toArray(),
                    'credit_info' => $creditInfo,
                ],
            ]);

            FrexoAiLogger::logExtractionCompleted($this->runUuid, [
                'async' => true,
                'company_id' => $this->companyId,
                'module' => $this->module,
            ]);

        } catch (\Throwable $e) {
            Log::error("FrexoAiExtractionJob failed: " . $e->getMessage(), [
                'uuid' => $this->runUuid,
                'company_id' => $this->companyId,
                'exception' => $e->getTraceAsString(),
            ]);

            $run->update([
                'status' => 'FAILED',
                'processing_summary' => array_merge($run->processing_summary ?? [], [
                    'stage' => 'failed',
                    'progress' => 0,
                    'error' => $e->getMessage(),
                    'failed_at' => now()->toIso8601String(),
                ]),
            ]);
        } finally {
            // Clean up temporary files on disk
            foreach ($this->storedFileMeta as $meta) {
                if (!empty($meta['path']) && file_exists($meta['path'])) {
                    @unlink($meta['path']);
                }
            }
            if (!empty($this->storedFileMeta[0]['dir']) && is_dir($this->storedFileMeta[0]['dir'])) {
                @rmdir($this->storedFileMeta[0]['dir']);
            }
        }
    }
}
