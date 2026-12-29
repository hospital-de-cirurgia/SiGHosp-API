<?php

use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

// Cada pessoa só escuta a própria caixa de entrada.
Broadcast::channel('inbox.{userId}', fn (User $user, int $userId): bool => $user->id === $userId);
