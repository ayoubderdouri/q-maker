<?php

namespace App\Policies;

use App\Models\Survey;
use App\Models\User;

class SurveyPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasAnyRole(User::ROLE_ADMIN, User::ROLE_CREATOR);
    }

    public function view(User $user, Survey $survey): bool
    {
        return $user->hasRole(User::ROLE_ADMIN) || $user->id === $survey->user_id;
    }

    public function create(User $user): bool
    {
        return $user->hasAnyRole(User::ROLE_ADMIN, User::ROLE_CREATOR);
    }

    public function update(User $user, Survey $survey): bool
    {
        return $user->hasRole(User::ROLE_ADMIN) || $user->id === $survey->user_id;
    }

    public function delete(User $user, Survey $survey): bool
    {
        return $user->hasRole(User::ROLE_ADMIN) || $user->id === $survey->user_id;
    }
}
