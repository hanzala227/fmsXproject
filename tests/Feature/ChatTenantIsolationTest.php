<?php

namespace Tests\Feature;

use App\Models\ChatConversation;
use App\Models\ChatMessage;
use App\Models\ChatParticipant;
use App\Models\Company;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ChatTenantIsolationTest extends TestCase
{
    use RefreshDatabase;

    protected function makeUser(int $companyId): User
    {
        return User::factory()->create([
            'company_id' => $companyId,
            'status' => 'Enable',
        ]);
    }

    public function test_user_cannot_see_other_company_conversations(): void
    {
        $companyA = Company::create(['name' => 'Company A', 'code' => 'CA']);
        $companyB = Company::create(['name' => 'Company B', 'code' => 'CB']);

        $userA = $this->makeUser($companyA->id);
        $userB = $this->makeUser($companyB->id);

        $convB = ChatConversation::create([
            'company_id' => $companyB->id,
            'type' => 'direct',
            'created_by' => $userB->id,
        ]);
        ChatParticipant::create([
            'company_id' => $companyB->id,
            'conversation_id' => $convB->id,
            'user_id' => $userB->id,
            'role' => 'admin',
            'joined_at' => now(),
        ]);

        $this->actingAs($userA);

        $response = $this->getJson('/chat/conversations');
        $response->assertOk();
        $this->assertEmpty($response->json('data'));
    }

    public function test_user_cannot_view_or_message_other_company_conversation(): void
    {
        $companyA = Company::create(['name' => 'Company A2', 'code' => 'CA2']);
        $companyB = Company::create(['name' => 'Company B2', 'code' => 'CB2']);

        $userA = $this->makeUser($companyA->id);
        $userB = $this->makeUser($companyB->id);

        $convB = ChatConversation::create([
            'company_id' => $companyB->id,
            'type' => 'direct',
            'created_by' => $userB->id,
        ]);
        ChatParticipant::create([
            'company_id' => $companyB->id,
            'conversation_id' => $convB->id,
            'user_id' => $userB->id,
            'role' => 'admin',
            'joined_at' => now(),
        ]);

        $this->actingAs($userA);

        $this->getJson("/chat/conversations/{$convB->id}")->assertStatus(404);
        $this->postJson("/chat/conversations/{$convB->id}/messages", ['body' => 'hi'])->assertStatus(404);
    }

    public function test_store_only_adds_same_company_users(): void
    {
        $companyA = Company::create(['name' => 'Company A3', 'code' => 'CA3']);
        $companyB = Company::create(['name' => 'Company B3', 'code' => 'CB3']);

        $userA = $this->makeUser($companyA->id);
        $userB = $this->makeUser($companyB->id);

        $this->actingAs($userA);

        $response = $this->postJson('/chat/conversations', [
            'type' => 'direct',
            'user_ids' => [$userB->id],
        ]);

        $response->assertStatus(201);
        $convId = $response->json('data.id');

        $this->assertDatabaseHas('chat_participants', [
            'conversation_id' => $convId,
            'user_id' => $userA->id,
        ]);
        $this->assertDatabaseMissing('chat_participants', [
            'conversation_id' => $convId,
            'user_id' => $userB->id,
        ]);
    }
}