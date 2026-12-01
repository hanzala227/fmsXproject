<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\User;
use App\Services\SafeError;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class ErrorSanitizationAndPagesTest extends TestCase
{
    /**
     * Test SafeError service sanitization against SQL and PHP internal messages.
     */
    public function test_safe_error_sanitizes_sql_and_php_exceptions(): void
    {
        $sqlException = new \Exception("SQLSTATE[23000]: Integrity constraint violation: 1052 Column 'company_id' in where clause is ambiguous");
        $sanitizedSql = SafeError::message($sqlException);
        $this->assertEquals('An unexpected error occurred. Please try again.', $sanitizedSql);

        $duplicateException = new \Exception("SQLSTATE[23000]: Duplicate entry '123' for key 'users_user_id_unique'", 23000);
        $sanitizedDuplicate = SafeError::message($duplicateException);
        $this->assertEquals('A record with this identifier already exists in your company.', $sanitizedDuplicate);

        $phpException = new \Exception("Call to undefined method App\Models\Shipment::fake()");
        $sanitizedPhp = SafeError::message($phpException);
        $this->assertEquals('An unexpected error occurred. Please try again.', $sanitizedPhp);

        $normalException = new \Exception("Document has already been approved and cannot be deleted.");
        $normalMsg = SafeError::message($normalException);
        $this->assertEquals("Document has already been approved and cannot be deleted.", $normalMsg);
    }

    /**
     * Test custom error views render properly.
     */
    public function test_custom_404_page_renders_cleanly(): void
    {
        $response = $this->get('/non-existent-route-for-testing-404-freitx');
        $response->assertStatus(404);
        $response->assertSee('Page Not Found');
        $response->assertSee('Return to Dashboard');
        $response->assertDontSee('SQLSTATE');
        $response->assertDontSee('Stack trace');
    }

    /**
     * Test API unhandled exception returns sanitized JSON.
     */
    public function test_api_unhandled_exception_returns_sanitized_json(): void
    {
        Route::get('/api/test-error-leak-shield', function () {
            throw new \Illuminate\Database\QueryException(
                'mysql',
                'SELECT * FROM secret_financial_table WHERE password = 1',
                [],
                new \Exception("SQLSTATE[42S02]: Base table or view not found")
            );
        });

        $response = $this->getJson('/api/test-error-leak-shield');
        $response->assertStatus(500);
        $response->assertJson([
            'success' => false,
            'message' => 'An unexpected server error occurred. Please try again.'
        ]);
        $response->assertDontSee('secret_financial_table');
        $response->assertDontSee('SQLSTATE');
    }

    /**
     * Test custom 403 page.
     */
    public function test_custom_403_page_renders(): void
    {
        Route::get('/test-forbidden-route', function () {
            abort(403, 'Permission denied for this department.');
        });

        $response = $this->get('/test-forbidden-route');
        $response->assertStatus(403);
        $response->assertSee('Access Restricted');
        $response->assertSee('Permission denied for this department.');
    }
}
