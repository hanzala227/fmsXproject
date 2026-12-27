<?php

namespace Tests\Feature;

use App\Models\ChatContact;
use App\Models\ChatConversation;
use App\Models\ChatParticipant;
use App\Models\Company;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ChatFeatureTest extends TestCase
{
    use RefreshDatabase;

    protected function makeCompanyAndUsers(): array
    {
        $company = Company::create(['name' => 'Chat Co', 'code' => 'CC']);
        $user1 = User::factory()->create(['company_id' => $company->id, 'status' => 'Enable', 'email' => 'u1@example.com']);
        $user2 = User::factory()->create(['company_id' => $company->id, 'status' => 'Enable', 'email' => 'u2@example.com']);
        return [$company, $user1, $user2];
    }

    public function test_send_message_and_list(): void
    {
        [$company, $user1, $user2] = $this->makeCompanyAndUsers();

        $conv = ChatConversation::create(['company_id' => $company->id, 'type' => 'direct', 'created_by' => $user1->id]);
        ChatParticipant::create(['company_id' => $company->id, 'conversation_id' => $conv->id, 'user_id' => $user1->id, 'role' => 'admin', 'joined_at' => now()]);
        ChatParticipant::create(['company_id' => $company->id, 'conversation_id' => $conv->id, 'user_id' => $user2->id, 'role' => 'member', 'joined_at' => now()]);

        $this->actingAs($user1);

        $res = $this->postJson("/chat/conversations/{$conv->id}/messages", ['body' => '<b>Hello</b>']);
        $res->assertStatus(201);
        $this->assertDatabaseHas('chat_messages', [
            'conversation_id' => $conv->id,
            'sender_id' => $user1->id,
            'body' => 'Hello',
        ]);

        $show = $this->getJson("/chat/conversations/{$conv->id}");
        $show->assertOk();
        $this->assertNotEmpty($show->json('data.messages'));
    }

    public function test_add_contact_and_list(): void
    {
        [$company, $user1, $user2] = $this->makeCompanyAndUsers();

        $this->actingAs($user1);

        $add = $this->postJson('/chat/contacts', ['email' => $user2->email]);
        $add->assertStatus(201);

        $list = $this->getJson('/chat/contacts');
        $list->assertOk();
        $this->assertCount(1, $list->json('data'));
    }

    public function test_typing_status(): void
    {
        [$company, $user1, $user2] = $this->makeCompanyAndUsers();

        $conv = ChatConversation::create(['company_id' => $company->id, 'type' => 'direct', 'created_by' => $user1->id]);
        ChatParticipant::create(['company_id' => $company->id, 'conversation_id' => $conv->id, 'user_id' => $user1->id, 'role' => 'admin', 'joined_at' => now()]);
        ChatParticipant::create(['company_id' => $company->id, 'conversation_id' => $conv->id, 'user_id' => $user2->id, 'role' => 'member', 'joined_at' => now()]);

        $this->actingAs($user1);
        $this->postJson("/chat/conversations/{$conv->id}/typing")->assertOk();

        $this->actingAs($user2);
        $status = $this->getJson("/chat/conversations/{$conv->id}/typing");
        $status->assertOk();
        $this->assertNotEmpty($status->json('data'));
    }

    public function test_direct_conversation_is_reused(): void
    {
        [$company, $user1, $user2] = $this->makeCompanyAndUsers();

        $this->actingAs($user1);
        $first = $this->postJson('/chat/conversations', ['type' => 'direct', 'user_ids' => [$user2->id]]);
        $first->assertStatus(201);
        $firstId = $first->json('data.id');

        $second = $this->postJson('/chat/conversations', ['type' => 'direct', 'user_ids' => [$user2->id]]);
        $second->assertOk();
        $this->assertSame($firstId, $second->json('data.id'));
        $this->assertDatabaseCount('chat_conversations', 1);
    }

    public function test_cross_tenant_blocked(): void
    {
        $companyA = Company::create(['name' => 'A', 'code' => 'A']);
        $companyB = Company::create(['name' => 'B', 'code' => 'B']);
        $userA = User::factory()->create(['company_id' => $companyA->id, 'status' => 'Enable']);
        $userB = User::factory()->create(['company_id' => $companyB->id, 'status' => 'Enable']);

        $convB = ChatConversation::create(['company_id' => $companyB->id, 'type' => 'direct', 'created_by' => $userB->id]);
        ChatParticipant::create(['company_id' => $companyB->id, 'conversation_id' => $convB->id, 'user_id' => $userB->id, 'role' => 'admin', 'joined_at' => now()]);

        $this->actingAs($userA);
        $this->getJson("/chat/conversations/{$convB->id}")->assertStatus(404);
    }
}