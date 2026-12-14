<?php

namespace App\Actions\Notifications;

use App\Models\User;
use Lorisleiva\Actions\Concerns\AsAction;

class ClearNotifications
{
    use AsAction;

    /**
     * Delete all of the user's notifications, read and unread.
     *
     * @return int The number of notifications deleted.
     */
    public function handle(User $user): int
    {
        return $user->notifications()->delete();
    }
}
