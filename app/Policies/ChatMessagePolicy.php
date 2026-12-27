<?php

namespace App\Policies;

use App\Models\ChatMessage;
use App\Models\User;

class ChatMessagePolicy
{
    public function view(User $user, ChatMessage $message): bool
    {
        if ($message->company_id !== $user->company_id) {
            return false;
        }

        return $message->conversation->participants()->where('user_id', $user->id)->exists();
    }

    public function update(User $user, ChatMessage $message): bool
    {
        return $message->company_id === $user->company_id && $message->sender_id === $user->id;
    }

    public function delete(User $user, ChatMessage $message): bool
    {
        if ($message->company_id !== $user->company_id) {
            return false;
        }

        if ($message->sender_id === $user->id) {
            return true;
        }

        return $message->conversation->participants()
            ->where('user_id', $user->id)
            ->where('role', 'admin')
            ->exists();
    }
}