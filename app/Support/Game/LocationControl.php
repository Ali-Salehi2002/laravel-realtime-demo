<?php

namespace App\Support\Game;

use App\Exceptions\GameActionException;
use App\Support\Game\Abilities\AbilityRegistry;

class LocationControl
{
    public static function resolveSelectedSlug(array &$state, string $selectedSlug): string
    {
        if ($selectedSlug !== 'black_chimney') {
            return $selectedSlug;
        }

        if (empty($state['board']['location_deck'])) {
            throw new GameActionException('Black Chimney requires a face-down replacement Location.');
        }

        $replacementIndex = random_int(0, count($state['board']['location_deck']) - 1);
        $replacementSlug = array_splice($state['board']['location_deck'], $replacementIndex, 1)[0];

        $state['board']['location_deck'][] = 'black_chimney';
        shuffle($state['board']['location_deck']);

        return $replacementSlug;
    }

    public static function addToSeat(array &$state, int $seatIndex, string $locationSlug): void
    {
        foreach ($state['seats_public'] as &$seatPublic) {
            if ($seatPublic['seat_index'] === $seatIndex) {
                $seatPublic['controlled_locations'][] = $locationSlug;
                break;
            }
        }
        unset($seatPublic);
    }

    public static function coverLords(
        array &$state,
        int $seatIndex,
        array $lordInstanceIds,
        string $locationSlug,
    ): void {
        foreach ($state['seats_public'] as &$seatPublic) {
            if ($seatPublic['seat_index'] !== $seatIndex) {
                continue;
            }

            foreach ($seatPublic['recruited_lords'] as &$recruitedLord) {
                if (in_array($recruitedLord['instance_id'], $lordInstanceIds, true)) {
                    $recruitedLord['status'] = 'covered';
                    $recruitedLord['covered_by_location_slug'] = $locationSlug;
                }
            }
            unset($recruitedLord);

            break;
        }
        unset($seatPublic);

        foreach ($lordInstanceIds as $lordInstanceId) {
            AbilityRegistry::voidArmedAbilities($state, $lordInstanceId);
        }
    }
}
