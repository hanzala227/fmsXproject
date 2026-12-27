<?php

namespace Database\Seeders;

use App\Models\ChatContact;
use App\Models\ChatConversation;
use App\Models\ChatMessage;
use App\Models\ChatParticipant;
use App\Models\Company;
use App\Models\User;
use Illuminate\Database\Seeder;

class ChatDemoSeeder extends Seeder
{
    public function run(): void
    {
        $company = Company::first();
        if (!$company) {
            $company = Company::create(['name' => 'Demo Company', 'code' => 'DEMO']);
        }

        $user1 = User::where('company_id', $company->id)->first();
        if (!$user1) {
            $user1 = User::factory()->create(['company_id' => $company->id, 'name' => 'Demo User 1', 'email' => 'demo1@example.com', 'status' => 'Enable']);
        }

        $user2 = User::where('company_id', $company->id)->where('id', '!=', $user1->id)->first();
        if (!$user2) {
            $user2 = User::factory()->create(['company_id' => $company->id, 'name' => 'Demo User 2', 'email' => 'demo2@example.com', 'status' => 'Enable']);
        }

        // Add contacts both ways
        ChatContact::firstOrCreate(['owner_id' => $user1->id, 'contact_id' => $user2->id], ['company_id' => $company->id]);
        ChatContact::firstOrCreate(['owner_id' => $user2->id, 'contact_id' => $user1->id], ['company_id' => $company->id]);

        // Create conversation
        $conversation = ChatConversation::create([
            'company_id' => $company->id,
            'type' => 'direct',
            'title' => null,
            'created_by' => $user1->id,
        ]);

        ChatParticipant::firstOrCreate(['conversation_id' => $conversation->id, 'user_id' => $user1->id], [
            'company_id' => $company->id,
            'role' => 'admin',
            'joined_at' => now(),
        ]);
        ChatParticipant::firstOrCreate(['conversation_id' => $conversation->id, 'user_id' => $user2->id], [
            'company_id' => $company->id,
            'role' => 'member',
            'joined_at' => now(),
        ]);

        ChatMessage::create([
            'company_id' => $company->id,
            'conversation_id' => $conversation->id,
            'sender_id' => $user1->id,
            'body' => 'Hello, this is a test message.',
            'type' => 'text',
        ]);
        ChatMessage::create([
            'company_id' => $company->id,
            'conversation_id' => $conversation->id,
            'sender_id' => $user2->id,
            'body' => 'Hi! Reply from user 2.',
            'type' => 'text',
        ]);

        $this->command->info('Chat demo data seeded. User1: ' . $user1->email . ' / User2: ' . $user2->email);
    }
}