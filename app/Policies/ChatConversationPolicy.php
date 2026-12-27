<?php

namespace App\Policies;

use App\Models\ChatConversation;
use App\Models\User;

class ChatConversationPolicy
{
    public function view(User $user, ChatConversation $conversation): bool
    {
        if ($conversation->company_id !== $user->company_id) {
            return false;
        }

        return $conversation->participants()->where('user_id', $user->id)->exists();
    }

    public function sendMessage(User $user, ChatConversation $conversation): bool
    {
        return $this->view($user, $conversation);
    }

    public function update(User $user, ChatConversation $conversation): bool
    {
        if ($conversation->company_id !== $user->company_id) {
            return false;
        }

        return $conversation->participants()
            ->where('user_id', $user->id)
            ->where('role', 'admin')
            ->exists() || $conversation->created_by === $user->id;
    }

    public function delete(User $user, ChatConversation $conversation): bool
    {
        return $this->update($user, $conversation);
    }
}