<?php

namespace App\Policies;

use App\Models\AiConversation;
use App\Models\User;

class AiConversationPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole(User::ROLE_ADMIN, User::ROLE_CREATOR);
    }

    public function view(User $user, AiConversation $conversation): bool
    {
        return $user->id === $conversation->user_id || $user->hasRole(User::ROLE_ADMIN);
    }

    public function create(User $user): bool
    {
        return $user->hasAnyRole(User::ROLE_ADMIN, User::ROLE_CREATOR);
    }

    public function update(User $user, AiConversation $conversation): bool
    {
        return $this->view($user, $conversation);
    }

    public function delete(User $user, AiConversation $conversation): bool
    {
        return $this->view($user, $conversation);
    }
}
