<?php

namespace App\Support\Game;

final class PublicGameEventSerializer
{
    public static function serialize(array $event, ?int $seq = null): array
    {
        $type = (string) ($event['type'] ?? 'unknown');
        $payload = is_array($event['payload'] ?? null) ? $event['payload'] : [];
        $actorSeat = self::actorSeat($payload);

        $details = match ($type) {
            'plot_at_court' => self::only($payload, ['lord_revealed']),
            'explore_started' => self::withPublicCard($payload),
            'ally_bought' => self::withPublicCard($payload, ['price']),
            'ally_taken' => self::withPublicCard($payload, ['bonus_pearl']),
            'monster_fought' => self::only($payload, ['reward_position', 'bonus_pearl']),
            'monster_reward_chosen' => self::only($payload, ['pearls', 'tokens']),
            'lord_recruited' => self::only($payload, ['lord_slug', 'ability_skipped']),
            'location_controlled' => self::only($payload, ['location_slug']),
            // The actual slugs may be a private choice until the player selects one.
            'locations_drawn' => self::only($payload, ['count']),
            'opportunist_used' => self::only($payload, ['removed', 'added']),
            'oracle_used' => self::only($payload, ['race', 'count']),
            'support_requested' => self::only($payload, ['races', 'count']),
            'pearl_donated' => self::only($payload, ['target_seat', 'amount']),
            'ability_target_resolved' => self::only($payload, ['ability_code']),
            'hand_discarded', 'seat_discarded' => self::only($payload, ['count']),
            default => [],
        };

        return [
            'seq' => $seq,
            'type' => $type,
            'actor_seat' => $actorSeat,
            'details' => $details,
        ];
    }

    private static function actorSeat(array $payload): ?int
    {
        $seat = $payload['seat_index'] ?? $payload['buyer_seat'] ?? null;

        return is_int($seat) || (is_string($seat) && ctype_digit($seat))
            ? (int) $seat
            : null;
    }

    private static function withPublicCard(array $payload, array $extraKeys = []): array
    {
        $details = self::only($payload, $extraKeys);
        $card = $payload['card'] ?? null;

        if (is_array($card)) {
            $details['card'] = self::only($card, ['type', 'race', 'value']);
        }

        return $details;
    }

    private static function only(array $values, array $keys): array
    {
        $output = [];

        foreach ($keys as $key) {
            if (array_key_exists($key, $values)) {
                $output[$key] = $values[$key];
            }
        }

        return $output;
    }
}
