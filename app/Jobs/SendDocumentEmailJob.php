<?php

namespace App\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Log;
use App\Mail\DocumentMail;
use App\Services\TenantMailService;
use Exception;

class SendDocumentEmailJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * The number of times the job may be attempted.
     */
    public int $tries = 3;

    /**
     * The number of seconds to wait before retrying the job.
     */
    public array $backoff = [10, 30, 60];

    /**
     * Delete the job if its models no longer exist.
     */
    public bool $deleteWhenMissingModels = true;

    /**
     * Create a new job instance.
     */
    public function __construct(
        public ?int $companyId,
        public string $to,
        public array $ccList,
        public string $subject,
        public string $body,
        public string $pdfContent,
        public string $filename = 'document.pdf'
    ) {}

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        try {
            // Configure SMTP for the specific tenant
            if ($this->companyId) {
                TenantMailService::configureForCompany($this->companyId);
            }

            $mail = new DocumentMail(
                $this->subject,
                $this->body,
                $this->pdfContent,
                $this->filename
            );

            $pendingMail = Mail::to($this->to);
            if (!empty($this->ccList)) {
                $pendingMail->cc($this->ccList);
            }

            $pendingMail->send($mail);

            Log::info("SendDocumentEmailJob: Successfully sent document email to {$this->to} for company {$this->companyId}.");
        } catch (Exception $e) {
            Log::error("SendDocumentEmailJob failed for {$this->to} (Company {$this->companyId}): " . $e->getMessage());
            throw $e; // Allow queue runner to retry per $tries and $backoff
        }
    }
}
