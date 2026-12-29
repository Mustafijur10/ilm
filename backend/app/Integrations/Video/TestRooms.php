<?php

namespace App\Integrations\Video;

use LogicException;

/** The room works without a video service: chat, hands and attendance, but no picture or sound. */
class TestRooms implements VideoRooms
{
    public function ticket(string $room, string $person, string $name, bool $isHost, int $minutes): ?array
    {
        return null;
    }

    public function mute(string $room, string $person, string $track): void {}

    public function close(string $room): void {}

    public function canRecord(): bool
    {
        return false;
    }

    public function record(string $room, string $path): string
    {
        throw new LogicException('There is nothing to record.');
    }

    public function stopRecording(string $id): void {}
}
