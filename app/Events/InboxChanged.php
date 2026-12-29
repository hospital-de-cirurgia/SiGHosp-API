<?php

namespace App\Events;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

/**
 * Sinal sem conteúdo para os aparelhos abertos: “a caixa de entrada mudou”.
 * O app busca os avisos pela API, que confere a sessão.
 */
class InboxChanged implements ShouldBroadcastNow
{
    /** @param list<int> $userIds */
    public function __construct(private readonly array $userIds) {}

    /** @return list<PrivateChannel> */
    public function broadcastOn(): array
    {
        return array_map(fn (int $id): PrivateChannel => new PrivateChannel('inbox.'.$id), $this->userIds);
    }

    public function broadcastAs(): string
    {
        return 'inbox.changed';
    }

    public function broadcastWith(): array
    {
        return [];
    }

    /** Falha do Reverb fica no log e não desfaz o que já foi gravado. */
    public static function notify(iterable $userIds): void
    {
        $ids = collect($userIds)->map(fn ($id): int => (int) $id)->unique()->values();
        foreach ($ids->chunk(100) as $chunk) {
            rescue(fn () => broadcast(new self($chunk->values()->all())));
        }
    }
}
